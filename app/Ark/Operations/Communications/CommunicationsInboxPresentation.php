<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationCollaborationPanel;
use App\Ark\Operations\Conversations\ConversationPinning;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Intake\VisitCheckInAction;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Timeline\OperationalEventEntry;
use App\Ark\Operations\Timeline\OperationalEventKind;
use App\Ark\Operations\Timeline\OperationalEventTone;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

final class CommunicationsInboxPresentation
{
    public function __construct(
        private readonly ConversationWork $work,
        private readonly VisitCheckInAction $checkInAction,
    ) {}

    /**
     * With a viewer, a conversation is unread for them when the customer wrote after their read mark, or they have
     * none.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function decorateList(array $items, ?User $viewer = null): array
    {
        $ids = [];
        foreach ($items as $item) {
            foreach ($this->conversationIdsForItem($item) as $id) {
                $ids[] = $id;
            }
        }

        $conversations = $ids === []
            ? collect()
            : Conversation::query()->with('owner:id,name')->whereIn('id', array_unique($ids))->get()->keyBy('id');

        $unread = $viewer === null || $ids === [] ? [] : $this->unreadFor(array_values(array_unique($ids)), (int) $viewer->id);

        return array_values(array_map(function (array $item) use ($conversations, $unread): array {
            $conversation = $conversations->get($this->conversationId($item));
            $lane = $conversation instanceof Conversation
                ? $this->work->lane($conversation)
                : (string) ($item['lane'] ?? 'needs');
            $badge = $conversation instanceof Conversation
                ? $this->work->badgeLabel($conversation)
                : (string) ($item['lane_label'] ?? $this->laneTitle($lane));
            $name = (string) ($item['headline'] ?? $item['name'] ?? 'Unknown');
            $rawAssigned = trim((string) ($conversation?->owner?->name
                ?? $item['assigned_name']
                ?? $item['assigned_label']
                ?? ''));
            // Treat presentation already-normalized labels as unassigned when empty/placeholder.
            if (in_array(strtolower($rawAssigned), ['', 'unassigned', 'unowned'], true)) {
                $rawAssigned = '';
            } elseif (str_starts_with(strtolower($rawAssigned), 'assigned to ')) {
                $rawAssigned = trim(substr($rawAssigned, strlen('Assigned to ')));
            } elseif (strtolower($rawAssigned) === 'assigned') {
                $rawAssigned = '';
            }
            $preview = trim((string) ($item['snippet'] ?? ''));
            if ($preview === '') {
                $preview = trim((string) ($item['preview'] ?? ''));
            }

            $overdue = $conversation instanceof Conversation && $this->work->isFollowUpOverdue($conversation);

            $item['lane'] = $lane;
            $item['badge'] = $overdue ? 'Follow-up overdue' : $badge;
            $item['badge_tone'] = match (true) {
                $overdue => 'urgent',
                $badge === 'Follow-up today' => 'follow',
                default => $lane,
            };
            $item['initials'] = $this->initials($name);
            $item['owner_id'] = $conversation?->owned_by_user_id ?? ($item['owner_id'] ?? null);
            $item['assigned_name'] = $rawAssigned !== '' ? $rawAssigned : null;
            $item['assigned_label'] = $rawAssigned !== '' ? 'Assigned to '.$rawAssigned : 'Unassigned';
            $item['owner_initials'] = $this->initials($rawAssigned);
            $item['preview'] = $preview;
            if ($conversation instanceof Conversation && ! array_key_exists('unread', $item)) {
                // Grouped discussions are unread when any sibling endpoint is unread for this viewer.
                $item['unread'] = false;
                foreach ($this->conversationIdsForItem($item) as $endpointId) {
                    if (isset($unread[$endpointId])) {
                        $item['unread'] = true;
                        break;
                    }
                }
            }

            return $item;
        }, $items));
    }

    /**
     * Primary conversation id plus any sibling endpoint ids attached by list grouping.
     *
     * @param  array<string, mixed>  $item
     * @return list<int>
     */
    private function conversationIdsForItem(array $item): array
    {
        $ids = [];
        $primary = $this->conversationId($item);
        if ($primary > 0) {
            $ids[] = $primary;
        }

        foreach ($item['endpoint_keys'] ?? [] as $key) {
            if (! is_string($key) || ! str_starts_with($key, 'conversation:')) {
                continue;
            }
            $id = (int) substr($key, strlen('conversation:'));
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<int>  $conversationIds
     * @return array<int, true>
     */
    private function unreadFor(array $conversationIds, int $userId): array
    {
        $latestInbound = DB::table('conversation_messages')
            ->whereIn('conversation_id', $conversationIds)
            ->where('direction', 'inbound')
            ->selectRaw('conversation_id, MAX(occurred_at) AS last_inbound')
            ->groupBy('conversation_id')
            ->pluck('last_inbound', 'conversation_id');
        $reads = DB::table('conversation_reads')
            ->whereIn('conversation_id', $conversationIds)
            ->where('user_id', $userId)
            ->pluck('read_through_at', 'conversation_id');

        $unread = [];
        foreach ($latestInbound as $conversationId => $at) {
            if (! isset($reads[$conversationId]) || Carbon::parse((string) $at)->greaterThan(Carbon::parse((string) $reads[$conversationId]))) {
                $unread[(int) $conversationId] = true;
            }
        }

        return $unread;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function applyOwnerFilter(array $items, string $ownerFilter, User $viewer): array
    {
        return match ($ownerFilter) {
            'mine' => array_values(array_filter(
                $items,
                fn (array $item): bool => (int) ($item['owner_id'] ?? 0) === (int) $viewer->id,
            )),
            'unassigned' => array_values(array_filter(
                $items,
                fn (array $item): bool => (int) ($item['owner_id'] ?? 0) === 0,
            )),
            default => $items,
        };
    }

    /**
     * @param  array<string, mixed>|null  $thread
     * @param  array<string, mixed>  $selected
     * @return array<string, mixed>|null
     */
    public function decorateThread(?array $thread, array $selected): ?array
    {
        if ($thread === null) {
            return null;
        }

        $conversation = $this->conversationFrom($selected);
        $lane = $conversation instanceof Conversation
            ? $this->work->lane($conversation)
            : (string) ($selected['lane'] ?? 'needs');
        $identity = is_array($thread['identity'] ?? null) ? $thread['identity'] : [];
        $identity['lane'] = $lane;
        $identity['lane_label'] = $conversation instanceof Conversation
            ? $this->work->laneLabel($conversation)
            : $this->laneTitle($lane);
        $last = $this->lastEvidence($thread['events'] ?? []);
        $identity['last_interaction_label'] = filled($last['age'])
            ? trim($last['activity'].' '.$last['age'])
            : '';
        $attribution = $this->staffAttribution($thread['events'] ?? []);
        if ($attribution['last_replied_by'] !== null) {
            $identity['last_replied_by'] = $attribution['last_replied_by'];
        }
        if ($attribution['last_noted_by'] !== null) {
            $identity['last_noted_by'] = $attribution['last_noted_by'];
        }
        // last_handled_by = most recent customer-facing reply or internal note (not a page view).
        if ($attribution['last_handled_by'] !== null) {
            $identity['last_handled_by'] = $attribution['last_handled_by'];
        }
        $thread['identity'] = $identity;
        $thread['decision'] = $this->decision($conversation, $lane, $last, is_array($thread['decision']['work'] ?? null) ? $thread['decision']['work'] : null);
        foreach (['last_handled_by', 'last_replied_by', 'last_noted_by'] as $key) {
            if ($attribution[$key] !== null) {
                $thread[$key] = $attribution[$key];
            }
        }

        return $thread;
    }

    /**
     * @param  array<string, mixed>|null  $context
     * @param  array<string, mixed>  $selected
     * @return array<string, mixed>|null
     */
    public function decorateContext(?array $context, array $selected, string $filter, string $ownerFilter): ?array
    {
        if ($context === null) {
            return null;
        }

        $conversation = $this->conversationFrom($selected);
        $customerId = (int) (data_get($context, 'customer.id') ?: data_get($context, 'customer_id') ?: ($selected['customer_id'] ?? 0));
        $customer = $customerId > 0 ? Customer::query()->find($customerId) : null;
        $primary = is_array($context['primary_ro'] ?? null) ? $context['primary_ro'] : [];
        $existingWork = is_array($context['work'] ?? null) ? $context['work'] : [];

        $context['customer_url'] = $customer instanceof Customer
            ? route('operations.customers.show', $customer)
            : ($context['customer_url'] ?? null);
        $context['customer_primary_phone'] = $customer instanceof Customer && filled($customer->phone)
            ? (PhoneNumber::display((string) $customer->phone) ?? (string) $customer->phone)
            : null;
        $context['recent_visits'] = $this->recentVisits($customer);
        $visitRepairOrderId = $primary['repair_order_id'] ?? data_get($context, 'current_visit.repair_order_id');
        $context['shop'] = $this->shopContext($customer, filled($visitRepairOrderId) ? (int) $visitRepairOrderId : null);
        $context['vehicle'] = [
            'label' => $primary['vehicle'] ?? data_get($context, 'current_visit.vehicle_label'),
            'ro_number' => $primary['number'] ?? data_get($context, 'current_visit.ro_label'),
            'status' => $primary['status'] ?? data_get($context, 'current_visit.lifecycle_label'),
            'url' => $primary['url'] ?? null,
        ];
        $context['open_repair_orders'] = $this->openRepairOrderSummaries($customer, $context);
        // Relationship overlays already set lead_id; copy from the selected inbox row when absent
        // so Check In can prefill website-lead names without resolving Conversations here.
        if ((int) ($context['lead_id'] ?? 0) <= 0 && (int) ($selected['lead_id'] ?? 0) > 0) {
            $context['lead_id'] = (int) $selected['lead_id'];
        }
        $context['check_in'] = $this->checkInAction->forContext($context, auth()->user());

        if ($conversation instanceof Conversation) {
            $viewer = auth()->user();
            $context['collaboration'] = $viewer !== null && app(ConversationCollaborationAccess::class)->canCollaborate($viewer)
                ? app(ConversationCollaborationPanel::class)->forViewer($viewer, $conversation, CommunicationsInbox::url(['conversation' => $conversation->id]))
                : null;

            $ownerName = $conversation->owner?->name ?? 'Unassigned';
            $followUpDue = $conversation->follow_up_due_at
                ?->timezone(config('app.display_timezone'))->format('D M j, g:i A');
            $pinning = app(ConversationPinning::class);
            $canOrganize = $viewer !== null && $viewer->can(ArkCapability::CommunicationsOrganize->value);
            $canPinPersonal = $viewer !== null && $viewer->can(ArkCapability::CommunicationsPinPersonal->value);
            $canPinShop = $viewer !== null && $viewer->can(ArkCapability::CommunicationsPinShop->value);

            $context['work'] = array_merge([
                'url' => route('operations.communications.conversations.work', $conversation),
                'lane' => $this->work->lane($conversation),
                'filter' => $filter,
                'owner' => $ownerFilter,
                'advisors' => is_array($context['assignable_advisors'] ?? null) ? $context['assignable_advisors'] : [],
                'default_due_at' => ShopDisplayTimezone::now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i'),
                'posture_changed_at' => $conversation->posture_changed_at?->toIso8601String(),
                'owned_by_user_id' => $conversation->owned_by_user_id,
                'owner_name' => $ownerName,
                'lane_label' => $this->work->laneLabel($conversation),
                'follow_up_due_label' => $followUpDue,
                // Conversation follow-ups share the assignee until a dedicated follow-up owner exists.
                'follow_up_owner_name' => $followUpDue !== null && $conversation->owned_by_user_id !== null
                    ? $ownerName
                    : null,
                'follow_up_pending' => $followUpDue !== null,
                'can_organize' => $canOrganize,
                'can_pin_personal' => $canPinPersonal,
                'can_pin_shop' => $canPinShop,
                'pin_personal' => $viewer !== null && $pinning->isPinnedPersonal($conversation, $viewer),
                'pin_shop' => $pinning->isPinnedShop($conversation),
            ], array_filter([
                'url' => $existingWork['url'] ?? null,
                'advisors' => $existingWork['advisors'] ?? null,
                'last_handled_by' => $existingWork['last_handled_by'] ?? ($context['last_handled_by'] ?? null),
                'last_replied_by' => $existingWork['last_replied_by'] ?? ($context['last_replied_by'] ?? null),
                'last_noted_by' => $existingWork['last_noted_by'] ?? ($context['last_noted_by'] ?? null),
            ]));
        }

        return $context;
    }

    /**
     * @param  array{body: string, age: string, outbound: bool, title: string, kind: string, activity: string}  $last
     * @param  array<string, mixed>|null  $existingWork
     * @return array<string, mixed>
     */
    private function decision(?Conversation $conversation, string $lane, array $last, ?array $existingWork): array
    {
        $overdue = $conversation instanceof Conversation && $this->work->isFollowUpOverdue($conversation);
        $tone = $overdue ? 'overdue' : $lane;

        if ($lane === 'archived') {
            $title = 'Archived';
            $prompt = 'Archived from the active Inbox. Restores automatically when the customer contacts again.';
            $excerpt = '';
        } elseif ($lane === 'spam') {
            $title = 'Spam';
            $prompt = 'Held outside the active Inbox until restored. New inbound stays in Spam.';
            $excerpt = '';
        } elseif ($lane === 'resolved') {
            $actor = $conversation?->owner?->name;
            $when = $conversation?->resolved_at
                ? ShopDisplayTimezone::format($conversation->resolved_at, 'M j · g:i A')
                : null;
            $title = 'Resolved';
            // Staff resolving a conversation always own it; one no one owns was filed as history (a document send).
            $prompt = $actor !== null
                ? 'Resolved by '.$actor.($when ? ' at '.$when.'.' : '.')
                : 'Nothing to do: filed as history'.($when ? ' at '.$when.'.' : '.');
            $excerpt = '';
        } elseif ($overdue) {
            $when = $conversation?->follow_up_due_at
                ? ShopDisplayTimezone::format($conversation->follow_up_due_at, 'M j · g:i A')
                : null;
            $title = 'Follow-up overdue';
            $prompt = 'Follow-up overdue'.($when ? ' since '.$when.'.' : '.');
            $excerpt = '';
        } elseif ($lane === 'waiting') {
            $when = $conversation?->follow_up_due_at
                ? ShopDisplayTimezone::format($conversation->follow_up_due_at, 'M j · g:i A')
                : ($conversation?->posture_changed_at
                    ? ShopDisplayTimezone::format($conversation->posture_changed_at, 'M j · g:i A')
                    : null);
            $title = 'Waiting';
            $prompt = $conversation?->follow_up_due_at
                ? 'Open - follow-up scheduled'.($when ? ' for '.$when : '').'. Moves to Needs attention when overdue.'
                : 'Open - waiting on the customer'.($when ? ' since '.$when : '').'. Not forgotten.';
            $excerpt = '';
        } else {
            $title = $last['title'] !== '' ? $last['title'] : 'Needs attention';
            $prompt = match ($last['kind']) {
                'sms', 'messenger', 'email' => $last['outbound']
                    ? 'Shop action may be due. Schedule a follow-up, mark waiting, or resolve.'
                    : 'Customer wrote last - reply if needed, mark waiting if the shop is working this, or resolve if finished.',
                'missed_call', 'voicemail', 'call', 'recording' => 'Shop action is due. Call back, reply, or resolve.',
                default => 'Shop action may be due. Reply if needed, mark waiting, or resolve.',
            };
            $excerpt = $last['body'];
        }

        $work = $existingWork;
        if ($work === null && $conversation instanceof Conversation) {
            $work = [
                'url' => route('operations.communications.conversations.work', $conversation),
                'lane' => $lane,
                'filter' => request()->string('filter')->toString() ?: $lane,
                'owner' => request()->string('owner')->toString() ?: 'everyone',
                'default_due_at' => ShopDisplayTimezone::now()->addDay()->setTime(8, 0)->format('Y-m-d\TH:i'),
                'posture_changed_at' => $conversation->posture_changed_at?->toIso8601String(),
            ];
        }

        return [
            'tone' => $tone,
            'title' => $title,
            'age' => $last['age'],
            'excerpt' => $excerpt,
            'prompt' => $prompt,
            'lane' => $lane,
            'work' => $work,
        ];
    }

    /**
     * Staff attribution from timeline evidence only (never from viewing the thread).
     *
     * - last_replied_by: last customer-facing shop outbound (SMS/email/call/etc.)
     * - last_noted_by: last internal note author
     * - last_handled_by: most recent of those two
     *
     * @param  list<mixed>  $events
     * @return array{last_replied_by: ?string, last_noted_by: ?string, last_handled_by: ?string}
     */
    private function staffAttribution(array $events): array
    {
        $skipActors = ['customer', 'system', 'inbound', 'outbound', 'shop', 'unknown'];
        $lastReplied = null;
        $lastNoted = null;

        for ($i = count($events) - 1; $i >= 0; $i--) {
            $event = $events[$i];
            $actor = null;
            $isNote = false;
            $isCustomerFacingShop = false;

            if ($event instanceof OperationalEventEntry) {
                $actor = trim((string) ($event->actor ?? ''));
                $isNote = $event->kind === OperationalEventKind::InternalNote
                    || $event->tone === OperationalEventTone::Internal;
                $isCustomerFacingShop = ! $isNote && $event->tone === OperationalEventTone::Shop;
            } elseif (is_array($event)) {
                $direction = strtolower((string) ($event['direction'] ?? ''));
                $tone = strtolower((string) ($event['tone'] ?? ''));
                $kind = (string) ($event['kind'] ?? '');
                $actor = trim((string) ($event['actor'] ?? $event['actor_name'] ?? ''));
                $isNote = $kind === OperationalEventKind::InternalNote->value
                    || $tone === 'internal'
                    || $direction === 'internal';
                $isCustomerFacingShop = ! $isNote && (
                    in_array($direction, ['outbound', 'shop'], true) || $tone === 'shop'
                );
            }

            if ($actor === '' || in_array(strtolower($actor), $skipActors, true)) {
                continue;
            }

            if ($isNote && $lastNoted === null) {
                $lastNoted = $actor;
            }
            if ($isCustomerFacingShop && $lastReplied === null) {
                $lastReplied = $actor;
            }
            if ($lastNoted !== null && $lastReplied !== null) {
                break;
            }
        }

        return [
            'last_replied_by' => $lastReplied,
            'last_noted_by' => $lastNoted,
            'last_handled_by' => $lastReplied ?? $lastNoted,
        ];
    }

    /**
     * @param  list<mixed>  $events
     * @return array{body: string, age: string, outbound: bool, title: string, kind: string, activity: string}
     */
    private function lastEvidence(array $events): array
    {
        $empty = [
            'body' => '',
            'age' => '',
            'outbound' => false,
            'title' => '',
            'kind' => '',
            'activity' => '',
        ];

        for ($i = count($events) - 1; $i >= 0; $i--) {
            $event = $events[$i];
            if ($event instanceof OperationalEventEntry) {
                $kind = $event->kind->value;
                $outbound = $event->tone === OperationalEventTone::Shop;
                $body = trim((string) ($event->body ?? ''));
                if ($body === '' || $body === '(attachment)') {
                    $body = $event->headline;
                }

                return [
                    'body' => $body,
                    'age' => $event->occurredAt->diffForHumans(short: true),
                    'outbound' => $outbound,
                    'title' => $this->evidenceTitle($kind, $outbound),
                    'kind' => $kind,
                    'activity' => $this->activityLabel($kind),
                ];
            }

            if (is_array($event)) {
                $body = trim((string) ($event['body'] ?? $event['headline'] ?? ''));
                if ($body === '') {
                    continue;
                }
                $kind = (string) ($event['kind'] ?? OperationalEventKind::Sms->value);
                $direction = (string) ($event['direction'] ?? 'inbound');
                $outbound = in_array($direction, ['outbound', 'shop'], true);

                return [
                    'body' => $body,
                    'age' => (string) ($event['occurred_at_label'] ?? ''),
                    'outbound' => $outbound,
                    'title' => $this->evidenceTitle($kind, $outbound),
                    'kind' => $kind,
                    'activity' => $this->activityLabel($kind),
                ];
            }
        }

        return $empty;
    }

    private function evidenceTitle(string $kind, bool $outbound): string
    {
        return match ($kind) {
            OperationalEventKind::Sms->value,
            OperationalEventKind::Messenger->value,
            OperationalEventKind::Email->value => $outbound ? 'Shop wrote last' : 'Customer wrote last',
            OperationalEventKind::MissedCall->value => 'Missed call',
            OperationalEventKind::Voicemail->value => 'Voicemail',
            OperationalEventKind::Call->value,
            OperationalEventKind::Recording->value => 'Call',
            OperationalEventKind::Portal->value,
            OperationalEventKind::PortalActivity->value,
            OperationalEventKind::EstimateViewed->value => 'Portal activity',
            OperationalEventKind::EstimateSent->value => 'Estimate sent',
            OperationalEventKind::Approval->value => 'Approval recorded',
            OperationalEventKind::Payment->value => 'Payment recorded',
            OperationalEventKind::VehicleStatus->value,
            OperationalEventKind::StatusChange->value => 'Repair order updated',
            OperationalEventKind::Inspection->value => 'Inspection updated',
            OperationalEventKind::Appointment->value => 'Appointment',
            OperationalEventKind::InternalNote->value => 'Internal note',
            'website_request' => 'Website request',
            default => 'Activity',
        };
    }

    private function activityLabel(string $kind): string
    {
        return match ($kind) {
            OperationalEventKind::Sms->value,
            OperationalEventKind::Messenger->value,
            OperationalEventKind::Email->value => 'Last text',
            OperationalEventKind::MissedCall->value,
            OperationalEventKind::Voicemail->value,
            OperationalEventKind::Call->value,
            OperationalEventKind::Recording->value => 'Last call',
            OperationalEventKind::Portal->value,
            OperationalEventKind::PortalActivity->value,
            OperationalEventKind::EstimateViewed->value,
            OperationalEventKind::EstimateSent->value => 'Last portal activity',
            OperationalEventKind::InternalNote->value => 'Last internal note',
            'website_request' => 'Website request',
            default => 'Last activity',
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentVisits(?Customer $customer): array
    {
        if (! $customer instanceof Customer) {
            return [];
        }

        return RepairOrder::query()
            ->where('customer_id', $customer->id)
            ->latest('id')
            ->limit(4)
            ->get()
            ->map(fn (RepairOrder $repairOrder): array => [
                'number' => 'RO '.$repairOrder->repair_order_id,
                'date' => optional($repairOrder->created_at)->timezone(config('app.display_timezone'))->format('m/d/Y'),
                'status' => $repairOrder->statusDisplayLabel(),
                'url' => route('operations.repair-orders.show', $repairOrder),
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<array{repair_order_id: ?int, number: string, vehicle: ?string, status: string, url: string}>
     */
    private function openRepairOrderSummaries(?Customer $customer, array $context): array
    {
        if (is_array($context['open_repair_orders'] ?? null) && $context['open_repair_orders'] !== []) {
            return array_values(array_filter(array_map(function (mixed $row): ?array {
                if (! is_array($row)) {
                    return null;
                }

                $id = (int) ($row['repair_order_id'] ?? $row['id'] ?? 0);

                return [
                    'repair_order_id' => $id > 0 ? $id : null,
                    'number' => (string) ($row['number'] ?? $row['ro_number'] ?? ''),
                    'vehicle' => filled($row['vehicle'] ?? null) ? (string) $row['vehicle'] : null,
                    'status' => (string) ($row['status'] ?? ''),
                    'url' => (string) ($row['url'] ?? ''),
                ];
            }, $context['open_repair_orders'])));
        }

        if (! $customer instanceof Customer) {
            $primary = is_array($context['primary_ro'] ?? null) ? $context['primary_ro'] : [];
            if ($primary === [] || ! filled($primary['url'] ?? null)) {
                return [];
            }

            $id = (int) ($primary['repair_order_id'] ?? 0);

            return [[
                'repair_order_id' => $id > 0 ? $id : null,
                'number' => (string) ($primary['number'] ?? ''),
                'vehicle' => filled($primary['vehicle'] ?? null) ? (string) $primary['vehicle'] : null,
                'status' => (string) ($primary['status'] ?? ''),
                'url' => (string) $primary['url'],
            ]];
        }

        return RepairOrder::query()
            ->with('vehicle')
            ->where('customer_id', $customer->id)
            ->whereIn('status', RepairOrderStatus::operationalQueueValues())
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(function (RepairOrder $repairOrder): array {
                $vehicle = $repairOrder->vehicle;

                return [
                    'repair_order_id' => $repairOrder->id,
                    'number' => 'RO '.$repairOrder->repair_order_id,
                    'vehicle' => $vehicle !== null
                        ? trim(implode(' ', array_filter([(string) $vehicle->year, (string) $vehicle->make, (string) $vehicle->model])))
                        : null,
                    'status' => $repairOrder->statusDisplayLabel(),
                    'url' => route('operations.repair-orders.show', $repairOrder),
                ];
            })
            ->all();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function conversationFrom(array $item): ?Conversation
    {
        $id = $this->conversationId($item);

        return $id > 0
            ? Conversation::query()->with('owner:id,name')->find($id)
            : null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function conversationId(array $item): int
    {
        $key = (string) ($item['key'] ?? '');
        if (str_starts_with($key, 'conversation:')) {
            return (int) Str::after($key, 'conversation:');
        }

        return (int) ($item['conversation_id'] ?? 0);
    }

    private function laneTitle(string $lane): string
    {
        return match ($lane) {
            'waiting' => 'Waiting',
            'resolved' => 'Resolved',
            default => 'Needs attention',
        };
    }

    private function initials(string $name): string
    {
        $name = trim($name);
        if ($name === '' || strcasecmp($name, 'Unassigned') === 0) {
            return '';
        }

        if (preg_match('/\d/', $name) === 1 && preg_match('/[A-Za-z]/', $name) !== 1) {
            return '';
        }

        $parts = preg_split('/\s+/', $name) ?: [];
        $letters = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $letters .= strtoupper(substr($part, 0, 1));
        }

        return $letters;
    }

    /**
     * What the advisor needs beside the conversation: the visit's approval and balance, and the next appointment.
     *
     * @return array{approval: ?string, approval_tone: string, balance: ?string, balance_tone: string, appointment: ?string, appointment_url: ?string}
     */
    private function shopContext(?Customer $customer, ?int $repairOrderId): array
    {
        $repairOrder = $repairOrderId !== null ? RepairOrder::query()->find($repairOrderId) : null;
        $approval = match (true) {
            $repairOrder === null => null,
            $repairOrder->status->is(RepairOrderStatus::WaitingApproval) => 'Waiting on approval',
            $repairOrder->status->is(RepairOrderStatus::Approved) => 'Approved',
            default => null,
        };
        $balance = $repairOrder?->balanceDue();
        $appointment = $customer === null ? null : Appointment::query()
            ->where('customer_id', $customer->id)
            ->where('starts_at', '>=', now())
            ->whereNotIn('status', ['canceled', 'no_show', 'completed'])
            ->orderBy('starts_at')
            ->first();

        return [
            'approval' => $approval,
            'approval_tone' => $approval === 'Approved' ? 'green' : 'yellow',
            'balance' => match (true) {
                $balance === null || ! $balance->hasIssuedInvoice => null,
                $balance->balanceDueCents > 0 => '$'.number_format($balance->balanceDueCents / 100, 2).' due',
                default => 'Paid',
            },
            'balance_tone' => $balance !== null && $balance->balanceDueCents > 0 ? 'orange' : 'green',
            'appointment' => $appointment?->starts_at?->timezone(config('app.display_timezone'))->format('D M j, g:i A'),
            'appointment_url' => $appointment !== null && Route::has('operations.appointments.show')
                ? route('operations.appointments.show', $appointment)
                : null,
        ];
    }
}
