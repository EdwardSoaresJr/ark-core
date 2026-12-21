<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use RuntimeException;

final class SendConversationEmailReplyController
{
    public function __invoke(
        Request $request,
        Conversation $conversation,
        CommunicationsDeliveryResolver $delivery,
    ): RedirectResponse {
        $replies = $delivery->emailSender();
        abort_unless($replies instanceof ConversationEmailReplySender && $replies->available(), 404);
        abort_unless($request->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value) ?? false, 403);
        abort_if(! in_array($conversation->contact_surface, [
            ConversationContactSurface::Email,
            ConversationContactSurface::Customer,
        ], true), 404);

        $back = route('operations.communications.inbox', ['filter' => 'all', 'conversation' => $conversation->id]);
        $returnTo = (string) $request->input('return_to', '');
        if ($returnTo !== '' && str_starts_with((string) parse_url($returnTo, PHP_URL_PATH), '/app/communications')
            && in_array(parse_url($returnTo, PHP_URL_HOST), [null, $request->getHost()], true)) {
            $back = $returnTo;
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:20000'],
            'subject' => ['nullable', 'string', 'max:255'],
            'cc' => ['nullable', 'string', 'max:1000'],
            'bcc' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:5120'],
        ]);

        $files = $request->file('attachments', []);
        if ($files instanceof UploadedFile) {
            $files = [$files];
        }

        try {
            $replies->send(
                conversation: $conversation,
                actor: $request->user(),
                body: (string) $validated['body'],
                subject: $validated['subject'] ?? null,
                cc: $this->splitAddresses((string) ($validated['cc'] ?? '')),
                bcc: $this->splitAddresses((string) ($validated['bcc'] ?? '')),
                attachments: is_array($files) ? array_values($files) : [],
                idempotencyKey: $validated['idempotency_key'] ?? null,
            );
        } catch (RuntimeException $exception) {
            return redirect()->to($back)->with('error', $exception->getMessage())->withInput();
        }

        return redirect()->to($back)->with('status', 'Email sent.');
    }

    /**
     * @return list<string>
     */
    private function splitAddresses(string $value): array
    {
        if (trim($value) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', preg_split('/[,;]+/', $value) ?: [])));
    }
}
