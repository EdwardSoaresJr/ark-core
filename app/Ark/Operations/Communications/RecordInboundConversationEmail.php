<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Installation\Mail\InboundConversationEmail;
use App\Ark\Installation\Mail\InstallationMailConfiguration;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationLinker;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationMessageAttachment;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationPosture;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Conversations\UnambiguousCustomerLookup;
use App\Ark\Operations\Messaging\ConversationMessageBroadcaster;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records a normalized inbound email onto the canonical conversation.
 * Unknown senders stay first-class. Ambiguous customer matches stay unlinked.
 */
final class RecordInboundConversationEmail
{
    private const TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'application/pdf'];

    private const MAX_ATTACHMENT_BYTES = 10_485_760;

    public function __construct(
        private readonly ConversationResolver $resolver,
        private readonly ConversationLinker $linker,
        private readonly ConversationParticipantResolver $participants,
        private readonly ConversationRecorder $recorder,
        private readonly ConversationPosture $posture,
        private readonly UnambiguousCustomerLookup $customers,
        private readonly InstallationMailConfiguration $mail,
        private readonly ConversationMessageBroadcaster $broadcaster,
    ) {}

    public function record(InboundConversationEmail $email): ?ConversationMessage
    {
        return $this->recordOutcome($email)->message;
    }

    public function recordOutcome(InboundConversationEmail $email): InboundEmailRecordResult
    {
        $sender = strtolower(trim($email->from));
        if (filter_var($sender, FILTER_VALIDATE_EMAIL) === false) {
            Log::warning('inbound_email_permanently_rejected', [
                'reason' => 'invalid_sender',
                'provider_message_id' => $email->providerMessageId,
            ]);

            return new InboundEmailRecordResult(InboundEmailRecordResult::PERMANENTLY_REJECTED, detail: 'invalid_sender');
        }

        $shopFrom = strtolower(trim((string) (($this->mail->activeResolved()['from_address'] ?? '') ?: '')));
        if ($shopFrom !== '' && $sender === $shopFrom) {
            $existing = $this->existing($email);

            return new InboundEmailRecordResult(
                $existing instanceof ConversationMessage
                    ? InboundEmailRecordResult::PREVIOUSLY_RECORDED
                    : InboundEmailRecordResult::INTENTIONALLY_IGNORED,
                $existing,
                'shop_sender',
            );
        }

        if (($existing = $this->existing($email)) instanceof ConversationMessage) {
            return new InboundEmailRecordResult(InboundEmailRecordResult::PREVIOUSLY_RECORDED, $existing);
        }

        try {
            $message = DB::transaction(function () use ($email, $sender): ConversationMessage {
            $conversation = $this->conversation($email, $sender);
            $customer = $this->customers->forEmail($sender);
            if ($customer !== null) {
                $this->linker->link($conversation, $customer);
            }

            $name = trim((string) ($email->fromName ?: ($customer?->name ?? $sender)));
            $participant = $this->participants->customer(
                $conversation,
                $customer,
                displayName: $name !== '' ? $name : $sender,
            );

            [$kept, $notKept] = $this->storeAttachments($email);
            $body = trim($email->body);
            $messageId = $this->normalizeId($email->messageId);
            $inReplyTo = EmailMessageIdentity::id(['email_message_id' => $this->normalizeId($email->inReplyTo)]) ?? $this->normalizeId($email->inReplyTo);
            $references = trim((string) $email->references);

            $message = $this->recorder->record(
                $conversation,
                $participant,
                OperationalCommunicationChannel::Email,
                OperationalCommunicationDirection::Inbound,
                $body !== '' ? mb_substr($body, 0, 20000) : ($kept !== [] ? '(attachment)' : '(no text)'),
                occurredAt: $email->occurredAt !== null ? Carbon::parse($email->occurredAt) : null,
                metadata: array_filter([
                    'source' => $email->source,
                    'provider_message_id' => $email->providerMessageId,
                    ...($messageId !== null ? EmailMessageIdentity::write($messageId) : []),
                    'in_reply_to' => $inReplyTo,
                    'references' => $references !== '' ? $references : null,
                    'subject' => mb_substr(trim($email->subject), 0, 300),
                    'to' => $email->to !== [] ? $email->to : null,
                    'cc' => $email->cc !== [] ? $email->cc : null,
                    'attachments_not_kept' => $notKept !== [] ? $notKept : null,
                ], fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []),
            );

            foreach ($kept as $attachment) {
                ConversationMessageAttachment::query()->create([
                    'conversation_message_id' => $message->id,
                    ...$attachment,
                ]);
            }

            $this->posture->recordInbound($conversation->fresh());

            return $message;
            });
        } catch (Throwable $exception) {
            report($exception);
            Log::warning('inbound_email_temporarily_failed', [
                'provider_message_id' => $email->providerMessageId,
                'error' => $exception::class,
            ]);

            return new InboundEmailRecordResult(InboundEmailRecordResult::TEMPORARILY_FAILED, detail: $exception->getMessage());
        }

        $this->broadcaster->broadcast($message);

        return new InboundEmailRecordResult(InboundEmailRecordResult::RECORDED, $message);
    }

    private function existing(InboundConversationEmail $email): ?ConversationMessage
    {
        $providerId = trim((string) $email->providerMessageId);
        if ($providerId !== '') {
            $found = ConversationMessage::query()->where('metadata->provider_message_id', $providerId)->first();
            if ($found instanceof ConversationMessage) {
                return $found;
            }
        }

        foreach ([$email->messageId, $email->providerMessageId] as $candidate) {
            $id = $this->normalizeId($candidate);
            if ($id === null) {
                continue;
            }
            $found = ConversationMessage::query()
                ->where(function ($query) use ($id): void {
                    $query->where('metadata->message_id', $id)
                        ->orWhere('metadata->email_message_id', $id);
                })
                ->first();
            if ($found instanceof ConversationMessage) {
                return $found;
            }
        }

        return null;
    }

    private function conversation(InboundConversationEmail $email, string $sender): Conversation
    {
        $references = array_filter(array_merge(
            [$this->normalizeId($email->inReplyTo) ?? ''],
            preg_split('/\s+/', (string) $email->references) ?: [],
        ));

        foreach (array_reverse($references) as $reference) {
            $id = $this->normalizeId((string) $reference);
            if ($id === null) {
                continue;
            }
            $answered = ConversationMessage::query()
                ->where(function ($query) use ($id): void {
                    $query->where('metadata->message_id', $id)
                        ->orWhere('metadata->email_message_id', $id);
                })
                ->value('conversation_id');
            if ($answered !== null && ($thread = Conversation::query()->find($answered)) !== null) {
                return $thread;
            }
        }

        return $this->resolver->forEmail($sender);
    }

    /**
     * @return array{0: list<array{content_type: string, storage_path: string, byte_size: int}>, 1: list<array{name: string, content_type: string, reason: string}>}
     */
    private function storeAttachments(InboundConversationEmail $email): array
    {
        $kept = [];
        $notKept = [];
        $key = $email->providerMessageId ?: ($email->messageId ?: Str::uuid()->toString());

        foreach ($email->attachments as $index => $attachment) {
            $name = mb_substr(trim((string) ($attachment['filename'] ?? 'attachment')), 0, 120);
            $type = strtolower(trim((string) ($attachment['mime'] ?? '')));
            $bytes = (string) ($attachment['bytes'] ?? '');
            $reason = match (true) {
                ! in_array($type, self::TYPES, true) => 'type_not_allowed',
                $bytes === '' => 'unreadable',
                strlen($bytes) > self::MAX_ATTACHMENT_BYTES => 'too_large',
                default => null,
            };
            if ($reason !== null) {
                $notKept[] = ['name' => $name, 'content_type' => $type, 'reason' => $reason];

                continue;
            }

            $path = 'conversations/email/'.hash('sha256', $key).'/'.$index.'-'.Str::slug(pathinfo($name, PATHINFO_FILENAME) ?: 'attachment')
                .'.'.(Str::slug(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin');
            Storage::disk('local')->put($path, $bytes);
            $kept[] = [
                'content_type' => $type,
                'storage_path' => $path,
                'byte_size' => strlen($bytes),
            ];
        }

        return [$kept, $notKept];
    }

    private function normalizeId(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return str_starts_with($value, '<') ? $value : '<'.$value.'>';
    }
}
