<?php

namespace App\Ark\Operations\Timeline;

use App\Ark\Operations\Approvals\ApprovalEvent;
use App\Ark\Operations\Communications\CommunicationEvent;
use App\Ark\Operations\Communications\CommunicationsRequestMemo;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationTimeline;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Events\OperationalEvent;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionTimeline;
use App\Ark\Operations\Timeline\Mappers\OperationalEventEntryMapper;
use App\Ark\Operations\Vehicles\Vehicle;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Resolves every authority store that belongs on a customer conversation timeline.
 * Canonical ownership (conversation_id / redirected storage) precedes mutable phone matching.
 */
final class ConversationRelationshipTimelineResolver
{
    public function __construct(
        private readonly ConversationTimeline $conversationTimeline,
        private readonly CallSessionTimeline $callSessionTimeline,
        private readonly ConversationCanonical $canonical,
        private readonly CommunicationsRequestMemo $memo,
    ) {}

    /**
     * @return array{
     *     messages: Collection<int, \App\Ark\Operations\Conversations\ConversationMessage>,
     *     call_sessions: EloquentCollection<int, CallSession>,
     *     communication_events: EloquentCollection<int, CommunicationEvent>,
     *     operational_events: EloquentCollection<int, OperationalEvent>,
     *     approval_events: EloquentCollection<int, ApprovalEvent>,
     * }
     */
    public function resolve(Conversation $conversation, int $limit): array
    {
        $authority = $this->canonical->resolve($conversation);
        $normalizedPhone = $this->phoneFor($authority);
        $customer = $this->customerForConversation($authority, $normalizedPhone);
        $storageIds = $this->conversationTimeline->canonicalStorageIds($authority);
        $calls = $this->callSessionTimeline->forAuthority(
            $authority,
            $storageIds,
            $normalizedPhone,
            $customer?->id,
            $limit,
        );

        if ($customer instanceof Customer) {
            $resolved = $this->resolveForCustomer($customer, $normalizedPhone, $limit, $authority, $storageIds);
            $resolved['call_sessions'] = $calls;

            return $resolved;
        }

        return [
            // Prefer canonical storage (includes archived #hist: endpoints) over mutable phone lookup.
            'messages' => $this->conversationTimeline->forConversation($authority, $limit),
            'call_sessions' => $calls,
            'communication_events' => new EloquentCollection,
            'operational_events' => new EloquentCollection,
            'approval_events' => new EloquentCollection,
        ];
    }

    /**
     * Same stores as resolve(), but each query is bounded to rows strictly older than $before.
     *
     * @return array{
     *     messages: Collection<int, \App\Ark\Operations\Conversations\ConversationMessage>,
     *     call_sessions: EloquentCollection<int, CallSession>,
     *     communication_events: EloquentCollection<int, CommunicationEvent>,
     *     operational_events: EloquentCollection<int, OperationalEvent>,
     *     approval_events: EloquentCollection<int, ApprovalEvent>,
     * }
     */
    public function resolveBefore(Conversation $conversation, Carbon $before, int $limit): array
    {
        $authority = $this->canonical->resolve($conversation);
        $normalizedPhone = $this->phoneFor($authority);
        $customer = $this->customerForConversation($authority, $normalizedPhone);
        $storageIds = $this->conversationTimeline->canonicalStorageIds($authority);
        $calls = $this->callSessionTimeline->forAuthority(
            $authority,
            $storageIds,
            $normalizedPhone,
            $customer?->id,
            $limit,
            $before,
        );

        if ($customer instanceof Customer) {
            $resolved = $this->resolveForCustomerBefore(
                $customer,
                $normalizedPhone,
                $before,
                $limit,
                $authority,
                $storageIds,
            );
            $resolved['call_sessions'] = $calls;

            return $resolved;
        }

        return [
            'messages' => $this->conversationTimeline->forConversationBefore($authority, $before, $limit),
            'call_sessions' => $calls,
            'communication_events' => new EloquentCollection,
            'operational_events' => new EloquentCollection,
            'approval_events' => new EloquentCollection,
        ];
    }

    /**
     * Evidence explicitly linked to this repair order only - no customer time-window inference.
     *
     * @return array{
     *     messages: Collection<int, \App\Ark\Operations\Conversations\ConversationMessage>,
     *     call_sessions: EloquentCollection<int, CallSession>,
     *     communication_events: EloquentCollection<int, CommunicationEvent>,
     *     operational_events: EloquentCollection<int, OperationalEvent>,
     *     approval_events: EloquentCollection<int, ApprovalEvent>,
     * }
     */
    public function resolveForRepairOrder(RepairOrder $repairOrder, int $limit): array
    {
        return [
            'messages' => $this->conversationTimeline->forRepairOrder($repairOrder, $limit),
            'call_sessions' => $this->callSessionTimeline->forRepairOrder($repairOrder, $limit),
            'communication_events' => CommunicationEvent::query()
                ->with(['repairOrder.vehicle', 'repairOrder.customer', 'creator'])
                ->where('repair_order_id', $repairOrder->id)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(),
            'operational_events' => OperationalEvent::query()
                ->with('actor:id,name')
                ->whereIn('event_name', OperationalEventEntryMapper::CUSTOMER_TIMELINE_NAMES)
                ->where('aggregate_type', RepairOrder::class)
                ->where('aggregate_id', $repairOrder->id)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(),
            'approval_events' => ApprovalEvent::query()
                ->with(['visit.customer', 'visit.vehicle', 'revocation'])
                ->where('visit_id', $repairOrder->id)
                ->orderByDesc('approved_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(),
        ];
    }

    /**
     * @param  list<int>|null  $storageIds
     * @return array{
     *     messages: Collection<int, \App\Ark\Operations\Conversations\ConversationMessage>,
     *     call_sessions: EloquentCollection<int, CallSession>,
     *     communication_events: EloquentCollection<int, CommunicationEvent>,
     *     operational_events: EloquentCollection<int, OperationalEvent>,
     *     approval_events: EloquentCollection<int, ApprovalEvent>,
     * }
     */
    public function resolveForCustomer(
        Customer $customer,
        ?string $normalizedPhone,
        int $limit,
        ?Conversation $authority = null,
        ?array $storageIds = null,
    ): array {
        [$repairOrderIds, $vehicleIds] = $this->repairOrderAndVehicleIdsForCustomer($customer);

        // A known customer has one relationship history. Opening the phone endpoint
        // still shows hub email and the other conversations that belong to that customer.
        $messages = $this->conversationTimeline->forCustomerRelationship($customer, $normalizedPhone, $limit);
        if ($messages->isEmpty() && $authority instanceof Conversation) {
            $messages = $this->conversationTimeline->forConversation($authority, $limit);
        }

        // When $authority is set, resolve()/resolveBefore() already loaded calls via forAuthority
        // and overwrite call_sessions. Skip a second identical forAuthority scan here.
        $calls = $authority instanceof Conversation
            ? new EloquentCollection
            : $this->callSessionTimeline->forCustomer($customer, $limit);

        return [
            'messages' => $messages,
            'call_sessions' => $calls,
            'communication_events' => CommunicationEvent::query()
                ->with(['repairOrder.vehicle', 'repairOrder.customer', 'creator'])
                ->whereHas('repairOrder', fn ($query) => $query->where('customer_id', $customer->id))
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(),
            'operational_events' => $this->operationalEventsForCustomer($repairOrderIds, $vehicleIds, $limit),
            'approval_events' => ApprovalEvent::query()
                ->with(['visit.customer', 'visit.vehicle', 'revocation'])
                ->whereHas('visit', fn ($query) => $query->where('customer_id', $customer->id))
                ->orderByDesc('approved_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(),
        ];
    }

    /**
     * @param  list<int>|null  $storageIds
     * @return array{
     *     messages: Collection<int, \App\Ark\Operations\Conversations\ConversationMessage>,
     *     call_sessions: EloquentCollection<int, CallSession>,
     *     communication_events: EloquentCollection<int, CommunicationEvent>,
     *     operational_events: EloquentCollection<int, OperationalEvent>,
     *     approval_events: EloquentCollection<int, ApprovalEvent>,
     * }
     */
    public function resolveForCustomerBefore(
        Customer $customer,
        ?string $normalizedPhone,
        Carbon $before,
        int $limit,
        ?Conversation $authority = null,
        ?array $storageIds = null,
    ): array {
        [$repairOrderIds, $vehicleIds] = $this->repairOrderAndVehicleIdsForCustomer($customer);

        $messages = $this->conversationTimeline->forCustomerRelationshipBefore($customer, $before, $normalizedPhone, $limit);
        if ($messages->isEmpty() && $authority instanceof Conversation) {
            $messages = $this->conversationTimeline->forConversationBefore($authority, $before, $limit);
        }

        // Same as resolveForCustomer: authority callers supply calls; do not double-scan.
        $calls = $authority instanceof Conversation
            ? new EloquentCollection
            : $this->callSessionTimeline->forCustomerBefore($customer, $before, $limit);

        return [
            'messages' => $messages,
            'call_sessions' => $calls,
            'communication_events' => CommunicationEvent::query()
                ->with(['repairOrder.vehicle', 'repairOrder.customer', 'creator'])
                ->whereHas('repairOrder', fn ($query) => $query->where('customer_id', $customer->id))
                ->where('occurred_at', '<', $before)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(),
            'operational_events' => $this->operationalEventsForCustomerBefore($repairOrderIds, $vehicleIds, $before, $limit),
            'approval_events' => ApprovalEvent::query()
                ->with(['visit.customer', 'visit.vehicle', 'revocation'])
                ->whereHas('visit', fn ($query) => $query->where('customer_id', $customer->id))
                ->where('approved_at', '<', $before)
                ->orderByDesc('approved_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get(),
        ];
    }

    /**
     * @param  Collection<int, int|string>  $repairOrderIds
     * @param  Collection<int, int|string>  $vehicleIds
     * @return EloquentCollection<int, OperationalEvent>
     */
    private function operationalEventsForCustomer(Collection $repairOrderIds, Collection $vehicleIds, int $limit): EloquentCollection
    {
        if ($repairOrderIds->isEmpty() && $vehicleIds->isEmpty()) {
            return new EloquentCollection;
        }

        return OperationalEvent::query()
            ->with('actor:id,name')
            ->whereIn('event_name', OperationalEventEntryMapper::CUSTOMER_TIMELINE_NAMES)
            ->where(function ($query) use ($repairOrderIds, $vehicleIds): void {
                if ($repairOrderIds->isNotEmpty()) {
                    $query->where(function ($scoped) use ($repairOrderIds): void {
                        $scoped->where('aggregate_type', RepairOrder::class)
                            ->whereIn('aggregate_id', $repairOrderIds);
                    });
                }

                if ($vehicleIds->isNotEmpty()) {
                    $method = $repairOrderIds->isNotEmpty() ? 'orWhere' : 'where';

                    $query->{$method}(function ($scoped) use ($vehicleIds): void {
                        $scoped->where('aggregate_type', Vehicle::class)
                            ->whereIn('aggregate_id', $vehicleIds);
                    });
                }
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Collection<int, int|string>  $repairOrderIds
     * @param  Collection<int, int|string>  $vehicleIds
     * @return EloquentCollection<int, OperationalEvent>
     */
    private function operationalEventsForCustomerBefore(
        Collection $repairOrderIds,
        Collection $vehicleIds,
        Carbon $before,
        int $limit,
    ): EloquentCollection {
        if ($repairOrderIds->isEmpty() && $vehicleIds->isEmpty()) {
            return new EloquentCollection;
        }

        return OperationalEvent::query()
            ->with('actor:id,name')
            ->whereIn('event_name', OperationalEventEntryMapper::CUSTOMER_TIMELINE_NAMES)
            ->where('occurred_at', '<', $before)
            ->where(function ($query) use ($repairOrderIds, $vehicleIds): void {
                if ($repairOrderIds->isNotEmpty()) {
                    $query->where(function ($scoped) use ($repairOrderIds): void {
                        $scoped->where('aggregate_type', RepairOrder::class)
                            ->whereIn('aggregate_id', $repairOrderIds);
                    });
                }

                if ($vehicleIds->isNotEmpty()) {
                    $method = $repairOrderIds->isNotEmpty() ? 'orWhere' : 'where';

                    $query->{$method}(function ($scoped) use ($vehicleIds): void {
                        $scoped->where('aggregate_type', Vehicle::class)
                            ->whereIn('aggregate_id', $vehicleIds);
                    });
                }
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    private function phoneFor(Conversation $conversation): ?string
    {
        if ($conversation->contact_surface === ConversationContactSurface::Phone) {
            $raw = (string) $conversation->contact_address;
            // Archived release addresses are not live routing keys.
            if (str_contains($raw, '#hist:')) {
                return null;
            }

            return PhoneNumber::normalize($raw);
        }

        $sms = $conversation->smsPhone();

        return $sms !== null ? PhoneNumber::normalize((string) $sms) : null;
    }

    private function customerForConversation(Conversation $conversation, ?string $normalizedPhone): ?Customer
    {
        $memoKey = 'timeline.customer.'.(int) $conversation->id.'|'.($normalizedPhone ?? '');

        /** @var Customer|null $customer */
        $customer = $this->memo->remember($memoKey, function () use ($conversation, $normalizedPhone): ?Customer {
            if ($conversation->customer_id !== null) {
                return Customer::query()->find($conversation->customer_id);
            }

            $participantCustomerId = ConversationParticipant::query()
                ->where('conversation_id', $conversation->id)
                ->where('participant_type', ConversationParticipantType::Customer)
                ->whereNotNull('customer_id')
                ->value('customer_id');

            if ($participantCustomerId !== null) {
                return Customer::query()->find($participantCustomerId);
            }

            $linkedCustomerId = $conversation->linkedCustomerId();

            if ($linkedCustomerId !== null) {
                return Customer::query()->find($linkedCustomerId);
            }

            // Do not resolve customer from mutable phone alone for redirected storage —
            // shared/reassigned numbers must not inherit via contact matching.
            if ($conversation->canonical_conversation_id !== null || $normalizedPhone === null) {
                return null;
            }

            return Customer::query()->where('phone', $normalizedPhone)->first();
        });

        return $customer;
    }

    /**
     * @return array{0: \Illuminate\Support\Collection<int, mixed>, 1: \Illuminate\Support\Collection<int, mixed>}
     */
    private function repairOrderAndVehicleIdsForCustomer(Customer $customer): array
    {
        /** @var array{0: \Illuminate\Support\Collection<int, mixed>, 1: \Illuminate\Support\Collection<int, mixed>} $pair */
        $pair = $this->memo->remember('timeline.ro_vehicle.'.$customer->id, function () use ($customer): array {
            $rows = RepairOrder::query()
                ->where('customer_id', $customer->id)
                ->get(['id', 'vehicle_id']);

            return [
                $rows->pluck('id'),
                $rows->pluck('vehicle_id')->filter()->unique()->values(),
            ];
        });

        return $pair;
    }
}
