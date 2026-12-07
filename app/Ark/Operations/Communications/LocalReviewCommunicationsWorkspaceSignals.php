<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Customers\Customer;

/**
 * Local review harness only. Bound when COMMS_INBOX_FIX_REVIEW=1 so disposable
 * acceptance environments can exercise Email composer eligibility without ARK Shop.
 * Never enable in hosted SaaS or production.
 */
final class LocalReviewCommunicationsWorkspaceSignals implements CommunicationsWorkspaceSignals
{
    public function deliveries(iterable $messages): array
    {
        return [];
    }

    public function contactPermission(Conversation $conversation, ?Customer $customer): ?array
    {
        return null;
    }

    public function messageNotes(iterable $messages): array
    {
        return [];
    }

    public function notices(): array
    {
        return ['Local review: email replies are simulated (COMMS_INBOX_FIX_REVIEW=1).'];
    }

    public function emailReplyUrl(Conversation $conversation): ?string
    {
        if (! in_array($conversation->contact_surface, [
            ConversationContactSurface::Email,
            ConversationContactSurface::Customer,
        ], true)) {
            return null;
        }

        $email = $conversation->contact_surface === ConversationContactSurface::Email
            ? strtolower(trim((string) $conversation->contact_address))
            : strtolower(trim((string) ($conversation->customer?->email
                ?? Customer::query()->find($conversation->customer_id)?->email
                ?? '')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return url('/app/communications/inbox').'#review-email-reply-'.$conversation->id;
    }

    public function signature(?int $conversationId): string
    {
        return 'local-review';
    }

    public function liveEvents(): array
    {
        return [];
    }
}
