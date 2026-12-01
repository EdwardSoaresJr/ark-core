<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Timeline\OperationalEventEntry;
use App\Ark\Operations\Timeline\UnifiedOperationalTimeline;
use Illuminate\Support\Collection;

/**
 * Read model for one customer discussion across endpoint conversations.
 *
 * Endpoint rows (phone / email) stay distinct. This projection groups them for
 * Inbox presentation and reuses UnifiedOperationalTimeline for the event stream.
 */
final class UnifiedCustomerConversationProjection
{
    public function __construct(
        private readonly UnifiedOperationalTimeline $timeline,
    ) {}

    /**
     * Customer-owned endpoint conversations (linked + isWithCustomer), never by shared-number guess alone.
     *
     * @return Collection<int, Conversation>
     */
    public function endpointsForCustomer(Customer $customer): Collection
    {
        $ids = ConversationLink::query()
            ->where('linkable_type', $customer->getMorphClass())
            ->where('linkable_id', $customer->id)
            ->pluck('conversation_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        return Conversation::query()
            ->whereIn('id', $ids->all())
            ->orderBy('id')
            ->get()
            ->filter(fn (Conversation $conversation): bool => $conversation->isWithCustomer($customer))
            ->values();
    }

    /**
     * Preferred Inbox deep-link target: phone endpoint first, else email, else first endpoint.
     */
    public function primaryEndpoint(Customer $customer): ?Conversation
    {
        $endpoints = $this->endpointsForCustomer($customer);

        return $endpoints->first(fn (Conversation $c): bool => $c->contact_surface === ConversationContactSurface::Phone)
            ?? $endpoints->first(fn (Conversation $c): bool => $c->contact_surface === ConversationContactSurface::Email)
            ?? $endpoints->first();
    }

    /**
     * @return Collection<int, OperationalEventEntry>
     */
    public function forCustomer(Customer $customer, int $limit = 100): Collection
    {
        $phone = PhoneNumber::normalize((string) $customer->phone);

        return $this->timeline->forCustomerRelationship($customer, $phone, $limit);
    }

    /**
     * RO-scoped unified stream — uses existing RO association rules (no fabricated links).
     *
     * @return Collection<int, OperationalEventEntry>
     */
    public function forRepairOrder(RepairOrder $repairOrder, int $limit = 50): Collection
    {
        return $this->timeline->forRepairOrderRelationship($repairOrder, $limit);
    }

    /**
     * Explicit outbound destinations for the unified composer.
     *
     * @return list<array{channel: string, conversation_id: int, destination: string, label: string}>
     */
    public function composeTargets(?Customer $customer, Conversation $opened): array
    {
        $targets = [];

        if ($customer instanceof Customer) {
            foreach ($this->endpointsForCustomer($customer) as $endpoint) {
                $target = $this->targetForEndpoint($endpoint);
                if ($target !== null) {
                    $targets[$target['channel']] = $target;
                }
            }
        }

        $openedTarget = $this->targetForEndpoint($opened);
        if ($openedTarget !== null) {
            $targets[$openedTarget['channel']] = $openedTarget;
        }

        $order = ['sms' => 0, 'email' => 1];

        return collect($targets)
            ->sortBy(fn (array $t): int => $order[$t['channel']] ?? 99)
            ->values()
            ->all();
    }

    /**
     * Surfaces present on a customer's endpoints for Inbox badges.
     *
     * @param  Collection<int, Conversation>  $endpoints
     * @return list<string>
     */
    public function channelLabelsForEndpoints(Collection $endpoints): array
    {
        $labels = [];

        foreach ($endpoints as $endpoint) {
            $labels[] = match ($endpoint->contact_surface) {
                ConversationContactSurface::Phone => 'SMS',
                ConversationContactSurface::Email => 'Email',
                ConversationContactSurface::Website => 'Website',
                ConversationContactSurface::Messenger => 'Messenger',
            };
        }

        return array_values(array_unique($labels));
    }

    /**
     * @return array{channel: string, conversation_id: int, destination: string, label: string}|null
     */
    private function targetForEndpoint(Conversation $endpoint): ?array
    {
        return match ($endpoint->contact_surface) {
            ConversationContactSurface::Phone => [
                'channel' => 'sms',
                'conversation_id' => (int) $endpoint->id,
                'destination' => PhoneNumber::display((string) $endpoint->contact_address)
                    ?? (string) $endpoint->contact_address,
                'label' => 'SMS to '.(PhoneNumber::display((string) $endpoint->contact_address)
                    ?? (string) $endpoint->contact_address),
            ],
            ConversationContactSurface::Email => [
                'channel' => 'email',
                'conversation_id' => (int) $endpoint->id,
                'destination' => (string) $endpoint->contact_address,
                'label' => 'Email to '.$this->maskEmail((string) $endpoint->contact_address),
            ],
            default => null,
        };
    }

    private function maskEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '' || ! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);

        return substr($local, 0, 1).'•••@'.$domain;
    }
}
