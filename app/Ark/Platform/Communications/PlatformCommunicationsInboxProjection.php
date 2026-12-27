<?php

namespace App\Ark\Platform\Communications;

use App\Ark\Operations\Communications\CommunicationsInbox;
use App\Ark\Operations\Communications\CommunicationsInboxPresentation;
use App\Ark\Operations\Communications\CommunicationsSurfaceChannel;
use App\Ark\Operations\Communications\CommunicationsWorkspaceSignalPresenter;
use App\Ark\Operations\Communications\CommunicationsWorkspaceSignals;
use App\Ark\Operations\Communications\CoreCommunicationsWorkspaceSignals;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Conversations\CustomerCallContext;
use App\Ark\Operations\Conversations\CustomerCallContextResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\Leads\LeadConfirmationAuditConversation;
use App\Ark\Operations\Leads\LeadSource;
use App\Ark\Operations\Leads\LeadState;
use App\Ark\Operations\Leads\WebsiteLeadRequestPresentation;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Telephony\CallRecordingPlayback;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Native inbox data plane backed by Platform conversation authority.
 * Core Conversation owns whose turn it is.
 */
final class PlatformCommunicationsInboxProjection
{
    public function __construct(
        private readonly ArkCommunicationsClient $client,
        private readonly PlatformConversationCustomerResolver $customers,
        private readonly ConversationWork $work,
        private readonly CustomerCallContextResolver $callContext,
        private readonly WebsiteLeadRequestPresentation $websiteRequests,
        private readonly CallRecordingPlayback $playback,
        private readonly CommunicationsWorkspaceSignals $signals,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function inbox(
        ?User $viewer,
        ?string $selectedPublicId = null,
        string $filter = 'all',
        string $ownerFilter = 'everyone',
        ?int $selectedConversationId = null,
        ?int $selectedLeadId = null,
    ): array {
        if ($viewer === null) {
            return $this->empty($filter);
        }

        $filter = in_array($filter, ['needs', 'waiting', 'resolved', 'all'], true) ? $filter : 'all';

        // Raise the page size so All Inbox is not silently capped at a recent window of 80.
        $listed = $this->client->listConversations((int) $viewer->id, 500);
        if (! ($listed['ok'] ?? false)) {
            return $this->coreFallbackInbox(
                $viewer,
                $filter,
                (string) ($listed['message'] ?? 'ARK Communications is unavailable.'),
                $selectedConversationId,
                $selectedLeadId,
            );
        }

        /** @var list<array<string, mixed>> $conversations */
        $conversations = is_array($listed['conversations'] ?? null) ? $listed['conversations'] : [];

        $phoneMap = $this->customers->mapByNormalizedPhone(array_map(
            fn (array $row): string => (string) ($row['contact_address'] ?? ''),
            $conversations,
        ));

        $phones = [];
        foreach ($conversations as $row) {
            $normalized = PhoneNumber::normalize((string) ($row['contact_address'] ?? ''));
            if ($normalized !== null) {
                $phones[] = $normalized;
            }
        }

        $coreByPhone = $this->conversationsByPhone($phones);
        $shopByPhone = $this->callContext->mapForAttentionList($phones);
        $advisors = $this->assignableAdvisors();

        $allItems = [];
        foreach ($conversations as $row) {
            $publicId = (string) ($row['public_id'] ?? '');
            if ($publicId === '') {
                continue;
            }

            $contact = (string) ($row['contact_address'] ?? '');
            $normalized = PhoneNumber::normalize($contact) ?? $contact;
            $statedCustomerId = isset($row['core_customer_id']) ? (int) $row['core_customer_id'] : null;
            $customer = $this->customers->resolve($statedCustomerId, $contact, $phoneMap);
            $displayPhone = PhoneNumber::display($contact) ?? $contact;
            $title = $customer?->name ?? $displayPhone;
            $known = $customer !== null;
            $core = $normalized !== '' ? $coreByPhone->get($normalized) : null;
            $lane = $core instanceof Conversation ? $this->work->lane($core) : 'needs';
            $laneLabel = $core instanceof Conversation ? $this->work->laneLabel($core) : 'Needs attention';
            $ownerName = $core instanceof Conversation
                ? ($core->owner?->name ?? 'Unassigned')
                : 'Unassigned';
            $shop = $shopByPhone[$normalized] ?? null;
            $visitHint = $this->visitHint($shop);

            $allItems[] = [
                'key' => 'platform:'.$publicId,
                'kind' => 'conversation',
                'platform_conversation_public_id' => $publicId,
                'conversation_id' => $core?->id,
                'lane' => $lane,
                'lane_label' => $laneLabel,
                'headline' => $title,
                'title' => $title,
                'name' => $title,
                'subtitle' => $displayPhone,
                'phone' => $displayPhone,
                'normalized_phone' => $normalized,
                'email' => $customer?->email,
                'preview' => $this->smsPreview($row),
                'source_label' => 'SMS',
                'unread' => (bool) ($row['unread'] ?? false),
                'sort_at' => $row['last_message_at'] ?? null,
                'age_label' => $this->ageLabel($row['last_message_at'] ?? null),
                'pressure_score' => $lane === 'needs' ? 50 : 0,
                'customer_id' => $customer?->id,
                'known_customer' => $known,
                'link_status' => $known ? $ownerName : 'Unknown Customer · '.$ownerName,
                'channel_label' => 'SMS',
                'turn_label' => $ownerName,
                'shop_hint' => $visitHint,
                'assigned_label' => $ownerName,
                'select_url' => route('operations.communications.inbox', [
                    'filter' => $filter,
                    'platform_conversation' => $publicId,
                ]),
            ];
        }

        $this->mergeWebsiteLeads($allItems, $filter);
        $this->applyCallActivity($allItems, $filter);

        usort($allItems, function (array $a, array $b): int {
            return strcmp((string) ($b['sort_at'] ?? ''), (string) ($a['sort_at'] ?? ''));
        });

        $filterCounts = [
            'needs' => 0,
            'waiting' => 0,
            'resolved' => 0,
            'all' => count($allItems),
        ];
        foreach ($allItems as $item) {
            $lane = (string) ($item['lane'] ?? 'needs');
            if (isset($filterCounts[$lane])) {
                $filterCounts[$lane]++;
            }
        }

        $listItems = $filter === 'all'
            ? $allItems
            : array_values(array_filter(
                $allItems,
                fn (array $item): bool => ($item['lane'] ?? 'needs') === $filter,
            ));

        $presentation = app(CommunicationsInboxPresentation::class);
        $ownerFilter = in_array($ownerFilter, ['everyone', 'mine', 'unassigned'], true) ? $ownerFilter : 'everyone';
        $listItems = $presentation->decorateList($listItems);
        $ownerCounts = [
            'everyone' => count($listItems),
            'mine' => count(array_filter($listItems, fn (array $item): bool => (int) ($item['owner_id'] ?? 0) === (int) $viewer->id)),
            'unassigned' => count(array_filter($listItems, fn (array $item): bool => (int) ($item['owner_id'] ?? 0) === 0)),
        ];
        $listItems = $presentation->applyOwnerFilter($listItems, $ownerFilter, $viewer);

        $channelFilter = CommunicationsSurfaceChannel::fromQuery(request()->string('channel')->toString() ?: null);
        if ($channelFilter !== CommunicationsSurfaceChannel::All) {
            $listItems = array_values(array_filter(
                $listItems,
                function (array $item) use ($channelFilter): bool {
                    $hint = strtolower((string) ($item['channel'] ?? $item['source_label'] ?? $item['channel_label'] ?? ''));

                    return $hint === $channelFilter->value
                        || ($channelFilter === CommunicationsSurfaceChannel::Phone && in_array($hint, ['phone', 'call', 'calls', 'voicemail'], true))
                        || ($channelFilter === CommunicationsSurfaceChannel::Portal && in_array($hint, ['portal', 'website'], true));
                },
            ));
        }

        $matchedKeys = array_flip(array_map(
            static fn (array $item): string => (string) ($item['key'] ?? ''),
            $listItems,
        ));
        $selected = $this->selectItem(
            $allItems,
            $listItems,
            $selectedPublicId,
            $selectedConversationId,
            $selectedLeadId,
        );
        if (is_array($selected) && filled($selected['key'] ?? null) && ! isset($matchedKeys[(string) $selected['key']])) {
            $selected['out_of_filter'] = true;
        }

        $thread = null;
        $context = null;
        if ($selected !== null) {
            $built = $this->selectedThread($viewer, $selected, $advisors, $filter);
            $thread = $built['thread'];
            $context = $built['context'];
            $thread = $presentation->decorateThread($thread, $selected);
            $context = $presentation->decorateContext($context, $selected, $filter, $ownerFilter);
            if (is_array($thread) && is_array($context['work'] ?? null)) {
                $thread['decision']['work'] = $context['work'];
            }
            $thread = $this->applyLeadThreadHints($thread, $selected);
            [$thread, $context] = $this->applyWorkspaceSignals($thread, $context);
            if (! empty($selected['out_of_filter']) && is_array($thread)) {
                $thread['out_of_filter'] = true;
                $thread['show_in_all_url'] = CommunicationsInbox::url(array_filter([
                    'platform_conversation' => $selectedPublicId,
                    'conversation' => $selectedConversationId,
                    'lead' => $selectedLeadId,
                ]));
            }
        }

        $workspace = [
            'section' => 'inbox',
            'list_items' => $listItems,
            'list_count' => count($listItems),
            'filter_counts' => $filterCounts,
            'selected' => $selected,
            'thread' => $thread,
            'context' => $context,
            'platform_backed' => true,
            'owner_filter' => $ownerFilter,
            'owner_counts' => $ownerCounts,
            'list_filter' => $filter,
            'channel_filter' => $channelFilter->value,
            'channel_options' => array_map(fn (CommunicationsSurfaceChannel $option): array => [
                'value' => $option->value,
                'label' => $option->filterLabel(),
                'noun' => $option === CommunicationsSurfaceChannel::All ? null : $option->label(),
                'icon' => $option->icon(),
                'active' => $option === $channelFilter,
            ], CommunicationsSurfaceChannel::filterTabs()),
            'list_title' => match ($filter) {
                'waiting' => 'Waiting',
                'resolved' => 'Resolved',
                'all' => 'Inbox',
                default => 'Needs attention',
            },
            'list_description' => 'All discoverable conversations. Status and channel filters narrow the view only.',
            'notices' => $this->signals->notices(),
            'live_events' => $this->signals->liveEvents(),
        ];

        $workspace['poll_signature'] = $this->pollSignature($workspace);

        return $workspace;
    }

    /**
     * @param  array<string, mixed>  $selected
     * @param  list<array{id: int, name: string}>  $advisors
     * @return array{thread: array<string, mixed>|null, context: array<string, mixed>|null}
     */
    private function selectedThread(User $viewer, array $selected, array $advisors, string $filter): array
    {
        $publicId = (string) ($selected['platform_conversation_public_id'] ?? '');
        if ($publicId === '') {
            return $this->coreLeadThread($selected, $advisors, $filter);
        }

        $shown = $this->client->showConversation($publicId);
        if (! ($shown['ok'] ?? false)) {
            return ['thread' => null, 'context' => null];
        }

        if ($viewer->id) {
            $this->client->markRead($publicId, (int) $viewer->id);
        }

        $messages = is_array($shown['messages'] ?? null) ? $shown['messages'] : [];
        $contact = (string) (($shown['conversation']['contact_address'] ?? null) ?: ($selected['normalized_phone'] ?? $selected['phone'] ?? ''));
        $displayPhone = PhoneNumber::display($contact) ?? $contact;
        $customerId = isset($selected['customer_id']) ? (int) $selected['customer_id'] : 0;
        $customer = $customerId > 0 ? Customer::query()->find($customerId) : null;
        $events = array_map(fn (array $message): array => $this->messageEvent($message), $messages);
        $core = isset($selected['conversation_id'])
            ? Conversation::query()->with('owner:id,name')->find((int) $selected['conversation_id'])
            : null;
        $events = $this->withCallEvents(
            $this->websiteRequests->merge(
                $events,
                $this->websiteRequests->cardsFor(
                    $core?->id,
                    $contact,
                    (int) ($selected['lead_id'] ?? 0) ?: null,
                ),
            ),
            $contact,
        );
        $known = $customer !== null;
        $title = $customer?->name ?? ($selected['title'] ?? $displayPhone);
        $customerUrl = $customer !== null
            ? route('operations.customers.show', $customer)
            : null;
        $shop = $this->callContext->resolveForAttentionList($contact);
        $openRepairOrders = $this->openRepairOrderCards($shop);
        $openRo = $shop?->openRepairOrders->first();
        $workUrl = route('operations.communications.platform-conversations.work', [
            'platformConversation' => $publicId,
        ]);
        $lane = (string) ($selected['lane'] ?? 'needs');
        $ownerName = (string) ($selected['assigned_label'] ?? 'Unassigned');
        $dueLabel = null;
        if ($core instanceof Conversation && $core->follow_up_due_at !== null) {
            $dueLabel = ShopDisplayTimezone::format(
                $core->follow_up_due_at,
                'D M j · g:i A',
            );
        }

        $visitLabel = $this->visitHint($shop);
        $vehicleLabel = $openRo?->vehicle?->display_name;
        $roLabel = $openRo !== null ? 'RO '.$openRo->repairOrder->repairOrderId() : null;
        $roUrl = $openRo !== null
            ? route('operations.repair-orders.show', $openRo->repairOrder)
            : null;
        $roStatus = $openRo?->workflowPostureLabel;

        $thread = [
            'title' => $title,
            'subtitle' => $displayPhone,
            'platform_conversation_public_id' => $publicId,
            'platform_backed' => true,
            'events' => $events,
            'identity' => [
                'name' => $title,
                'phone' => $displayPhone,
                'email' => $customer?->email,
                'known_customer' => $known,
                'customer_status' => $known ? 'Customer' : 'Unknown Customer',
                'link_status' => $known ? 'Customer' : 'Unknown Customer',
                'turn_label' => (string) ($selected['lane_label'] ?? 'Needs attention'),
                'visit_label' => $visitLabel,
                'vehicle_label' => $vehicleLabel,
                'ro_label' => $roLabel,
                'ro_url' => $roUrl,
                'ro_status' => $roStatus,
                'can_mark_handled' => false,
                'mark_read_url' => route('operations.communications.platform-conversations.read', [
                    'platformConversation' => $publicId,
                ]),
                'actions' => array_values(array_filter([
                    $customerUrl !== null ? [
                        'label' => 'Open Customer',
                        'url' => $customerUrl,
                        'enabled' => true,
                    ] : null,
                    $roUrl !== null ? [
                        'label' => 'Open RO',
                        'url' => $roUrl,
                        'enabled' => true,
                    ] : null,
                ])),
            ],
            'composer' => [
                'kind' => 'platform_conversation',
                'platform_conversation_public_id' => $publicId,
                'display_phone' => $displayPhone,
                'contact_address' => $contact,
                'customer_id' => $customer?->id,
                'customer' => $customer,
                'conversation' => $core,
                'repair_order' => $openRo?->repairOrder,
                'open_repair_orders' => $shop?->openRepairOrders ?? collect(),
                'send_url' => route('operations.communications.platform-conversations.messages', [
                    'platformConversation' => $publicId,
                ]),
                'sms_unavailable' => CoreCommunicationsWorkspaceSignals::messagingReady() ? null : 'Texting is not set up for this shop.',
            ],
        ];

        $context = [
            'headline' => $title,
            'phone' => $displayPhone,
            'customer_id' => $customer?->id,
            'conversation_id' => $core?->id,
            'platform_backed' => true,
            'platform_conversation_public_id' => $publicId,
            'link_status' => $known ? 'Customer' : 'Unknown Customer',
            'work' => [
                'url' => $workUrl,
                'filter' => $filter,
                'lane' => $lane,
                'lane_label' => (string) ($selected['lane_label'] ?? 'Needs attention'),
                'owner_name' => $ownerName,
                'follow_up_due_label' => $dueLabel,
                'posture_changed_at' => $core?->posture_changed_at?->utc()->toIso8601String(),
                'default_due_at' => $this->defaultDueAt(),
                'advisors' => $advisors,
            ],
            'primary_ro' => $openRo !== null ? [
                'repair_order_id' => $openRo->repairOrder->id,
                'number' => 'RO '.$openRo->repairOrder->repairOrderId(),
                'url' => $roUrl,
                'vehicle' => $vehicleLabel,
                'status' => $roStatus,
            ] : null,
            'open_repair_orders' => $openRepairOrders,
            'actions' => array_values(array_filter([
                $customerUrl !== null ? [
                    'type' => 'link',
                    'label' => 'Open Customer',
                    'url' => $customerUrl,
                ] : [
                    'type' => 'link',
                    'label' => 'Find Customer',
                    'url' => route('operations.customers.search', ['q' => $displayPhone]),
                ],
                $roUrl !== null ? [
                    'type' => 'link',
                    'label' => 'Open RO',
                    'url' => $roUrl,
                ] : null,
            ])),
        ];

        return ['thread' => $thread, 'context' => $context];
    }

    /**
     * Platform outage: Core work remains visible. Classification is not rewritten.
     *
     * @return array<string, mixed>
     */
    private function coreFallbackInbox(
        User $viewer,
        string $filter,
        string $error,
        ?int $selectedConversationId = null,
        ?int $selectedLeadId = null,
    ): array {
        $conversations = Conversation::query()
            ->with(['owner:id,name', 'customer:id,first_name,last_name,phone'])
            ->whereIn('contact_surface', [
                ConversationContactSurface::Phone,
                ConversationContactSurface::Customer,
            ])
            ->orderByDesc('posture_changed_at')
            ->orderByDesc('id')
            ->limit(80)
            ->get();

        $allItems = [];
        foreach ($conversations as $conversation) {
            $lane = $this->work->lane($conversation);
            $phone = $conversation->smsPhone()
                ?? ($conversation->contact_surface === ConversationContactSurface::Phone
                    ? (string) $conversation->contact_address
                    : null);
            $displayPhone = $phone !== null && $phone !== ''
                ? (PhoneNumber::display($phone) ?? $phone)
                : '';
            $customerName = trim((string) ($conversation->customer?->name ?? ''));
            $headline = $customerName !== ''
                ? $customerName
                : ($displayPhone !== '' ? $displayPhone : (string) $conversation->contact_address);
            $ownerName = $conversation->owner?->name ?? 'Unassigned';

            $allItems[] = [
                'key' => 'conversation:'.$conversation->id,
                'kind' => 'conversation',
                'conversation_id' => $conversation->id,
                'lane' => $lane,
                'lane_label' => $this->work->laneLabel($conversation),
                'headline' => $headline,
                'title' => $headline,
                'name' => $headline,
                'subtitle' => $displayPhone,
                'phone' => $displayPhone !== '' ? $displayPhone : null,
                'normalized_phone' => $phone,
                'customer_id' => $conversation->customer_id,
                'preview' => '',
                'source_label' => 'SMS',
                'sort_at' => optional($conversation->posture_changed_at)?->toIso8601String(),
                'age_label' => $this->ageLabel($conversation->posture_changed_at),
                'pressure_score' => $lane === 'needs' ? 50 : 0,
                'known_customer' => $conversation->customer_id !== null,
                'link_status' => $ownerName,
                'channel_label' => 'SMS',
                'turn_label' => $ownerName,
                'shop_hint' => 'No current visit',
                'assigned_label' => $ownerName,
                'select_url' => route('operations.communications.inbox', [
                    'filter' => $filter,
                    'conversation' => $conversation->id,
                ]),
            ];
        }

        $this->mergeWebsiteLeads($allItems, $filter);
        $this->applyCallActivity($allItems, $filter);

        usort($allItems, function (array $a, array $b): int {
            return strcmp((string) ($b['sort_at'] ?? ''), (string) ($a['sort_at'] ?? ''));
        });

        $filterCounts = [
            'needs' => 0,
            'waiting' => 0,
            'resolved' => 0,
            'all' => count($allItems),
        ];
        foreach ($allItems as $item) {
            $lane = (string) ($item['lane'] ?? 'needs');
            if (isset($filterCounts[$lane])) {
                $filterCounts[$lane]++;
            }
        }

        $listItems = $filter === 'all'
            ? $allItems
            : array_values(array_filter(
                $allItems,
                fn (array $item): bool => ($item['lane'] ?? 'needs') === $filter,
            ));

        $presentation = app(CommunicationsInboxPresentation::class);
        $listItems = $presentation->decorateList($listItems);
        $selected = $this->selectItem($allItems, $listItems, null, $selectedConversationId, $selectedLeadId);
        $thread = null;
        $context = null;
        if ($selected !== null) {
            $built = $this->selectedThread($viewer, $selected, $this->assignableAdvisors(), $filter);
            $thread = $presentation->decorateThread($built['thread'], $selected);
            $context = $presentation->decorateContext($built['context'], $selected, $filter, 'everyone');
            if (is_array($thread) && is_array($context['work'] ?? null)) {
                $thread['decision']['work'] = $context['work'];
            }
            $thread = $this->applyLeadThreadHints($thread, $selected);
            [$thread, $context] = $this->applyWorkspaceSignals($thread, $context);
        }

        $workspace = [
            'section' => 'inbox',
            'list_items' => $listItems,
            'list_count' => count($listItems),
            'filter_counts' => $filterCounts,
            'selected' => $selected,
            'thread' => $thread,
            'context' => $context,
            'platform_backed' => true,
            'list_filter' => $filter,
            'list_title' => match ($filter) {
                'waiting' => 'Waiting',
                'resolved' => 'Resolved',
                'all' => 'Inbox',
                default => 'Needs attention',
            },
            'list_description' => 'Who needs the shop right now',
            'error' => $error,
            'notices' => $this->signals->notices(),
            'live_events' => $this->signals->liveEvents(),
        ];

        $workspace['poll_signature'] = $this->pollSignature($workspace);

        return $workspace;
    }

    private function defaultDueAt(): string
    {
        return ShopDisplayTimezone::now()
            ->addDay()
            ->setTime(8, 0)
            ->format('Y-m-d\TH:i');
    }

    /**
     * Open website quotes waiting on the shop join the same lane list as SMS.
     * A quote that already has a conversation or phone row is enriched, not duplicated.
     * Popup dismissal is not an input.
     *
     * @param  list<array<string, mixed>>  $allItems
     */
    private function mergeWebsiteLeads(array &$allItems, string $filter): void
    {
        $leads = Lead::query()
            ->with(['conversation.owner'])
            ->where('source', LeadSource::Website)
            ->where('state', LeadState::Received)
            ->whereNull('first_contacted_at')
            ->orderByDesc('id')
            ->limit(80)
            ->get();

        if ($leads->isEmpty()) {
            return;
        }

        $audit = app(LeadConfirmationAuditConversation::class);

        foreach ($leads as $lead) {
            $conversation = $lead->conversation;
            if ($conversation instanceof Conversation && $audit->suppressFromShopTurn($conversation, $lead)) {
                continue;
            }

            $lane = $conversation instanceof Conversation ? $this->work->lane($conversation) : 'needs';
            $phone = PhoneNumber::normalize($lead->contact_phone) ?? '';
            $displayPhone = (string) ($lead->display_phone ?? PhoneNumber::display($phone) ?? '');
            $name = trim((string) $lead->contact_name);
            $headline = $name !== '' ? $name : ($displayPhone !== '' ? $displayPhone : 'Website Lead');
            $concern = trim((string) Str::limit(trim((string) $lead->concern), 160));
            $vehicle = $lead->roughVehicleLabel();
            $ownerName = $conversation?->owner?->name ?? 'Unassigned';
            $sortAt = $conversation?->posture_changed_at?->toIso8601String()
                ?? $lead->created_at?->toIso8601String();

            $matched = false;
            foreach ($allItems as &$item) {
                $itemPhone = PhoneNumber::normalize((string) ($item['normalized_phone'] ?? $item['phone'] ?? '')) ?? '';
                $sameConversation = $conversation instanceof Conversation
                    && (int) ($item['conversation_id'] ?? 0) === (int) $conversation->id;
                $samePhone = $phone !== '' && $itemPhone === $phone;
                if (! $sameConversation && ! $samePhone) {
                    continue;
                }

                $matched = true;
                if ($name !== '' && $this->headlineIsOnlyPhone((string) ($item['headline'] ?? ''), $displayPhone, $phone)) {
                    $item['headline'] = $headline;
                    $item['title'] = $headline;
                    $item['name'] = $headline;
                }
                $item['source_label'] = 'Website Lead';
                $item['lead_id'] = $lead->id;
                $item['check_in_url'] = route('operations.leads.intake', $lead);
                if ($concern !== '') {
                    $item['snippet'] = $concern;
                }
                if ($vehicle !== null && ! filled($item['vehicle_label'] ?? null)) {
                    $item['vehicle_label'] = $vehicle;
                }
                if (! filled($item['assigned_label'] ?? null)) {
                    $item['assigned_label'] = $ownerName;
                }
                $item['unread'] = true;
                break;
            }
            unset($item);

            if ($matched) {
                continue;
            }

            $allItems[] = [
                'key' => $conversation instanceof Conversation
                    ? 'conversation:'.$conversation->id
                    : 'lead:'.$lead->id,
                'kind' => 'conversation',
                'conversation_id' => $conversation?->id,
                'lead_id' => $lead->id,
                'lane' => $lane,
                'lane_label' => $conversation instanceof Conversation
                    ? $this->work->laneLabel($conversation)
                    : 'Needs attention',
                'headline' => $headline,
                'title' => $headline,
                'name' => $headline,
                'subtitle' => $displayPhone,
                'phone' => $displayPhone,
                'normalized_phone' => $phone,
                'email' => $lead->contact_email,
                'preview' => $concern !== '' ? $concern : 'Website Lead',
                'snippet' => $concern,
                'unread' => true,
                'sort_at' => $sortAt,
                'age_label' => $this->ageLabel($lead->created_at),
                'pressure_score' => $lane === 'needs' ? 50 : 0,
                'customer_id' => $lead->customer_id,
                'known_customer' => $lead->customer_id !== null,
                'link_status' => $ownerName,
                'channel_label' => 'Website Lead',
                'source_label' => $lead->contactUnverified() ? 'Website Lead · unverified contact' : 'Website Lead',
                'turn_label' => $ownerName,
                'shop_hint' => $vehicle ?? 'No current visit',
                'assigned_label' => $ownerName,
                'vehicle_label' => $vehicle,
                'check_in_url' => route('operations.leads.intake', $lead),
                'select_url' => $conversation instanceof Conversation
                    ? route('operations.communications.inbox', [
                        'filter' => $filter,
                        'conversation' => $conversation->id,
                    ])
                    : route('operations.communications.inbox', [
                        'filter' => $filter,
                        'lead' => $lead->id,
                    ]),
            ];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $allItems
     * @param  list<array<string, mixed>>  $listItems
     * @return array<string, mixed>|null
     */
    private function selectItem(
        array $allItems,
        array $listItems,
        ?string $selectedPublicId,
        ?int $selectedConversationId,
        ?int $selectedLeadId,
    ): ?array {
        if (filled($selectedPublicId)) {
            foreach ($allItems as $item) {
                if (($item['platform_conversation_public_id'] ?? null) === $selectedPublicId) {
                    return $item;
                }
            }
        }

        if ($selectedConversationId) {
            foreach ($allItems as $item) {
                if ((int) ($item['conversation_id'] ?? 0) === $selectedConversationId) {
                    return $item;
                }
            }
        }

        if ($selectedLeadId) {
            foreach ($allItems as $item) {
                if ((int) ($item['lead_id'] ?? 0) === $selectedLeadId) {
                    return $item;
                }
            }
        }

        return $listItems[0] ?? null;
    }

    /**
     * @param  array<string, mixed>|null  $thread
     * @param  array<string, mixed>  $selected
     * @return array<string, mixed>|null
     */
    private function applyLeadThreadHints(?array $thread, array $selected): ?array
    {
        if ($thread === null || ! filled($selected['check_in_url'] ?? null)) {
            return $thread;
        }

        $thread['decision']['check_in_url'] = $selected['check_in_url'];
        if (filled($selected['lead_id'] ?? null)) {
            $thread['decision']['spam_url'] = route('operations.leads.state', ['lead' => $selected['lead_id']]);
        }
        if (
            filled($selected['vehicle_label'] ?? null)
            && is_array($thread['identity'] ?? null)
            && ! filled($thread['identity']['vehicle_label'] ?? null)
        ) {
            $thread['identity']['vehicle_label'] = $selected['vehicle_label'];
        }

        return $thread;
    }

    /**
     * @param  array<string, mixed>  $selected
     * @param  list<array{id: int, name: string}>  $advisors
     * @return array{thread: array<string, mixed>, context: array<string, mixed>}
     */
    private function coreLeadThread(array $selected, array $advisors, string $filter): array
    {
        $conversation = isset($selected['conversation_id'])
            ? Conversation::query()->with('owner:id,name')->find((int) $selected['conversation_id'])
            : null;
        $lead = isset($selected['lead_id'])
            ? Lead::query()->find((int) $selected['lead_id'])
            : null;
        $displayPhone = (string) ($selected['phone'] ?? '');
        $headline = (string) ($selected['headline'] ?? $displayPhone);
        $vehicle = $lead?->roughVehicleLabel() ?? ($selected['vehicle_label'] ?? null);
        $events = [];
        $requestCards = $this->websiteRequests->cardsFor(
            $conversation?->id,
            (string) ($selected['normalized_phone'] ?? $displayPhone),
            $lead?->id,
        );

        if ($conversation instanceof Conversation) {
            $messages = ConversationMessage::query()
                ->where('conversation_id', $conversation->id)
                ->orderBy('occurred_at')
                ->orderBy('id')
                ->get();

            foreach ($messages as $message) {
                if ($requestCards !== [] && ($message->metadata['website_lead'] ?? false) === true) {
                    continue;
                }

                $direction = $message->direction === OperationalCommunicationDirection::Outbound
                    ? 'outbound'
                    : ($message->direction === OperationalCommunicationDirection::Internal ? 'internal' : 'inbound');
                $events[] = [
                    'kind' => 'sms',
                    'direction' => $direction,
                    'direction_label' => match ($direction) {
                        'outbound' => 'Sent',
                        'internal' => 'Internal',
                        default => 'Received',
                    },
                    'channel_label' => $message->channel === OperationalCommunicationChannel::Website
                        ? 'Website Lead'
                        : $message->channel->label(),
                    'body' => (string) $message->body,
                    'occurred_at' => $message->occurred_at?->toIso8601String(),
                    'occurred_at_label' => $this->occurredLabel($message->occurred_at),
                ];
            }
        }

        $events = $this->websiteRequests->merge($events, $requestCards);

        if ($events === [] && $lead instanceof Lead && filled($lead->concern)) {
            $events[] = [
                'kind' => 'sms',
                'direction' => 'inbound',
                'direction_label' => 'Received',
                'channel_label' => 'Website Lead',
                'body' => (string) $lead->concern,
                'occurred_at' => $lead->created_at?->toIso8601String(),
                'occurred_at_label' => $this->occurredLabel($lead->created_at),
            ];
        }

        $events = $this->withCallEvents(
            $events,
            (string) ($selected['normalized_phone'] ?? $displayPhone),
        );
        $shop = $this->callContext->resolveForAttentionList((string) ($selected['normalized_phone'] ?? $displayPhone));
        $openRepairOrders = $this->openRepairOrderCards($shop);

        $thread = [
            'title' => $headline,
            'subtitle' => $displayPhone,
            'events' => $events,
            'identity' => [
                'name' => $headline,
                'phone' => $displayPhone,
                'email' => $lead?->contact_email ?? ($selected['email'] ?? null),
                'known_customer' => (bool) ($selected['known_customer'] ?? false),
                'customer_status' => ($selected['known_customer'] ?? false) ? 'Customer' : 'Unknown Customer',
                'link_status' => (string) ($selected['assigned_label'] ?? 'Unassigned'),
                'turn_label' => (string) ($selected['lane_label'] ?? 'Needs attention'),
                'vehicle_label' => $vehicle,
                'can_mark_handled' => false,
            ],
            'composer' => $conversation instanceof Conversation ? [
                'kind' => 'conversation',
                'conversation' => $conversation,
                'display_phone' => $displayPhone,
                'customer' => null,
                'repair_order' => null,
                'open_repair_orders' => collect(),
            ] : null,
        ];

        $context = [
            'headline' => $headline,
            'phone' => $displayPhone,
            'customer_id' => $conversation?->customer_id ?? $lead?->customer_id,
            'conversation_id' => $conversation?->id,
            'open_repair_orders' => $openRepairOrders,
            'work' => [
                'advisors' => $advisors,
                'filter' => $filter,
                'lane' => (string) ($selected['lane'] ?? 'needs'),
                'lane_label' => (string) ($selected['lane_label'] ?? 'Needs attention'),
            ],
        ];

        return ['thread' => $thread, 'context' => $context];
    }

    private function headlineIsOnlyPhone(string $headline, string $displayPhone, string $normalized): bool
    {
        $headline = trim($headline);
        if ($headline === '' || $headline === $displayPhone || $headline === $normalized) {
            return true;
        }

        $digits = preg_replace('/\D+/', '', $headline) ?? '';

        return $digits !== '' && ($digits === $normalized || $digits === ltrim($normalized, '1'));
    }

    /**
     * @param  list<string>  $phones
     * @return Collection<string, Conversation>
     */
    private function conversationsByPhone(array $phones): Collection
    {
        $normalized = array_values(array_unique(array_filter($phones)));
        if ($normalized === []) {
            return collect();
        }

        $byPhone = Conversation::query()
            ->with('owner:id,name')
            ->where('contact_surface', ConversationContactSurface::Phone)
            ->whereIn('contact_address', $normalized)
            ->get()
            ->keyBy(fn (Conversation $conversation): string => (string) $conversation->contact_address);

        // Identified customers use customer:{id} hubs; map those hubs by the customer's phone
        // so Platform inbox work/posture/consent still resolve after customer-centric identity.
        $hubs = Conversation::query()
            ->with(['owner:id,name', 'customer:id,phone'])
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->whereHas('customer', fn ($query) => $query->whereIn('phone', $normalized))
            ->orderBy('id')
            ->get();

        foreach ($hubs as $hub) {
            $phone = PhoneNumber::normalize((string) ($hub->customer?->phone ?? ''));
            if ($phone === null || $phone === '') {
                continue;
            }
            $byPhone->put($phone, $hub);
        }

        return $byPhone;
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function assignableAdvisors(): array
    {
        return User::query()
            ->active()
            ->role([ArkRole::Admin->value, ArkRole::Advisor->value])
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => ['id' => $user->id, 'name' => $user->name])
            ->all();
    }

    private function visitHint(?CustomerCallContext $shop): string
    {
        $openRo = $shop?->openRepairOrders->first();
        if ($openRo === null) {
            return 'No current visit';
        }

        $vehicle = trim((string) ($openRo->vehicle->display_name ?? ''));
        $status = trim($openRo->workflowPostureLabel);

        return trim('RO '.$openRo->repairOrder->repairOrderId().($vehicle !== '' ? ' · '.$vehicle : '').($status !== '' ? ' · '.$status : ''));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function smsPreview(array $row): string
    {
        $body = trim((string) ($row['preview'] ?? ''));
        $status = strtolower(trim((string) ($row['delivery_status'] ?? '')));
        if (in_array($status, ['failed', 'undelivered'], true)) {
            return $body !== '' ? 'Not delivered · '.$body : 'Not delivered';
        }

        return $body;
    }

    private function deliverySuffix(string $status): string
    {
        return match (strtolower(trim($status))) {
            '' => '',
            'failed', 'undelivered' => ' · Not delivered',
            default => ' · '.$status,
        };
    }

    /**
     * Latest call on a phone replaces an older text preview. A call with no
     * text thread still appears when Core already has that conversation.
     *
     * @param  list<array<string, mixed>>  $allItems
     */
    private function applyCallActivity(array &$allItems, string $filter): void
    {
        $latest = $this->latestCallsByPhone();
        if ($latest === []) {
            return;
        }

        $present = [];
        foreach ($allItems as &$item) {
            $phone = PhoneNumber::normalize((string) ($item['normalized_phone'] ?? $item['phone'] ?? '')) ?? '';
            if ($phone === '') {
                continue;
            }
            $present[$phone] = true;
            $call = $latest[$phone] ?? null;
            if (! $call instanceof CallSession || ! $this->callIsLatest($call, $item['sort_at'] ?? null)) {
                continue;
            }

            $label = $call->inboxActivityLabel();
            $at = $call->ended_at ?? $call->started_at;
            $item['preview'] = $label;
            $item['snippet'] = $label;
            $item['source_label'] = 'Phone';
            $item['sort_at'] = $at?->toIso8601String();
            $item['age_label'] = $this->ageLabel($at);
        }
        unset($item);

        $missing = array_values(array_diff(array_keys($latest), array_keys($present)));
        if ($missing === []) {
            return;
        }

        $cores = Conversation::query()
            ->with('owner:id,name')
            ->where('contact_surface', ConversationContactSurface::Phone)
            ->whereIn('contact_address', $missing)
            ->get()
            ->keyBy(fn (Conversation $conversation): string => (string) $conversation->contact_address);
        $customers = $this->customers->mapByNormalizedPhone($missing);

        foreach ($missing as $phone) {
            $phone = (string) $phone;
            $call = $latest[$phone] ?? null;
            if (! $call instanceof CallSession) {
                continue;
            }

            $core = $cores->get($phone)
                ?? app(\App\Ark\Operations\Conversations\SyncConversationTurnAction::class)->forCallSession($call);
            if (! $core instanceof Conversation) {
                continue;
            }

            $customer = $customers[$phone] ?? null;
            $displayPhone = PhoneNumber::display($phone) ?? $phone;
            $title = $customer?->name ?? $displayPhone;
            $lane = $this->work->lane($core);
            $ownerName = $core->owner?->name ?? 'Unassigned';
            $label = $call->inboxActivityLabel();
            $at = $call->ended_at ?? $call->started_at;

            $allItems[] = [
                'key' => 'conversation:'.$core->id,
                'kind' => 'conversation',
                'conversation_id' => $core->id,
                'lane' => $lane,
                'lane_label' => $this->work->laneLabel($core),
                'headline' => $title,
                'title' => $title,
                'name' => $title,
                'subtitle' => $displayPhone,
                'phone' => $displayPhone,
                'normalized_phone' => $phone,
                'preview' => $label,
                'snippet' => $label,
                'source_label' => 'Phone',
                'sort_at' => $at?->toIso8601String(),
                'age_label' => $this->ageLabel($at),
                'pressure_score' => $lane === 'needs' ? 50 : 0,
                'customer_id' => $customer?->id,
                'known_customer' => $customer !== null,
                'link_status' => $ownerName,
                'channel_label' => 'Phone',
                'turn_label' => $ownerName,
                'assigned_label' => $ownerName,
                'select_url' => route('operations.communications.inbox', [
                    'filter' => $filter,
                    'conversation' => $core->id,
                ]),
            ];
        }
    }

    /**
     * @return array<string, CallSession>
     */
    private function latestCallsByPhone(): array
    {
        $sessions = CallSession::query()
            ->excludingFeatureCodeDials()
            ->where('started_at', '>=', now()->subDays(14))
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->limit(80)
            ->get();

        $latest = [];
        foreach ($sessions as $session) {
            $phone = $this->customerPhone($session);
            if ($phone === null || isset($latest[$phone])) {
                continue;
            }
            $latest[$phone] = $session;
        }

        return $latest;
    }

    private function customerPhone(CallSession $session): ?string
    {
        $raw = $session->direction === CallSessionDirection::Outbound
            ? $session->normalized_to
            : $session->normalized_from;
        $phone = PhoneNumber::normalize($raw);

        return $phone !== null && strlen($phone) >= 10 ? $phone : null;
    }

    private function callIsLatest(CallSession $call, mixed $sortAt): bool
    {
        $callAt = $call->ended_at ?? $call->started_at;
        if ($callAt === null) {
            return false;
        }

        if (! filled($sortAt)) {
            return true;
        }

        try {
            return $callAt->greaterThan(Carbon::parse((string) $sortAt));
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function messageEvent(array $message): array
    {
        $direction = (string) ($message['direction'] ?? 'inbound');
        $occurredAt = $message['occurred_at'] ?? null;
        $status = (string) ($message['delivery_status'] ?? '');
        $errorCode = trim((string) ($message['delivery_error_code'] ?? $message['error_code'] ?? ''));
        $body = trim((string) ($message['body'] ?? ''));
        if ($body === '(attachment)') {
            $body = '';
        }
        $attachments = PlatformMessageMedia::present($message['attachments'] ?? []);
        $contextLabel = CommunicationMessageContext::label($message['context'] ?? []);

        return [
            'platform_message_public_id' => $message['public_id'] ?? null,
            'kind' => 'sms',
            'direction' => $direction,
            'direction_label' => $direction === 'outbound' ? 'Sent' : 'Received',
            'channel_label' => ($attachments !== [] ? 'MMS' : 'SMS').$this->deliverySuffix($status),
            'body' => $body,
            'occurred_at' => $occurredAt,
            'occurred_at_label' => $this->occurredLabel($occurredAt),
            'delivery_status' => $status,
            'delivery_error_code' => $errorCode !== '' ? $errorCode : null,
            'attachments' => $attachments,
            'context_label' => $contextLabel,
        ];
    }

    /**
     * @param  array<string, mixed>  $workspace
     */
    public function pollSignature(array $workspace): string
    {
        $parts = [
            (string) ($workspace['list_count'] ?? 0),
            (string) ($workspace['list_filter'] ?? ''),
            (string) ($workspace['error'] ?? ''),
        ];

        foreach ($workspace['list_items'] ?? [] as $item) {
            $parts[] = implode(':', [
                (string) ($item['platform_conversation_public_id'] ?? ''),
                (string) ($item['sort_at'] ?? ''),
                (string) ($item['preview'] ?? ''),
                (string) ($item['headline'] ?? ''),
                (string) ($item['lane'] ?? ''),
                (string) ($item['assigned_label'] ?? ''),
                (string) ((int) ($item['unread'] ?? false)),
            ]);
        }

        $thread = is_array($workspace['thread'] ?? null) ? $workspace['thread'] : [];
        $parts[] = (string) count($thread['events'] ?? []);
        foreach ($thread['events'] ?? [] as $event) {
            if (! is_array($event) || ! filled($event['call_session_id'] ?? null)) {
                continue;
            }

            $parts[] = implode(':', [
                (string) $event['call_session_id'],
                (string) ((int) ($event['handled'] ?? false)),
                (string) ($event['recording_state'] ?? ''),
                (string) ($event['voicemail_state'] ?? ''),
                (string) ($event['recording_url'] ?? ''),
                (string) ($event['voicemail_url'] ?? ''),
            ]);
        }
        $lastEvent = is_array($thread['events'] ?? null) ? (end($thread['events']) ?: []) : [];
        $parts[] = (string) ($lastEvent['platform_message_public_id'] ?? '');
        $parts[] = (string) ($lastEvent['body'] ?? '');
        $parts[] = (string) ($lastEvent['delivery_status'] ?? '');
        $parts[] = (string) ($thread['identity']['turn_label'] ?? '');
        $parts[] = (string) ($thread['identity']['permission']['texting'] ?? '');
        $conversationId = isset($workspace['context']['conversation_id'])
            ? (int) $workspace['context']['conversation_id']
            : null;
        $parts[] = $this->signals->signature($conversationId > 0 ? $conversationId : null);
        foreach ($workspace['notices'] ?? [] as $notice) {
            $parts[] = (string) $notice;
        }

        return md5(implode('|', $parts));
    }

    /**
     * Adapt Platform thread events to the canonical WorkspaceSignals contract used by Core inbox.
     *
     * Delivery statuses come from Platform message fields (never inferred from queue acceptance).
     * Consent, notices, and live updates come from the bound CommunicationsWorkspaceSignals
     * (Shop when hosted; Core fallback otherwise).
     *
     * @param  array<string, mixed>|null  $thread
     * @param  array<string, mixed>|null  $context
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private function applyWorkspaceSignals(?array $thread, ?array $context): array
    {
        if ($thread === null) {
            return [$thread, $context];
        }

        $events = is_array($thread['events'] ?? null) ? $thread['events'] : [];
        $eventDeliveries = [];
        $deliveries = [];
        $eventNotes = [];

        foreach ($events as $event) {
            if (! is_array($event) || ($event['direction'] ?? '') !== 'outbound') {
                $eventDeliveries[] = null;
                $eventNotes[] = [];

                continue;
            }

            $status = strtolower(trim((string) ($event['delivery_status'] ?? '')));
            if ($status === '') {
                $eventDeliveries[] = null;
                $eventNotes[] = [];

                continue;
            }

            $presented = CommunicationsWorkspaceSignalPresenter::delivery([
                'status' => $status,
                'error_code' => $event['delivery_error_code'] ?? null,
            ]);
            $eventDeliveries[] = $presented;
            $deliveries[] = $presented;
            $eventNotes[] = [];
        }

        $thread['event_deliveries'] = $eventDeliveries;
        $thread['event_notes'] = $eventNotes;
        $thread['deliveries'] = $deliveries;

        $core = $thread['composer']['conversation'] ?? null;
        $customer = $thread['composer']['customer'] ?? null;
        if ($core instanceof Conversation) {
            $permission = $this->signals->contactPermission(
                $core,
                $customer instanceof Customer ? $customer : null,
            );
            $presentedPermission = $permission === null
                ? null
                : CommunicationsWorkspaceSignalPresenter::permission($permission);
            $thread['identity']['permission'] = $presentedPermission;
            if (is_array($context)) {
                $context['permission'] = $presentedPermission;
            }

            if (is_array($thread['composer'] ?? null)) {
                // Prefer the resolved email endpoint (customer hub or email surface), not the
                // opened phone conversation — otherwise Email stays disabled on SMS threads.
                // When Core requires explicit destination selection, keep the send URL null so
                // Platform cannot restore a premature reply action.
                $emailNeedsSelection = collect($thread['composer']['compose_targets'] ?? [])->contains(
                    fn (mixed $target): bool => is_array($target)
                        && ($target['channel'] ?? null) === 'email'
                        && ! empty($target['requires_selection']),
                );
                $emailEndpoint = $thread['composer']['email_conversation'] ?? null;
                $emailReplyConversation = match (true) {
                    $emailNeedsSelection => null,
                    $emailEndpoint instanceof Conversation => $emailEndpoint,
                    in_array($core->contact_surface, [
                        ConversationContactSurface::Email,
                        ConversationContactSurface::Customer,
                    ], true) => $core,
                    default => null,
                };
                $thread['composer']['email_reply_url'] = $emailReplyConversation instanceof Conversation
                    ? $this->signals->emailReplyUrl($emailReplyConversation)
                    : null;
                if (($thread['composer']['sms_unavailable'] ?? null) === null && ! CoreCommunicationsWorkspaceSignals::messagingReady()) {
                    $thread['composer']['sms_unavailable'] = 'Texting is not set up for this shop.';
                }
            }
        }

        return [$thread, $context];
    }

    /**
     * @param  list<mixed>  $events
     * @return list<mixed>
     */
    private function withCallEvents(array $events, string $phone): array
    {
        return $this->orderEvents(array_merge($events, $this->callEvents($phone)));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function callEvents(string $phone): array
    {
        $normalized = PhoneNumber::normalize($phone);
        if ($normalized === null || strlen($normalized) < 10) {
            return [];
        }

        $sessions = CallSession::query()
            ->excludingFeatureCodeDials()
            ->where('started_at', '>=', now()->subDays(14))
            ->where(function ($query) use ($normalized): void {
                $query->where('normalized_from', $normalized)
                    ->orWhere('normalized_to', $normalized);
            })
            ->orderBy('started_at')
            ->orderBy('id')
            ->get()
            ->unique('id')
            ->values();

        $this->playback->prime($sessions);

        return $sessions
            ->map(fn (CallSession $session): array => $this->callEvent($session))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function callEvent(CallSession $session): array
    {
        $occurred = $session->started_at ?? $session->ended_at ?? $session->created_at;
        $label = $session->inboxActivityLabel();
        $media = $this->playback->projectFor($session);
        $startedLabel = $this->occurredLabel($session->started_at ?? $occurred);
        $endedLabel = $this->occurredLabel($session->ended_at);
        $direction = $session->direction === CallSessionDirection::Outbound ? 'outbound' : 'inbound';

        return [
            'kind' => $this->callEvidenceKind($label),
            'call_session_id' => $session->id,
            'title' => $label,
            'direction' => $direction,
            'direction_label' => $direction === 'outbound' ? 'Outbound' : 'Inbound',
            'status' => $session->status->value,
            'answered_at' => $session->answered_at?->toIso8601String(),
            'body' => $label,
            'occurred_at' => $occurred?->toIso8601String(),
            'occurred_at_label' => $startedLabel,
            'ended_at_label' => $endedLabel !== '' && $endedLabel !== $startedLabel ? $endedLabel : null,
            'duration_label' => $this->authoritativeTalkLabel($session),
            'handled' => $session->worked_at !== null,
            'can_mark_handled' => $session->worked_at === null,
            'mark_handled_url' => route('operations.communications.inbox.calls.mark-handled', $session),
            'voicemail_url' => $media['voicemail_url'] ?? null,
            'recording_url' => $media['recording_url'] ?? null,
            'voicemail_state' => $media['voicemail_state'] ?? 'none',
            'recording_state' => $media['recording_state'] ?? 'none',
            'voicemail_duration' => $session->voicemail_duration_seconds,
            'recording_duration' => $session->recording_duration_seconds,
        ];
    }

    private function callEvidenceKind(string $label): string
    {
        return match ($label) {
            'Voicemail' => 'voicemail',
            'Missed call' => 'missed_call',
            default => 'call',
        };
    }

    private function authoritativeTalkLabel(CallSession $session): ?string
    {
        if ($session->dial_duration_seconds !== null) {
            return $this->formatDurationSeconds((int) $session->dial_duration_seconds);
        }

        return $session->talkDurationLabel();
    }

    private function formatDurationSeconds(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }

        $minutes = intdiv($seconds, 60);
        $remainder = $seconds % 60;

        return $remainder > 0 ? "{$minutes}m {$remainder}s" : "{$minutes}m";
    }

    /**
     * @param  list<mixed>  $events
     * @return list<mixed>
     */
    private function orderEvents(array $events): array
    {
        $indexed = [];
        foreach (array_values($events) as $index => $event) {
            $indexed[] = ['index' => $index, 'event' => $event];
        }

        usort($indexed, function (array $left, array $right): int {
            $compared = $this->eventOccurredAt($left['event']) <=> $this->eventOccurredAt($right['event']);

            return $compared !== 0 ? $compared : $left['index'] <=> $right['index'];
        });

        return array_map(fn (array $row): mixed => $row['event'], $indexed);
    }

    private function eventOccurredAt(mixed $event): int
    {
        if (! is_array($event) || ! filled($event['occurred_at'] ?? null)) {
            return 0;
        }

        try {
            return Carbon::parse((string) $event['occurred_at'])->getTimestamp();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @return list<array{number: string, vehicle: string, status: string, url: string}>
     */
    private function openRepairOrderCards(?CustomerCallContext $shop): array
    {
        if ($shop === null) {
            return [];
        }

        $cards = [];
        foreach ($shop->openRepairOrders as $open) {
            $cards[] = [
                'number' => 'RO '.$open->repairOrder->repairOrderId(),
                'vehicle' => trim((string) ($open->vehicle->display_name ?? '')),
                'status' => $open->workflowPostureLabel,
                'url' => route('operations.repair-orders.show', $open->repairOrder),
            ];
        }

        return $cards;
    }

    private function ageLabel(mixed $timestamp): string
    {
        if (! filled($timestamp)) {
            return '';
        }

        try {
            return Carbon::parse((string) $timestamp)->diffForHumans();
        } catch (\Throwable) {
            return '';
        }
    }

    private function occurredLabel(mixed $timestamp): string
    {
        if (! filled($timestamp)) {
            return '';
        }

        try {
            return Carbon::parse((string) $timestamp)->timezone(config('app.timezone'))->format('M j · g:i A');
        } catch (\Throwable) {
            return (string) $timestamp;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function empty(string $filter = 'needs'): array
    {
        $workspace = [
            'section' => 'inbox',
            'list_items' => [],
            'list_count' => 0,
            'filter_counts' => [
                'needs' => 0,
                'waiting' => 0,
                'resolved' => 0,
                'all' => 0,
            ],
            'selected' => null,
            'thread' => null,
            'context' => null,
            'platform_backed' => true,
            'list_filter' => $filter,
            'list_title' => 'Inbox',
            'list_description' => 'Customer conversations',
            'notices' => $this->signals->notices(),
            'live_events' => $this->signals->liveEvents(),
        ];

        $workspace['poll_signature'] = $this->pollSignature($workspace);

        return $workspace;
    }
}
