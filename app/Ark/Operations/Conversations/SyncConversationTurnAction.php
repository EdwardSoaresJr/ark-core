<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;

/**
 * Persist Thread Turn from communication-event precedence (not last transport write).
 */
final class SyncConversationTurnAction
{
    public function __construct(
        private readonly ConversationTurnPrecedence $precedence,
        private readonly ConversationResolver $resolver,
        private readonly ConversationLinker $linker,
        private readonly ConversationPosture $posture,
        private readonly ConversationCanonical $canonical,
        private readonly ConversationCommunicationActivity $activity,
    ) {}

    public function execute(Conversation $conversation): Conversation
    {
        if ($conversation->contact_surface !== ConversationContactSurface::Phone
            && $conversation->contact_surface !== ConversationContactSurface::Messenger) {
            return $conversation;
        }

        // Spam stays out of the active Inbox even when inbound arrives via portal sync.
        if ($conversation->status === ConversationStatus::Spam) {
            if ($conversation->waiting_on !== ConversationWaitingOn::Shop) {
                $conversation->forceFill([
                    'waiting_on' => ConversationWaitingOn::Shop,
                    'posture_changed_at' => now(),
                ])->save();

                return $conversation->refresh();
            }

            return $conversation;
        }

        // Qualifying inbound on Archive restores through the same posture path as SMS/calls.
        if ($conversation->status === ConversationStatus::Archived
            && $this->precedence->newestUnresolvedInboundOccurredAt($conversation) !== null) {
            return $this->posture->recordInbound($conversation);
        }

        $waitingOn = $this->precedence->waitingOn($conversation);
        $wasResolved = $conversation->status === ConversationStatus::Resolved;
        $reopen = $wasResolved && $this->precedence->newestUnresolvedInboundOccurredAt($conversation) !== null;

        $attributes = [
            'waiting_on' => $waitingOn,
            'posture_changed_at' => now(),
        ];

        if ($reopen) {
            $attributes['status'] = ConversationStatus::Open;
            $attributes['resolved_at'] = null;
            $attributes['reopen_count'] = $conversation->reopen_count + 1;
        }

        $dirty = $conversation->waiting_on !== $waitingOn || $reopen;

        if (! $dirty) {
            return $conversation;
        }

        $conversation->forceFill($attributes)->save();

        return $conversation->refresh();
    }

    public function forCallSession(CallSession $session): ?Conversation
    {
        if (($session->raw_payload['native_purpose'] ?? null) === 'avery-test') {
            return null;
        }

        $conversation = $this->linkCallSession($session, $session->opensShopWork());

        if ($conversation === null) {
            return null;
        }

        if ($session->opensShopWork()) {
            $this->posture->recordInbound($conversation);
        }

        return $this->execute($conversation->refresh());
    }

    /**
     * Link an old call to its Thread without reopening posture: months-old missed
     * calls must not flood Needs.
     */
    public function linkHistoricalCallSession(CallSession $session): ?Conversation
    {
        return $this->linkCallSession($session, opensShopWork: false);
    }

    private function linkCallSession(CallSession $session, bool $opensShopWork): ?Conversation
    {
        $phone = $this->phoneForSession($session);

        if ($phone === null || $phone === '') {
            return null;
        }

        // Extension legs / feature codes are not customer relationship Threads.
        if (strlen(preg_replace('/\D+/', '', $phone)) < 10) {
            return null;
        }

        $customer = $session->customer_id
            ? Customer::query()->find($session->customer_id)
            : null;

        if ($customer instanceof Customer) {
            $conversation = $this->resolver->forCustomer($customer);
            $this->linker->link($conversation, $customer);
        } else {
            $conversation = $this->resolver->findForPhone($phone);

            if ($conversation === null) {
                $conversation = $this->resolver->forPhone($phone);

                // The column defaults to shop; a call that opens no work must not land in Needs.
                if (! $opensShopWork) {
                    $conversation->forceFill([
                        'waiting_on' => ConversationWaitingOn::Customer,
                        'posture_changed_at' => now(),
                    ])->save();
                }
            }
        }

        $conversation = $this->canonical->resolve($conversation);

        if ($this->canonical->enabled()
            && (int) ($session->conversation_id ?? 0) !== (int) $conversation->id) {
            $session->forceFill(['conversation_id' => $conversation->id])->saveQuietly();
        }

        $this->activity->touch(
            $conversation,
            $session->started_at ?? $session->answered_at ?? $session->ended_at ?? now(),
        );

        return $conversation;
    }

    private function phoneForSession(CallSession $session): ?string
    {
        if ($session->direction === CallSessionDirection::Outbound) {
            return PhoneNumber::normalize((string) ($session->normalized_to ?? $session->to_number ?? ''))
                ?? PhoneNumber::normalize((string) ($session->normalized_from ?? ''));
        }

        return PhoneNumber::normalize((string) ($session->normalized_from ?? $session->from_number ?? ''));
    }
}
