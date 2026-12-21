<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Installation\Mail\CustomerOutboundMail;
use App\Ark\Mail\TransactionalMailOperation;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationParticipantResolver;
use App\Ark\Operations\Conversations\ConversationPosture;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Settings\ShopSettings;
use App\Models\User;
use App\Ark\Operations\Conversations\ConversationMessageAttachment;
use App\Ark\Operations\Messaging\ConversationMessageBroadcaster;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Standalone Inbox email through installation SMTP/sendmail.
 * Hosted managed mail stays on the SaaS workspace signals path.
 */
final class SendNativeConversationEmailReply implements ConversationEmailReplySender
{
    public function __construct(
        private readonly CustomerOutboundMail $mail,
        private readonly ConversationRecorder $recorder,
        private readonly ConversationParticipantResolver $participants,
        private readonly ConversationPosture $posture,
        private readonly ConversationMessageBroadcaster $broadcaster,
    ) {}

    public function available(): bool
    {
        return $this->mail->providerMode() === 'installation' && $this->mail->canSend();
    }

    /**
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  list<UploadedFile>  $attachments
     */
    public function send(
        Conversation $conversation,
        User $actor,
        string $body,
        ?string $subject = null,
        array $cc = [],
        array $bcc = [],
        array $attachments = [],
        ?string $idempotencyKey = null,
    ): ConversationMessage {
        if (! $this->available()) {
            throw new RuntimeException("Email isn't configured yet.");
        }

        if (! in_array($conversation->contact_surface, [
            ConversationContactSurface::Email,
            ConversationContactSurface::Customer,
        ], true)) {
            throw new RuntimeException('This conversation cannot receive email.');
        }

        $to = $this->recipient($conversation);
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Write a reply first.');
        }

        $cc = $this->addresses($cc);
        $bcc = $this->addresses($bcc);
        $idempotencyKey = trim((string) $idempotencyKey);
        if ($idempotencyKey === '') {
            throw new RuntimeException('Email reply requires a stable idempotency key.');
        }
        $key = 'native-conversation-reply:'.$conversation->id.':'.$idempotencyKey;

        return Cache::lock('outbound-email:'.$key, 30)->block(10, function () use ($conversation, $actor, $body, $to, $cc, $bcc, $attachments, $subject, $key): ConversationMessage {
            $already = ConversationMessage::query()
                ->where('conversation_id', $conversation->id)
                ->where('metadata->idempotency_key', $key)
                ->first();
            if ($already instanceof ConversationMessage) {
                $status = strtolower(trim((string) ($already->metadata['delivery'] ?? $already->metadata['delivery_status'] ?? '')));
                if (in_array($status, ['pending', 'unknown'], true)) {
                    return $already;
                }
                if ($status !== '' && $status !== 'failed') {
                    return $already;
                }
            }

            $previous = $this->latestEmail($conversation);
            $subject = $this->subject($subject, $previous);
            $messageId = is_string($already?->metadata['email_message_id'] ?? null) && $already->metadata['email_message_id'] !== ''
                ? (string) $already->metadata['email_message_id']
                : sprintf('<%s@%s>', Str::uuid(), parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
            $inReplyTo = EmailMessageIdentity::id($previous?->metadata) ?? '';
            $references = trim((string) ($previous?->metadata['references'] ?? $inReplyTo));
            if ($inReplyTo !== '' && ! str_contains($references, $inReplyTo)) {
                $references = trim($references.' '.$inReplyTo);
            }

            $mailAttachments = [];
            foreach ($attachments as $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }
                $mailAttachments[] = [
                    'filename' => $file->getClientOriginalName() ?: 'attachment',
                    'mime' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
                    'path' => $file->getRealPath() ?: $file->getPathname(),
                ];
            }

            $message = $already instanceof ConversationMessage ? $already : $this->recorder->record(
                $conversation,
                $this->participants->advisor($conversation, $actor),
                OperationalCommunicationChannel::Email,
                OperationalCommunicationDirection::Outbound,
                $body,
                metadata: array_filter([
                    'source' => 'native_inbox',
                    'actor_user_id' => $actor->id,
                    'idempotency_key' => $key,
                    'subject' => $subject,
                    'to' => [$to],
                    'cc' => $cc !== [] ? $cc : null,
                    'bcc' => $bcc !== [] ? $bcc : null,
                    ...EmailMessageIdentity::write($messageId),
                    'in_reply_to' => $inReplyTo !== '' ? $inReplyTo : null,
                    'references' => $references !== '' ? $references : null,
                    'delivery' => 'pending',
                    'delivery_status' => 'pending',
                    'attachments' => array_map(
                        fn (array $attachment): array => [
                            'filename' => $attachment['filename'],
                            'mime' => $attachment['mime'],
                        ],
                        $mailAttachments,
                    ) ?: null,
                ], fn (mixed $value): bool => $value !== null && $value !== []),
            );

            if ($message->attachments()->count() === 0) {
                foreach ($attachments as $index => $file) {
                    if (! $file instanceof UploadedFile) {
                        continue;
                    }
                    $path = 'conversations/email/outbound/'.$message->id.'/'.$index.'-'.Str::slug(pathinfo($file->getClientOriginalName() ?: 'attachment', PATHINFO_FILENAME) ?: 'attachment')
                        .'.'.(Str::slug(pathinfo($file->getClientOriginalName() ?: 'attachment', PATHINFO_EXTENSION)) ?: 'bin');
                    Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath() ?: $file->getPathname()));
                    ConversationMessageAttachment::query()->create([
                        'conversation_message_id' => $message->id,
                        'content_type' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
                        'storage_path' => $path,
                        'byte_size' => (int) $file->getSize(),
                    ]);
                }
            }

            try {
                $result = $this->mail->send(
                    TransactionalMailOperation::ConversationReply->value,
                    $to,
                    [
                        'shop_name' => (string) (ShopSettings::current()->shop_name ?: config('app.name')),
                        'subject' => $subject,
                        'body' => $body,
                    ],
                    $key,
                    'conversation',
                    (string) $conversation->id,
                    $mailAttachments,
                    array_filter([
                        'cc' => $cc,
                        'bcc' => $bcc,
                        'message_id' => $messageId,
                        'in_reply_to' => $inReplyTo !== '' ? $inReplyTo : null,
                        'references' => $references !== '' ? $references : null,
                    ], fn (mixed $value): bool => $value !== null && $value !== []),
                );
            } catch (Throwable $exception) {
                $this->writeDelivery($message, $this->failureStatus($exception), $exception->getMessage());
                throw $exception instanceof RuntimeException ? $exception : new RuntimeException($exception->getMessage(), 0, $exception);
            }

            if (! $result->ok()) {
                $this->writeDelivery($message, 'failed', $result->message ?: 'Email could not be sent.');
                throw new RuntimeException($result->message ?: 'Email could not be sent.');
            }

            $this->writeDelivery($message, $result->status, null);
            $this->posture->recordOutbound($conversation->fresh(), $actor);
            $this->broadcaster->broadcast($message->fresh() ?? $message);

            return $message->fresh() ?? $message;
        });
    }

    private function writeDelivery(ConversationMessage $message, string $status, ?string $error): void
    {
        $metadata = array_merge($message->metadata ?? [], [
            'delivery' => $status,
            'delivery_status' => $status,
        ]);
        if ($error !== null && $error !== '') {
            $metadata['delivery_error'] = $error;
        }
        $message->forceFill(['metadata' => $metadata])->saveQuietly();
        $message->refresh();
    }

    private function failureStatus(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());
        if (str_contains($message, 'timed out') || str_contains($message, 'timeout') || str_contains($message, 'unknown')) {
            return 'unknown';
        }

        return 'failed';
    }

    private function recipient(Conversation $conversation): string
    {
        $to = $conversation->contact_surface === ConversationContactSurface::Email
            ? strtolower(trim((string) $conversation->contact_address))
            : strtolower(trim((string) ($conversation->customer?->email
                ?? Customer::query()->find($conversation->customer_id)?->email
                ?? '')));

        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('This conversation does not have an email address.');
        }

        return $to;
    }

    /**
     * @param  list<string>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        $normalized = [];
        foreach ($addresses as $address) {
            $email = strtolower(trim($address));
            if ($email === '') {
                continue;
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                throw new RuntimeException('Enter a valid email address.');
            }
            $normalized[] = $email;
        }

        return array_values(array_unique($normalized));
    }

    private function latestEmail(Conversation $conversation): ?ConversationMessage
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('channel', OperationalCommunicationChannel::Email)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();
    }

    private function subject(?string $subject, ?ConversationMessage $previous): string
    {
        $subject = trim((string) $subject);
        if ($subject !== '') {
            return $subject;
        }

        $previousSubject = trim((string) ($previous?->metadata['subject'] ?? ''));
        if ($previousSubject === '') {
            $shop = (string) (ShopSettings::current()->shop_name ?: config('app.name'));

            return 'Message from '.$shop;
        }

        return preg_match('/^re:/i', $previousSubject) === 1 ? $previousSubject : 'Re: '.$previousSubject;
    }
}
