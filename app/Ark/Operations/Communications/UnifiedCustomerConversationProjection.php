<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Timeline\OperationalEventEntry;
use App\Ark\Operations\Timeline\UnifiedOperationalTimeline;
use App\Support\Database\DatabaseDialect;
use Illuminate\Support\Collection;

/**
 * Read model for one customer discussion across endpoint conversations.
 *
 * Endpoint rows (phone / email) stay distinct. This projection groups them for
 * Inbox presentation and reuses UnifiedOperationalTimeline for the event stream.
 */
final class UnifiedCustomerConversationProjection
{
    /** @var array<int, Collection<int, Conversation>> */
    private array $endpointsByCustomerId = [];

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
        $customerId = (int) $customer->id;
        if (isset($this->endpointsByCustomerId[$customerId])) {
            return $this->endpointsByCustomerId[$customerId];
        }

        $stamped = Conversation::query()
            ->where('customer_id', $customer->id)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id);

        $linked = ConversationLink::query()
            ->where('linkable_type', $customer->getMorphClass())
            ->where('linkable_id', $customer->id)
            ->pluck('conversation_id')
            ->map(fn ($id): int => (int) $id);

        $ids = $stamped->merge($linked)->unique()->values();

        if ($ids->isEmpty()) {
            return $this->endpointsByCustomerId[$customerId] = collect();
        }

        return $this->endpointsByCustomerId[$customerId] = Conversation::query()
            ->whereIn('id', $ids->all())
            ->orderByRaw(DatabaseDialect::conditionOrder("contact_surface = 'customer'", new Conversation).' desc')
            ->orderBy('id')
            ->get()
            ->filter(fn (Conversation $conversation): bool => $conversation->isWithCustomer($customer))
            ->values();
    }

    /**
     * Preferred Inbox deep-link target: customer hub first, else phone, else email.
     */
    public function primaryEndpoint(Customer $customer): ?Conversation
    {
        $endpoints = $this->endpointsForCustomer($customer);

        return $endpoints->first(fn (Conversation $c): bool => $c->contact_surface === ConversationContactSurface::Customer)
            ?? $endpoints->first(fn (Conversation $c): bool => $c->contact_surface === ConversationContactSurface::Phone)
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
     * Endpoints already evidenced by the loaded timeline (no ConversationLink scan).
     *
     * @param  list<mixed>  $events
     * @return Collection<int, Conversation>
     */
    public function endpointsFromEvents(Conversation $opened, array $events): Collection
    {
        $ids = [(int) $opened->id];

        foreach ($events as $event) {
            $subject = $event instanceof OperationalEventEntry ? $event->subject : null;
            if ($subject instanceof ConversationMessage) {
                $ids[] = (int) $subject->conversation_id;
            }
        }

        $ids = array_values(array_unique(array_filter($ids, fn (int $id): bool => $id > 0)));

        if ($ids === [(int) $opened->id]) {
            return collect([$opened]);
        }

        return Conversation::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get()
            ->keyBy('id')
            ->put($opened->id, $opened)
            ->values();
    }

    /**
     * Explicit outbound destinations for the unified composer.
     *
     * Selection rules (same channel):
     * 1. The opened endpoint wins for its channel.
     * 2. Otherwise prefer the customer's primary phone/email when an endpoint matches.
     * 3. Otherwise a single remaining endpoint of that channel may be used.
     * 4. Ambiguous multi-endpoint channels set requires_selection and leave selected false.
     *
     * @param  Collection<int, Conversation>|null  $knownEndpoints  When provided, skips the ConversationLink scan.
     * @return list<array{
     *     channel: string,
     *     conversation_id: int,
     *     destination: string,
     *     label: string,
     *     selected: bool,
     *     requires_selection: bool,
     *     is_primary_contact: bool
     * }>
     */
    public function composeTargets(?Customer $customer, Conversation $opened, ?Collection $knownEndpoints = null): array
    {
        $endpoints = $knownEndpoints?->values() ?? collect();

        if ($customer instanceof Customer && $knownEndpoints === null) {
            $endpoints = $this->endpointsForCustomer($customer);
        }

        if (! $endpoints->contains(fn (Conversation $c): bool => (int) $c->id === (int) $opened->id)) {
            $endpoints = $endpoints->prepend($opened)->values();
        }

        $hasDedicatedSms = $endpoints->contains(
            fn (Conversation $c): bool => $c->contact_surface === ConversationContactSurface::Phone,
        );
        $hasDedicatedEmail = $endpoints->contains(
            fn (Conversation $c): bool => $c->contact_surface === ConversationContactSurface::Email,
        );

        $targets = [];
        foreach ($endpoints as $endpoint) {
            // Prefer contact-keyed phone/email destinations over the customer hub for the same
            // channel so historical endpoints stay addressable without duplicate composer rows.
            // The hub still contributes any channel that lacks a dedicated endpoint — otherwise a
            // customer with email on file but only a phone endpoint never gets an Email composer.
            if ($endpoint->contact_surface === ConversationContactSurface::Customer) {
                foreach ($this->targetsForCustomerHubChannels(
                    $endpoint,
                    $customer,
                    includeSms: ! $hasDedicatedSms,
                    includeEmail: ! $hasDedicatedEmail,
                ) as $hubTarget) {
                    $targets[] = $hubTarget;
                }

                continue;
            }

            $target = $this->targetForEndpoint($endpoint, $customer);
            if ($target !== null) {
                $targets[] = $target;
            }
        }

        return $this->markSelectedTargets($targets, $opened, $customer);
    }

    /**
     * Abort unless the conversation is an authorized endpoint for this customer and channel.
     */
    public function assertSendableEndpoint(
        Customer $customer,
        Conversation $conversation,
        string $channel,
    ): void {
        $allowed = match ($channel) {
            'sms' => in_array($conversation->contact_surface, [
                ConversationContactSurface::Phone,
                ConversationContactSurface::Customer,
            ], true) && $conversation->acceptsSmsComposer(),
            'email' => in_array($conversation->contact_surface, [
                ConversationContactSurface::Email,
                ConversationContactSurface::Customer,
            ], true),
            default => false,
        };

        abort_unless($allowed, 422, 'This conversation cannot send on the selected channel.');
        abort_unless(
            $this->endpointAuthorizedForCustomer($conversation, $customer),
            422,
            'This conversation is not with this customer. Reload it and try again.',
        );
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
                ConversationContactSurface::Customer => 'Customer',
            };
        }

        return array_values(array_unique($labels));
    }

    public function endpointAuthorizedForCustomer(Conversation $endpoint, Customer $customer): bool
    {
        if (! $endpoint->isWithCustomer($customer)) {
            return false;
        }

        // Prefer the same customer resolution the workspace uses — never claim a shared
        // phone/email for a customer the thread context does not resolve to.
        $resolved = app(CommunicationsWorkspaceContextBuilder::class)
            ->conversationComposerContext($endpoint)['customer'] ?? null;

        return $resolved instanceof Customer && $resolved->is($customer);
    }

    /**
     * @return array{
     *     channel: string,
     *     conversation_id: int,
     *     destination: string,
     *     label: string,
     *     selected: bool,
     *     requires_selection: bool,
     *     is_primary_contact: bool
     * }|null
     */
    private function targetForEndpoint(Conversation $endpoint, ?Customer $customer): ?array
    {
        return match ($endpoint->contact_surface) {
            ConversationContactSurface::Phone => [
                'channel' => 'sms',
                'conversation_id' => (int) $endpoint->id,
                'destination' => PhoneNumber::display((string) $endpoint->contact_address)
                    ?? (string) $endpoint->contact_address,
                'label' => 'SMS to '.(PhoneNumber::display((string) $endpoint->contact_address)
                    ?? (string) $endpoint->contact_address),
                'selected' => false,
                'requires_selection' => false,
                'is_primary_contact' => $customer instanceof Customer
                    && PhoneNumber::normalize((string) $customer->phone) !== null
                    && PhoneNumber::normalize((string) $customer->phone)
                        === PhoneNumber::normalize((string) $endpoint->contact_address),
            ],
            ConversationContactSurface::Customer => $this->targetsForCustomerHubChannels(
                $endpoint,
                $customer,
                includeSms: true,
                includeEmail: true,
            )[0] ?? null,
            ConversationContactSurface::Email => [
                'channel' => 'email',
                'conversation_id' => (int) $endpoint->id,
                'destination' => (string) $endpoint->contact_address,
                'label' => 'Email to '.$this->maskEmail((string) $endpoint->contact_address),
                'selected' => false,
                'requires_selection' => false,
                'is_primary_contact' => $customer instanceof Customer
                    && strtolower(trim((string) $customer->email)) !== ''
                    && strtolower(trim((string) $customer->email))
                        === strtolower(trim((string) $endpoint->contact_address)),
            ],
            default => null,
        };
    }

    /**
     * Customer-hub destinations for channels not already covered by a dedicated endpoint.
     *
     * @return list<array{channel: string, conversation_id: int, destination: string, label: string, selected: bool, requires_selection: bool, is_primary_contact: bool}>
     */
    private function targetsForCustomerHubChannels(
        Conversation $endpoint,
        ?Customer $customer,
        bool $includeSms,
        bool $includeEmail,
    ): array {
        $targets = [];

        if ($includeSms) {
            $phone = $endpoint->smsPhone();
            if ($phone !== null) {
                $display = PhoneNumber::display($phone) ?? $phone;
                $targets[] = [
                    'channel' => 'sms',
                    'conversation_id' => (int) $endpoint->id,
                    'destination' => $display,
                    'label' => 'SMS to '.$display,
                    'selected' => false,
                    'requires_selection' => false,
                    'is_primary_contact' => true,
                ];
            }
        }

        if ($includeEmail) {
            $email = strtolower(trim((string) ($customer?->email ?? '')));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
                $targets[] = [
                    'channel' => 'email',
                    'conversation_id' => (int) $endpoint->id,
                    'destination' => $email,
                    'label' => 'Email to '.$this->maskEmail($email),
                    'selected' => false,
                    'requires_selection' => false,
                    'is_primary_contact' => true,
                ];
            }
        }

        return $targets;
    }

    /**
     * @param  list<array{
     *     channel: string,
     *     conversation_id: int,
     *     destination: string,
     *     label: string,
     *     selected: bool,
     *     requires_selection: bool,
     *     is_primary_contact: bool
     * }>  $targets
     * @return list<array{
     *     channel: string,
     *     conversation_id: int,
     *     destination: string,
     *     label: string,
     *     selected: bool,
     *     requires_selection: bool,
     *     is_primary_contact: bool
     * }>
     */
    private function markSelectedTargets(array $targets, Conversation $opened, ?Customer $customer): array
    {
        $byChannel = collect($targets)->groupBy('channel');
        $selectedIds = [];

        foreach ($byChannel as $channel => $group) {
            /** @var Collection<int, array{conversation_id: int, is_primary_contact: bool}> $group */
            $openedMatch = $group->first(
                fn (array $t): bool => (int) $t['conversation_id'] === (int) $opened->id,
            );
            if ($openedMatch !== null) {
                $selectedIds[(string) $channel] = (int) $openedMatch['conversation_id'];

                continue;
            }

            $primary = $group->first(fn (array $t): bool => ! empty($t['is_primary_contact']));
            if ($primary !== null) {
                $selectedIds[(string) $channel] = (int) $primary['conversation_id'];

                continue;
            }

            if ($group->count() === 1) {
                $selectedIds[(string) $channel] = (int) $group->first()['conversation_id'];
            }
        }

        return array_values(array_map(function (array $target) use ($selectedIds, $byChannel): array {
            $channel = $target['channel'];
            $selectedId = $selectedIds[$channel] ?? null;
            $ambiguous = $selectedId === null && ($byChannel[$channel]?->count() ?? 0) > 1;

            $target['selected'] = $selectedId !== null && (int) $target['conversation_id'] === $selectedId;
            $target['requires_selection'] = $ambiguous;

            return $target;
        }, $targets));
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
