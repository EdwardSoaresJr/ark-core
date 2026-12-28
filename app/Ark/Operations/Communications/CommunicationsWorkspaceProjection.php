<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Mobile\MobileStaffAccess;
use App\Ark\Operations\Attention\CommunicationsAttentionNudgeProjection;
use App\Ark\Operations\Attention\ConversationAttentionCandidateBuilder;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationCollaborationPanel;
use App\Ark\Operations\Conversations\ConversationCollaborator;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Operations\Conversations\ConversationWaitingOn;
use App\Ark\Operations\Conversations\ConversationPin;
use App\Ark\Operations\Conversations\ConversationPinning;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Conversations\CustomerCallContext;
use App\Ark\Operations\Conversations\CustomerCallContextResolver;
use App\Ark\Operations\Leads\ConversationLeadResolver;
use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\Leads\LeadConfirmationAuditConversation;
use App\Ark\Operations\Leads\WebsiteLeadRequestPresentation;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Operations\Telephony\InboundCallerDisplayPhone;
use App\Ark\Operations\Telephony\IncomingCallContextPresenter;
use App\Ark\Operations\Telephony\TelephonyExtensionLegDial;
use App\Ark\Operations\Timeline\OperationalEventEntry;
use App\Ark\Operations\Timeline\UnifiedOperationalTimeline;
use App\Ark\Operations\Work\AdvisorFollowUp;
use App\Ark\Runtime\Database\SchemaPresence;
use App\Models\User;
use App\Support\Database\DatabaseDialect;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Read-only Communications workspace shell - lists, thread preview, context panel.
 *
 * Not message authority. Composes Conversation, Lead, CallSession, InternalChannel.
 */
final class CommunicationsWorkspaceProjection
{
    public const LIST_PAGE_SIZE = 50;

    /** Soft page ceiling for incremental "Show more". Not a retention window. */
    public const LIST_MAX = 10000;

    public const THREAD_PAGE = 50;

    public const OLDER_PAGE = 100;

    /** @var array<string, CustomerCallContext|null> */
    private array $callIdentityContexts = [];

    public function __construct(
        private readonly CommunicationsQueueResolver $queueResolver,
        private readonly ConversationWorkboardPresenter $conversationPresenter,
        private readonly CommunicationsWorkspaceContextBuilder $contextBuilder,
        private readonly CommunicationsWorkspaceIdentityProjection $identityProjection,
        private readonly UnifiedOperationalTimeline $timeline,
        private readonly ConversationAttentionCandidateBuilder $attentionCandidateBuilder,
        private readonly CustomerCallContextResolver $callContextResolver,
        private readonly IncomingCallContextPresenter $incomingCallContextPresenter,
        private readonly InboundCallerDisplayPhone $callerDisplayPhone,
        private readonly CommunicationsAttentionNudgeProjection $nudges,
        private readonly CommunicationsAnalysisInsightProjection $analysisInsight,
        private readonly CommunicationsAttentionDedupe $attentionDedupe,
        private readonly CommunicationsWorkspaceListDedupe $listDedupe,
        private readonly CommunicationsHistoryQuery $historyQuery,
        private readonly LeadConfirmationAuditConversation $confirmationAudit,
        private readonly ConversationLeadResolver $conversationLeadResolver,
        private readonly CommunicationsRelationshipContextResolver $relationshipContext,
        private readonly WebsiteLeadRequestPresentation $websiteRequests,
        private readonly CommunicationsWorkspaceSignals $signals,
        private readonly DirectoryConversationNames $directoryNames,
    ) {}

    /**
     * @return array{
     *     section: string,
     *     list_items: list<array<string, mixed>>,
     *     list_count: int,
     *     selected: array<string, mixed>|null,
     *     thread: array<string, mixed>|null,
     *     context: array<string, mixed>|null,
     * }
     */
    public function attention(?User $viewer, ?Carbon $previousLastSeenAt, ?string $selectedKey): array
    {
        if ($viewer === null) {
            return $this->emptySection('attention');
        }

        $queue = $this->queueResolver->resolveAttention($viewer, $previousLastSeenAt);
        $rows = is_array($queue['needs_attention'] ?? null) ? $queue['needs_attention'] : [];
        $rows = $this->attentionDedupe->dedupe($rows);

        $listItems = [];

        foreach (array_values($rows) as $index => $row) {
            // List pressure uses placeholder scores - full AttentionCandidate builds
            // timeline + observations (N+1). Enrich only the selected conversation.
            $listItems[] = $this->attentionListItem($row, $index);
        }

        usort($listItems, fn (array $left, array $right): int => ($right['pressure_score'] ?? 0) <=> ($left['pressure_score'] ?? 0));

        $listItems = $this->withListPreviews($this->withDirectoryNames($listItems));

        [$listItems, $selected] = $this->resolveSelectionWithList($listItems, $selectedKey, 'attention');
        $thread = $this->threadForSelection($selected, 'attention');
        $context = $this->contextForSelection($selected);
        [$context, $thread] = $this->enrichSelectedAttention($selected, $viewer, $context, $thread);

        return [
            'section' => 'attention',
            'list_items' => $listItems,
            'list_count' => count($listItems),
            'selected' => $selected,
            'thread' => $thread,
            'context' => $context,
        ];
    }

    /**
     * @return array{
     *     section: string,
     *     list_items: list<array<string, mixed>>,
     *     list_count: int,
     *     selected: array<string, mixed>|null,
     *     thread: array<string, mixed>|null,
     *     context: array<string, mixed>|null,
     * }
     */
    public function inbox(
        ?User $viewer,
        ?int $conversationId,
        ?int $leadId,
        ?int $callSessionId,
        ?string $turnFilter = null,
        ?Carbon $previousLastSeenAt = null,
        ?string $listFilter = null,
        ?string $ownerFilter = null,
        ?int $listLimit = null,
        ?string $channel = null,
        bool $includeSelectionDetails = true,
    ): array {
        if ($viewer === null || ! SchemaPresence::hasTable('conversations')) {
            return $this->emptySection('inbox');
        }
        $channelFilter = CommunicationsSurfaceChannel::fromQuery($channel);

        $filter = $this->normalizeListFilter($listFilter, $turnFilter);
        // Taken before the list is read: a change landing while the page is built then makes the next poll differ,
        // instead of being reported as already shown.
        $pollSignature = $this->pollSignature($filter, $conversationId, $leadId, $callSessionId);
        $filterCounts = $this->cheapFilterCounts($viewer, $previousLastSeenAt, $filter);
        $ownerFilter = in_array($ownerFilter, ['everyone', 'mine', 'unassigned'], true) ? $ownerFilter : 'everyone';
        $limit = self::listLimit($listLimit);

        $listItems = match ($filter) {
            'waiting' => $this->waitingListItems($viewer, $ownerFilter, $limit),
            'resolved' => $this->resolvedListItems($viewer, $ownerFilter, $limit),
            'needs' => $this->needsAttentionListItems($viewer, $previousLastSeenAt, $ownerFilter, $limit),
            'archived' => $this->inboxConversationItems('archived', $viewer, $ownerFilter, $limit),
            'spam' => $this->inboxConversationItems('spam', $viewer, $ownerFilter, $limit),
            // All Inbox: open, resolved, and archived identities, newest activity first.
            default => $this->allDiscoverableListItems($viewer, $previousLastSeenAt, $ownerFilter, $limit),
        };

        $listItems = $this->dedupeByListKey($listItems);
        // Identity enrichment must precede customer-discussion grouping so sibling SMS/email
        // rows share customer:{id} before CommunicationsWorkspaceListDedupe runs.
        $listItems = $this->enrichListIdentities($listItems);
        // Stage 2: under canonical authority, list rows are unique by construction (authorities()).
        if (! $this->usesCanonicalAuthorityList()) {
            $listItems = $this->listDedupe->dedupe($listItems);
        } else {
            // Channel presence lives on the authority row (not presentation dedupe).
            $listItems = $this->attachCanonicalChannelBadges($listItems);
        }
        // Call sessions are communication events. Apply them before channel filtering so
        // Calls & VM can see phone-latest rows even when no SMS/email message exists.
        $listItems = $this->applyLatestCallCommunicationActivity($listItems);
        $listItems = $this->applyCanonicalConversationSortAt($listItems);
        usort($listItems, $this->listItemSortDescending(...));
        $presentation = app(CommunicationsInboxPresentation::class);
        $listItems = $presentation->decorateList($listItems, $viewer);
        $ownerCounts = $this->ownerCounts($filter, $filterCounts, $viewer, $listItems);
        $listItems = $presentation->applyOwnerFilter($listItems, $ownerFilter, $viewer);
        $loadedCount = count($listItems);
        $listTruncatedBeforeChannel = (int) $ownerCounts[$ownerFilter] > $loadedCount;
        if ($channelFilter !== CommunicationsSurfaceChannel::All) {
            $listItems = array_values(array_filter(
                $listItems,
                fn (array $item): bool => $this->itemMatchesChannelFilter($item, $channelFilter),
            ));
        }
        // Matched rows after lane/owner/channel filters on the loaded page — never the unfiltered total.
        $listMatched = count($listItems);
        $listMatchedIncomplete = $channelFilter !== CommunicationsSurfaceChannel::All && $listTruncatedBeforeChannel;
        $listItems = array_map(fn (array $item): array => $this->withChannelPresentation($item), $listItems);
        $listItems = $this->withPinnedSection($listItems, $viewer, $filter, $ownerFilter, $limit);

        $selectedKey = match (true) {
            $conversationId !== null => 'conversation:'.$conversationId,
            $leadId !== null => 'lead:'.$leadId,
            $callSessionId !== null => $this->conversationKeyForCallSession($callSessionId) ?? 'call:'.$callSessionId,
            default => null,
        };

        $matchedKeys = array_flip(array_map(
            static fn (array $item): string => (string) ($item['key'] ?? ''),
            $listItems,
        ));
        [$listItems, $selected] = $this->resolveSelectionWithList($listItems, $selectedKey, 'inbox', autoSelect: false);
        if (is_array($selected) && $selectedKey !== null && ! isset($matchedKeys[$selectedKey])) {
            $selected['out_of_filter'] = true;
        }

        $thread = null;
        $context = null;
        // Background list sync can skip the selected thread/context when that
        // conversation's stamp is unchanged — rebuilds only the left rail.
        if ($selected !== null && $includeSelectionDetails) {
            $thread = $this->threadForSelection($selected, 'inbox');
            // Reuse the conversation already loaded for the thread when present —
            // avoids a second Conversation::findOrFail for the same selection.
            $selectedConversation = is_array($thread)
                && ($thread['composer']['conversation'] ?? null) instanceof Conversation
                ? $thread['composer']['conversation']
                : null;
            $context = $selectedConversation !== null
                ? $this->contextBuilder->forConversation($selectedConversation)
                : $this->contextForSelection($selected);
            [$context, $thread] = $this->enrichSelectedAttention($selected, $viewer, $context, $thread);
            $thread = $presentation->decorateThread($thread, $selected);
            if (is_array($thread) && is_array($context)) {
                foreach (['last_handled_by', 'last_replied_by', 'last_noted_by'] as $attributionKey) {
                    if (filled($thread[$attributionKey] ?? null)) {
                        $context[$attributionKey] = $thread[$attributionKey];
                    }
                }
            }
            $context = $presentation->decorateContext($context, $selected, $filter, $ownerFilter);
            if (is_array($thread) && is_array($context['work'] ?? null)) {
                $thread['decision']['work'] = $context['work'];
            }
            if (is_array($context) && is_array($thread['identity']['permission'] ?? null)) {
                $context['permission'] = $thread['identity']['permission'];
            }
            if (is_array($thread) && is_array($context['work'] ?? null)) {
                foreach (['last_handled_by', 'last_replied_by', 'last_noted_by'] as $attributionKey) {
                    if (filled($thread[$attributionKey] ?? null)) {
                        $context['work'][$attributionKey] = $thread[$attributionKey];
                    }
                }
            }
            if (! empty($selected['out_of_filter']) && is_array($thread)) {
                $thread['out_of_filter'] = true;
                $thread['show_in_all_url'] = CommunicationsInbox::url(array_filter([
                    'conversation' => $conversationId,
                    'lead' => $leadId,
                    'call' => $callSessionId,
                    'platform_conversation' => request()->string('platform_conversation')->toString() ?: null,
                ]));
            }
        }

        return [
            'section' => 'inbox',
            'list_items' => $listItems,
            'list_count' => count($listItems),
            'selected' => $selected,
            'thread' => $thread,
            'context' => $context,
            'poll_signature' => $pollSignature,
            'live_events' => $this->liveEvents(),
            'notices' => $this->signals->notices(),
            'list_filter' => $filter,
            'filter_counts' => $filterCounts,
            'list_shown' => count($listItems),
            'list_matched' => $listMatched,
            'list_matched_incomplete' => $listMatchedIncomplete,
            // Lane/owner totals when channel is All. Channel filters report matched loaded rows instead.
            'list_total' => $channelFilter === CommunicationsSurfaceChannel::All
                ? max(count($listItems), (int) $ownerCounts[$ownerFilter])
                : ($listMatchedIncomplete ? null : $listMatched),
            'list_truncated' => $listTruncatedBeforeChannel
                || ($channelFilter !== CommunicationsSurfaceChannel::All && $listMatchedIncomplete),
            'list_next' => min(self::LIST_MAX, $limit + self::LIST_PAGE_SIZE),
            'owner_filter' => $ownerFilter,
            'owner_counts' => $ownerCounts,
            'channel_filter' => $channelFilter->value,
            'channel_options' => array_map(fn (CommunicationsSurfaceChannel $option): array => [
                'value' => $option->value,
                'label' => $option->filterLabel(),
                'noun' => $option === CommunicationsSurfaceChannel::All ? null : $option->label(),
                'icon' => $option->icon(),
                'active' => $option === $channelFilter,
            ], app(CommunicationChannelRegistry::class)->inboxFilterTabs()),
            // Compatibility aliases for older nav / deep links.
            'turn_filter' => match ($filter) {
                'waiting' => 'customer',
                'needs' => 'shop',
                default => null,
            },
            'turn_counts' => [
                'shop' => $filterCounts['needs'],
                'customer' => $filterCounts['waiting'],
                'all' => $filterCounts['all'],
            ],
        ];
    }

    /**
     * Selected conversation / lead / call panels only — no Inbox list materialization.
     * Used when the advisor clicks a row so switching does not rebuild the left rail.
     *
     * @return array{
     *     section: string,
     *     list_items: list<array<string, mixed>>,
     *     list_count: int,
     *     selected: array<string, mixed>|null,
     *     thread: array<string, mixed>|null,
     *     context: array<string, mixed>|null,
     *     list_filter: string,
     *     owner_filter: string,
     *     poll_signature: string,
     * }
     */
    public function selectionPanels(
        ?User $viewer,
        ?int $conversationId,
        ?int $leadId,
        ?int $callSessionId,
        ?string $listFilter = null,
        ?string $ownerFilter = null,
        bool $includeThread = true,
        bool $includeContext = true,
    ): array {
        if ($viewer === null || ! SchemaPresence::hasTable('conversations')) {
            return $this->emptySection('inbox');
        }

        $filter = $this->normalizeListFilter($listFilter, null);
        $ownerFilter = in_array($ownerFilter, ['everyone', 'mine', 'unassigned'], true) ? $ownerFilter : 'everyone';
        $presentation = app(CommunicationsInboxPresentation::class);

        $selectedKey = match (true) {
            $conversationId !== null => 'conversation:'.$conversationId,
            $leadId !== null => 'lead:'.$leadId,
            $callSessionId !== null => $this->conversationKeyForCallSession($callSessionId) ?? 'call:'.$callSessionId,
            default => null,
        };

        $selected = $selectedKey !== null
            ? $this->synthesizeListItem($selectedKey, 'inbox')
            : null;

        $thread = null;
        $context = null;
        if ($selected !== null && ($includeThread || $includeContext)) {
            if ($includeThread) {
                $thread = $this->threadForSelection($selected, 'inbox');
                $thread = $presentation->decorateThread($thread, $selected);
            }

            if ($includeContext) {
                $selectedConversation = is_array($thread)
                    && ($thread['composer']['conversation'] ?? null) instanceof Conversation
                    ? $thread['composer']['conversation']
                    : null;
                if ($selectedConversation === null && ($selected['kind'] ?? '') === 'conversation') {
                    $selectedConversation = Conversation::query()
                        ->find((int) Str::after((string) ($selected['key'] ?? ''), 'conversation:'));
                }
                $context = $selectedConversation !== null
                    ? $this->contextBuilder->forConversation($selectedConversation)
                    : $this->contextForSelection($selected);
                [$context, $thread] = $this->enrichSelectedAttention($selected, $viewer, $context, $thread);
                if (is_array($thread) && is_array($context)) {
                    foreach (['last_handled_by', 'last_replied_by', 'last_noted_by'] as $attributionKey) {
                        if (filled($thread[$attributionKey] ?? null)) {
                            $context[$attributionKey] = $thread[$attributionKey];
                        }
                    }
                }
                $context = $presentation->decorateContext($context, $selected, $filter, $ownerFilter);
                if (is_array($thread) && is_array($context['work'] ?? null)) {
                    $thread['decision']['work'] = $context['work'];
                }
                // Context-only requests never build the thread panel; still surface texting
                // permission on the sidebar so consent badges match a full selection load.
                if (is_array($context) && empty($context['permission']) && $selectedConversation !== null) {
                    $composerContext = $this->contextBuilder->conversationComposerContext($selectedConversation);
                    $permission = $this->signals->contactPermission(
                        $selectedConversation,
                        $composerContext['customer'] ?? null,
                    );
                    $context['permission'] = $permission === null
                        ? null
                        : CommunicationsWorkspaceSignalPresenter::permission($permission);
                }
                if (is_array($context) && is_array($thread['identity']['permission'] ?? null)) {
                    $context['permission'] = $thread['identity']['permission'];
                }
                if (is_array($thread) && is_array($context['work'] ?? null)) {
                    foreach (['last_handled_by', 'last_replied_by', 'last_noted_by'] as $attributionKey) {
                        if (filled($thread[$attributionKey] ?? null)) {
                            $context['work'][$attributionKey] = $thread[$attributionKey];
                        }
                    }
                }
            }
        }

        return [
            'section' => 'inbox',
            'list_items' => [],
            'list_count' => 0,
            'selected' => $selected,
            'thread' => $thread,
            'context' => $context,
            'poll_signature' => $this->pollSignature($filter, $conversationId, $leadId, $callSessionId),
            'list_filter' => $filter,
            'owner_filter' => $ownerFilter,
        ];
    }

    /**
     * Involved Inbox: the same list, thread, and composer components as the Inbox, filtered to conversations
     * the viewer is involved in. Selecting a conversation never bypasses ConversationCollaborationAccess.
     *
     * @return array<string, mixed>
     */
    public function involved(?User $viewer, ?int $conversationId, ?int $listLimit = null): array
    {
        if ($viewer === null || ! SchemaPresence::hasTable('conversations')) {
            return $this->emptySection('involved');
        }

        $access = app(ConversationCollaborationAccess::class);
        $involvedIds = $access->involvedConversationIds($viewer);
        $limit = self::listLimit($listLimit);

        if ($conversationId !== null) {
            $conversation = Conversation::query()->find($conversationId);
            abort_if($conversation === null, 404);
            abort_unless($access->canViewConversation($viewer, $conversation), 403);
        }

        if ($involvedIds->isEmpty()) {
            $conversations = collect();
        } else {
            $conversationsQuery = Conversation::query()
                ->whereIn('id', $involvedIds)
                ->with([
                    'owner:id,name',
                    // Nest attachments inside the constrained messages load. A sibling
                    // messages.attachments key re-queries once per latest message.
                    'messages' => fn ($query) => $query
                        ->orderByDesc('occurred_at')
                        ->orderByDesc('id')
                        ->limit(1)
                        ->with('attachments'),
                ]);
            $this->orderByLatestCommunicationActivity($conversationsQuery);
            $conversations = $conversationsQuery->limit($limit)->get();
        }

        $leadsByConversationId = $this->conversationLeadResolver->mapForConversations($conversations);
        $listItems = $conversations->map(function (Conversation $conversation) use ($leadsByConversationId): array {
            $item = $this->cheapConversationQueueItem(
                $conversation,
                $leadsByConversationId[$conversation->id] ?? null,
                filter: 'all',
                resolved: $conversation->status === ConversationStatus::Resolved,
            );
            $item['select_url'] = route('operations.communications.involved', ['conversation' => $conversation->id]);

            return $item;
        })->all();

        $presentation = app(CommunicationsInboxPresentation::class);
        $listItems = $this->applyLatestCallCommunicationActivity($this->enrichListIdentities($listItems));
        usort($listItems, fn (array $left, array $right): int => strcmp(
            (string) ($right['sort_at'] ?? ''),
            (string) ($left['sort_at'] ?? ''),
        ));
        $listItems = $presentation->decorateList($listItems, $viewer);
        $listItems = array_map(fn (array $item): array => $this->withChannelPresentation($item), $listItems);

        $selectedKey = $conversationId !== null ? 'conversation:'.$conversationId : null;
        $selected = null;
        foreach ($listItems as $item) {
            if (($item['key'] ?? '') === $selectedKey) {
                $selected = $item;
            }
        }
        if ($selected === null && $selectedKey !== null) {
            $selected = $this->synthesizeConversationListItem((int) $conversationId, 'involved');
            if ($selected !== null) {
                $selected['select_url'] = route('operations.communications.involved', ['conversation' => $conversationId]);
                array_unshift($listItems, $selected);
            }
        }

        $thread = null;
        $context = null;
        if ($selected !== null) {
            $thread = $this->conversationThread((int) $conversationId, 'involved');
            $thread = $presentation->decorateThread($thread, $selected);
            if (is_array($thread)) {
                // No shop-turn decision or work controls here: those routes need Operations access.
                $thread['decision'] = null;
                unset($thread['identity']['actions'], $thread['identity']['mark_handled_url']);
            }
            $context = $this->involvedContext(Conversation::query()->findOrFail((int) $conversationId));
        }

        return [
            'section' => 'involved',
            'list_items' => $listItems,
            'list_count' => count($listItems),
            'selected' => $selected,
            'thread' => $thread,
            'context' => $context,
            'poll_signature' => $this->involvedPollSignature($involvedIds, $conversationId),
            'live_events' => [],
            'notices' => [],
            'list_filter' => 'all',
            'filter_counts' => null,
            'list_shown' => count($listItems),
            'list_matched' => count($listItems),
            'list_matched_incomplete' => false,
            'list_total' => $involvedIds->count(),
            'list_truncated' => false,
            'list_next' => null,
            'owner_filter' => 'everyone',
            'owner_counts' => null,
            'channel_filter' => CommunicationsSurfaceChannel::All->value,
            'channel_options' => null,
            'turn_filter' => null,
            'turn_counts' => null,
        ];
    }

    /**
     * @param  Collection<int, int>  $involvedIds
     */
    public function involvedPollSignature($involvedIds, ?int $conversationId = null): string
    {
        $messageMax = $involvedIds->isEmpty()
            ? 0
            : (ConversationMessage::query()->whereIn('conversation_id', $involvedIds)->max('id') ?? 0);
        $parts = [
            'involved',
            (string) $involvedIds->count(),
            (string) $involvedIds->sum(),
            (string) $messageMax,
            (string) ($conversationId ?? 0),
        ];

        if ($conversationId !== null) {
            $parts[] = (string) (Conversation::query()->whereKey($conversationId)->value('updated_at') ?? '');
            $parts[] = $this->collaborationSignature($conversationId);
        }

        return md5(implode('|', $parts));
    }

    /**
     * Changes when a follow-up or an included-staff row on the conversation changes, so the context rail refreshes.
     */
    private function collaborationSignature(int $conversationId): string
    {
        $followUps = AdvisorFollowUp::query()
            ->where('conversation_id', $conversationId)
            ->get(['id', 'status', 'assigned_to_user_id', 'updated_at'])
            ->map(fn ($row): string => $row->id.'/'.$row->status.'/'.$row->assigned_to_user_id.'/'.$row->updated_at)
            ->implode(',');
        $collaborators = ConversationCollaborator::query()
            ->where('conversation_id', $conversationId)
            ->get(['id', 'user_id', 'revoked_at', 'updated_at'])
            ->map(fn ($row): string => $row->id.'/'.$row->user_id.'/'.$row->revoked_at.'/'.$row->updated_at)
            ->implode(',');

        return md5($followUps.'|'.$collaborators);
    }

    /**
     * Collaboration-only context: ownership, the viewer-relevant repair orders, follow-ups, and who is involved.
     * Customer contact records, balances, and financial controls are not part of it.
     *
     * @return array<string, mixed>
     */
    private function involvedContext(Conversation $conversation): array
    {
        $roMorph = (new RepairOrder)->getMorphClass();
        $repairOrders = RepairOrder::query()
            ->whereIn('id', ConversationLink::query()
                ->where('conversation_id', $conversation->id)
                ->where('linkable_type', $roMorph)
                ->select('linkable_id'))
            ->get();
        $viewer = request()->user();

        return [
            'status_label' => $conversation->status->label(),
            'owner_name' => $conversation->owner?->name,
            'repair_orders' => $repairOrders
                ->filter(fn ($repairOrder): bool => $viewer !== null
                    && app(MobileStaffAccess::class)->canViewRepairOrder($viewer, $repairOrder))
                ->map(fn ($repairOrder): array => [
                    'label' => 'RO #'.$repairOrder->repair_order_id,
                    'url' => route('operations.repair-orders.show', $repairOrder),
                ])->values()->all(),
            'collaboration' => $viewer !== null
                ? app(ConversationCollaborationPanel::class)->forViewer(
                    $viewer,
                    $conversation,
                    route('operations.communications.involved', ['conversation' => $conversation->id]),
                )
                : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function needsAttentionListItems(User $viewer, ?Carbon $previousLastSeenAt, string $ownerFilter, int $limit): array
    {
        $items = $this->inboxConversationItems('needs', $viewer, $ownerFilter, $limit);
        // Stage 2 canonical: calls are timeline events, not Inbox list kinds.
        $listItems = $this->usesCanonicalAuthorityList()
            ? $items
            : $this->threadCallRowsIntoConversations(array_merge($this->inboxCallItems(), $items));

        usort($listItems, fn (array $left, array $right): int => strcmp(
            (string) ($right['sort_at'] ?? ''),
            (string) ($left['sort_at'] ?? ''),
        ));

        return $listItems;
    }

    /**
     * The left list holds relationships, not per-event rows. A call from a
     * phone with an open conversation is that conversation's pressure - the
     * row keeps the call's reason but selects the conversation.
     *
     * @param  list<array<string, mixed>>  $listItems
     * @return list<array<string, mixed>>
     */
    private function threadCallRowsIntoConversations(array $listItems): array
    {
        $phones = [];

        foreach ($listItems as $item) {
            if (($item['kind'] ?? '') === 'call' && filled($item['normalized_phone'] ?? null)) {
                $phones[] = (string) $item['normalized_phone'];
            }
        }

        if ($phones === []) {
            return $listItems;
        }

        $conversationByPhone = Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Phone)
            ->where('status', ConversationStatus::Open->value)
            ->whereIn('contact_address', array_values(array_unique($phones)))
            ->pluck('id', 'contact_address');

        return array_map(function (array $item) use ($conversationByPhone): array {
            if (($item['kind'] ?? '') !== 'call') {
                return $item;
            }

            // Live calls stay call rows - the interrupt state is the point.
            if (in_array($item['call_status'] ?? '', [CallSessionStatus::Ringing->value, CallSessionStatus::Answered->value], true)) {
                return $item;
            }

            $conversationId = $conversationByPhone->get((string) ($item['normalized_phone'] ?? ''));

            if ($conversationId === null) {
                return $item;
            }

            $key = 'conversation:'.$conversationId;
            $item['kind'] = 'conversation';
            $item['key'] = $key;
            $item['channel'] = CommunicationsSurfaceChannel::Phone->value;
            $item['channel_label'] = 'Phone';
            if (trim((string) ($item['snippet'] ?? '')) === '' && filled($item['reason'] ?? null)) {
                $item['snippet'] = (string) $item['reason'];
            }
            $item['select_url'] = route('operations.communications.inbox', $this->selectionQuery(
                $key,
                filter: $this->currentInboxFilter(),
            ));

            return $item;
        }, $listItems);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function waitingListItems(User $viewer, string $ownerFilter, int $limit): array
    {
        $items = $this->inboxConversationItems('waiting', $viewer, $ownerFilter, $limit);

        usort($items, fn (array $left, array $right): int => strcmp(
            (string) ($right['sort_at'] ?? ''),
            (string) ($left['sort_at'] ?? ''),
        ));

        return $items;
    }

    /**
     * Authoritative All Inbox list: every discoverable conversation (open or resolved)
     * plus live call interrupts. Status/assignment/channel filters narrow presentation only.
     *
     * @return list<array<string, mixed>>
     */
    private function allDiscoverableListItems(User $viewer, ?Carbon $previousLastSeenAt, string $ownerFilter, int $limit): array
    {
        $items = $this->inboxConversationItems('all', $viewer, $ownerFilter, $limit);
        // Stage 2 canonical: authorities() + last_communication_at page identities before PHP.
        $listItems = $this->usesCanonicalAuthorityList()
            ? $items
            : $this->threadCallRowsIntoConversations(array_merge($this->inboxCallItems(), $items));

        usort($listItems, $this->listItemSortDescending(...));

        return array_slice($listItems, 0, $limit);
    }

    /**
     * @deprecated Use allDiscoverableListItems. Kept for call sites that expected needs+waiting only.
     *
     * @return list<array<string, mixed>>
     */
    private function allActiveListItems(User $viewer, ?Carbon $previousLastSeenAt, string $ownerFilter, int $limit): array
    {
        return $this->allDiscoverableListItems($viewer, $previousLastSeenAt, $ownerFilter, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function resolvedListItems(User $viewer, string $ownerFilter, int $limit): array
    {
        $query = $this->scopeToOwner(Conversation::query(), $ownerFilter, $viewer)
            ->where('status', ConversationStatus::Resolved->value)
            ->with([
                'owner:id,name',
                'customer:id,first_name,last_name,phone,email',
                'messages' => fn ($query) => $query
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->limit(1)
                    ->with('attachments'),
            ]);
        $this->orderByLatestCommunicationActivity($query);

        return $query
            ->limit($limit)
            ->get()
            ->map(fn (Conversation $conversation): array => $this->cheapConversationQueueItem(
                $conversation,
                lead: null,
                filter: 'resolved',
                resolved: true,
            ))
            ->all();
    }

    /**
     * @return array{
     *     section: string,
     *     list_items: list<array<string, mixed>>,
     *     list_count: int,
     *     selected: array<string, mixed>|null,
     *     thread: array<string, mixed>|null,
     *     context: array<string, mixed>|null,
     *     filters: array<string, string>,
     *     paginator: LengthAwarePaginator<int, CallSession>,
     * }
     */
    public function history(
        Request $request,
        ?int $conversationId,
        ?int $callSessionId,
    ): array {
        $filters = $this->historyQuery->filters($request);
        $paginator = $this->historyQuery->paginateCalls($request);
        $conversationMatches = ($filters['media'] ?? '') === 'recorded'
            ? []
            : $this->historyQuery->conversationMatches($request, 40);

        $listItems = array_merge(
            $conversationMatches,
            $this->historyQuery->presentCallListItems($paginator->items()),
        );

        $listItems = $this->withListPreviews($listItems);

        $selectedKey = match (true) {
            $conversationId !== null => 'conversation:'.$conversationId,
            $callSessionId !== null => 'call:'.$callSessionId,
            default => null,
        };

        [$listItems, $selected] = $this->resolveSelectionWithList($listItems, $selectedKey, 'history');
        $thread = $this->threadForSelection($selected, 'history');
        $context = $this->contextForSelection($selected);

        return [
            'section' => 'history',
            'list_items' => $listItems,
            'list_count' => $paginator->total() + count($conversationMatches),
            'selected' => $selected,
            'thread' => $thread,
            'context' => $context,
            'filters' => $filters,
            'paginator' => $paginator,
        ];
    }

    /**
     * @return array{
     *     section: string,
     *     list_items: list<array<string, mixed>>,
     *     list_count: int,
     *     channels: list<array<string, mixed>>,
     *     selected: array<string, mixed>|null,
     *     thread: array<string, mixed>|null,
     *     context: array<string, mixed>|null,
     * }
     */
    public function internal(?InternalChannel $channel = null): array
    {
        $channels = InternalChannel::query()
            ->orderBy('name')
            ->get()
            ->map(fn (InternalChannel $row): array => [
                'id' => $row->id,
                'name' => $row->name,
                'slug' => $row->slug,
                'description' => $row->description,
                'url' => route('operations.communications.internal.channel', $row),
                'channel_label' => 'Internal',
                'subtitle' => $row->description ?? '',
            ])
            ->all();

        $listItems = $this->withListPreviews($channels);

        $selected = $channel !== null
            ? [
                'key' => 'internal:'.$channel->slug,
                'kind' => 'internal',
                'headline' => $channel->name,
                'subtitle' => $channel->description ?? 'Internal channel',
                'channel_label' => 'Internal',
                'reason' => 'Shop coordination',
                'age_label' => '',
                'pressure_score' => null,
                'assigned_label' => null,
                'select_url' => route('operations.communications.internal.channel', $channel),
            ]
            : null;

        $thread = $channel !== null ? $this->internalThread($channel) : null;
        $context = $channel !== null ? $this->internalContext($channel) : null;

        return [
            'section' => 'internal',
            'list_items' => $listItems,
            'list_count' => count($listItems),
            'channels' => $channels,
            'selected' => $selected,
            'thread' => $thread,
            'context' => $context,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function attentionListItem(array $row, int $index, string $turn = 'shop'): array
    {
        $kind = (string) ($row['kind'] ?? 'message');
        $key = match ($kind) {
            'call' => 'call:'.($row['call_session_id'] ?? 0),
            default => 'conversation:'.($row['conversation_id'] ?? 0),
        };

        $reason = match ($kind) {
            'call' => ($row['status_label'] ?? 'Call').' · '.($row['state_label'] ?? 'Needs action'),
            default => (string) ($row['turn_label'] ?? $row['state_label'] ?? 'Needs response'),
        };

        $phone = (string) ($row['display_phone'] ?? '');
        $headline = (string) ($row['headline'] ?? '');
        if ($headline === '' || in_array(strtolower($headline), ['unknown', 'unknown caller', 'unknown contact'], true)) {
            $headline = $phone !== '' ? $phone : 'Unknown contact';
        }

        return [
            'key' => $key,
            'kind' => $kind === 'call' ? 'call' : 'conversation',
            'call_status' => $kind === 'call' ? (string) ($row['status'] ?? '') : null,
            'headline' => $headline,
            'subtitle' => $phone,
            'phone' => $phone !== '' ? $phone : null,
            'snippet' => (string) ($row['snippet'] ?? ''),
            'channel_label' => (string) ($row['channel_label'] ?? ($kind === 'call' ? 'Call' : 'Message')),
            'origin_label' => ! empty($row['website_lead'])
                || str_contains(strtolower((string) ($row['channel_label'] ?? '')), 'lead')
                ? (string) ($row['channel_label'] ?? '')
                : null,
            'reason' => $reason,
            'turn' => $turn,
            'needs_attention' => true,
            'age_label' => (string) ($row['age_label'] ?? $row['posture_age_label'] ?? ''),
            'pressure_score' => $this->placeholderPressureScore($row, $index),
            'assigned_label' => filled($row['owned_by_name'] ?? null)
                ? (string) $row['owned_by_name']
                : null,
            'customer_id' => $row['customer_id'] ?? null,
            'normalized_phone' => $row['normalized_phone'] ?? PhoneNumber::normalize($phone),
            'select_url' => route('operations.communications.inbox', $this->selectionQuery(
                $key,
                filter: $this->currentInboxFilter('needs'),
            )),
            'sort_at' => (string) ($row['occurred_at'] ?? now()->toIso8601String()),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function inboxConversationItems(string $lane, User $viewer, string $ownerFilter, int $limit): array
    {
        $query = $this->scopeToOwner(Conversation::query(), $ownerFilter, $viewer)
            ->with([
                'owner:id,name',
                'customer:id,first_name,last_name,phone,email',
                'messages' => fn ($query) => $query
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->limit(1)
                    ->with('attachments'),
            ]);
        // Newest genuine communication first — one aggregate join for messages and calls
        // (not a correlated per-row ORDER BY; that cost ~2s on ~800-row shops).
        $this->orderByLatestCommunicationActivity($query);
        $query->limit($limit);

        app(ConversationWork::class)->applyLane($query, $lane);
        $this->excludePinnedFromActiveLane($query, $lane, $viewer);

        return $query
            ->get()
            ->reject(fn (Conversation $conversation): bool => $this->hidesAutomatedConfirmation($lane, $conversation)
                || $this->hidesHandledWebsiteLead($lane, $conversation))
            ->pipe(function ($conversations) use ($lane) {
                $leadsByConversationId = $this->conversationLeadResolver->mapForConversations($conversations);

                return $conversations->map(function (Conversation $conversation) use ($leadsByConversationId, $lane): array {
                    $resolved = $conversation->status === ConversationStatus::Resolved;
                    // All Inbox rows must keep filter=all in select_url. Workflow status is metadata
                    // on the row — selecting a Waiting/Resolved conversation must not invent Needs.
                    $itemFilter = $lane === 'all'
                        ? 'all'
                        : ($lane ?? 'all');

                    return $this->cheapConversationQueueItem(
                        $conversation,
                        $leadsByConversationId[$conversation->id] ?? null,
                        filter: $itemFilter,
                        resolved: $resolved,
                    );
                });
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function inboxCallItems(): array
    {
        // Alternative A Stage 2: calls are timeline events on canonical Conversations.
        // Live ringing/answered pressure stays on the interrupt panel — not Inbox list kinds.
        if (app(ConversationCanonical::class)->writesEnabled()) {
            return [];
        }

        if (! SchemaPresence::hasTable('call_sessions')) {
            return [];
        }

        return CallSession::query()
            ->with(['customer', 'owner:id,name'])
            ->excludingFeatureCodeDials()
            // Legacy path only when canonical authority is disabled.
            ->whereIn('status', [
                CallSessionStatus::Ringing,
                CallSessionStatus::Missed,
                CallSessionStatus::Answered,
                CallSessionStatus::Completed,
                CallSessionStatus::Unknown,
            ])
            ->orderByDesc('started_at')
            ->limit(self::LIST_PAGE_SIZE)
            ->get()
            ->reject(fn (CallSession $session): bool => TelephonyExtensionLegDial::isInboxGhostSession($session))
            ->map(function (CallSession $session): array {
                $key = 'call:'.$session->id;
                $presented = $this->presentCallSession($session);
                $handled = $session->worked_at !== null;
                $identity = $this->callListIdentity($session);

                $missed = ! $handled && $presented['status_label'] === 'Missed';

                return [
                    'key' => $key,
                    'kind' => 'call',
                    'headline' => $presented['headline'],
                    'subtitle' => $presented['display_phone'],
                    'channel_label' => 'Phone',
                    'channel' => CommunicationsSurfaceChannel::Phone->value,
                    'reason' => match (true) {
                        $handled => 'Handled · '.$presented['status_label'],
                        $missed => 'Missed inbound call',
                        default => $presented['status_label'],
                    },
                    'turn' => $handled ? 'customer' : 'shop',
                    'age_label' => $session->started_at?->diffForHumans(short: true) ?? '',
                    'pressure_score' => null,
                    'assigned_label' => filled($session->owned_by_user_id)
                        ? ($session->owner?->name ?? null)
                        : null,
                    'customer_id' => $identity['customer_id'],
                    'normalized_phone' => $identity['normalized_phone'],
                    'select_url' => route(
                        'operations.communications.inbox',
                        $this->selectionQuery($key, $handled ? 'customer' : 'shop'),
                    ),
                    'call_status' => $session->status->value,
                    'sort_at' => $session->started_at?->toIso8601String() ?? '',
                ];
            })
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $listItems
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>|null}
     */
    /**
     * @param  list<array<string, mixed>>  $listItems
     * @return array{0: list<array<string, mixed>>, 1: array<string, mixed>|null}
     */
    private function resolveSelectionWithList(array $listItems, ?string $selectedKey, string $section, bool $autoSelect = true): array
    {
        if ($selectedKey === null) {
            return [$listItems, $autoSelect ? ($listItems[0] ?? null) : null];
        }

        foreach ($listItems as $item) {
            if (($item['key'] ?? '') === $selectedKey) {
                return [$listItems, $item];
            }
        }

        $synthesized = $this->synthesizeListItem($selectedKey, $section);

        if ($synthesized !== null) {
            if ($section === 'inbox' && ($synthesized['kind'] ?? '') === 'call') {
                $conversationItem = $this->matchingConversationListItem($listItems, $synthesized);

                if ($conversationItem !== null) {
                    return [$listItems, $conversationItem];
                }
            }

            $synthesized = $this->withDirectoryNames([$synthesized])[0];
            array_unshift($listItems, $synthesized);

            return [$listItems, $synthesized];
        }

        return [$listItems, $autoSelect ? ($listItems[0] ?? null) : null];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function synthesizeListItem(string $selectedKey, string $section): ?array
    {
        if (! str_contains($selectedKey, ':')) {
            return null;
        }

        [$kind, $id] = explode(':', $selectedKey, 2);
        $entityId = (int) $id;

        if ($entityId <= 0) {
            return null;
        }

        return match ($kind) {
            'call' => $this->synthesizeCallListItem($entityId, $section),
            'conversation' => $this->synthesizeConversationListItem($entityId, $section),
            'lead' => $this->synthesizeLeadListItem($entityId, $section),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function synthesizeCallListItem(int $callSessionId, string $section): ?array
    {
        $session = CallSession::query()
            ->with(['customer', 'owner:id,name'])
            ->find($callSessionId);

        if ($session === null) {
            return null;
        }

        $key = 'call:'.$session->id;
        $presented = $this->presentCallSession($session);
        $handled = $session->worked_at !== null;
        $identity = $this->callListIdentity($session);

        return [
            'key' => $key,
            'kind' => 'call',
            'headline' => $presented['headline'],
            'subtitle' => $presented['display_phone'],
            'channel_label' => 'Phone',
            'reason' => $handled
                ? 'Handled · '.$presented['status_label']
                : $presented['status_label'],
            'age_label' => $session->started_at?->diffForHumans(short: true) ?? '',
            'pressure_score' => null,
            'assigned_label' => filled($session->owned_by_user_id)
                ? ($session->owner?->name ?? null)
                : null,
            'customer_id' => $identity['customer_id'],
            'normalized_phone' => $identity['normalized_phone'],
            'select_url' => $this->selectionUrl($section, $key),
            'sort_at' => $session->started_at?->toIso8601String() ?? '',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function synthesizeConversationListItem(int $conversationId, string $section): ?array
    {
        $conversation = Conversation::query()
            ->with(['owner:id,name'])
            ->find($conversationId);

        if ($conversation === null) {
            return null;
        }

        $presented = $this->conversationPresenter->present(
            $conversation,
            $conversation->waiting_on === ConversationWaitingOn::Shop ? 'needs_shop' : 'waiting_customer',
        );
        $key = 'conversation:'.$conversation->id;

        return [
            'key' => $key,
            'kind' => 'conversation',
            'headline' => (string) ($presented['headline'] ?? 'Unknown'),
            'subtitle' => (string) ($presented['display_phone'] ?? ''),
            'snippet' => (string) ($presented['snippet'] ?? ''),
            'channel_label' => (string) ($presented['channel_label'] ?? 'Message'),
            'reason' => (string) ($presented['waiting_on_label'] ?? $conversation->status->label()),
            'age_label' => (string) ($presented['posture_age_label'] ?? ''),
            'pressure_score' => null,
            'assigned_label' => filled($conversation->owner?->name) ? (string) $conversation->owner->name : null,
            'select_url' => $this->selectionUrl($section, $key),
            'sort_at' => (($lastAt = $conversation->messages()->max('occurred_at')) !== null
                ? Carbon::parse((string) $lastAt)
                : $conversation->created_at)?->toIso8601String() ?? '',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function synthesizeLeadListItem(int $leadId, string $section): ?array
    {
        if (! SchemaPresence::hasTable('leads')) {
            return null;
        }

        $lead = Lead::query()->find($leadId);

        if ($lead === null) {
            return null;
        }

        $key = 'lead:'.$lead->id;

        return [
            'key' => $key,
            'kind' => 'lead',
            'headline' => filled($lead->contact_name) ? (string) $lead->contact_name : 'Unknown lead',
            'subtitle' => PhoneNumber::display((string) $lead->contact_phone) ?? (string) $lead->contact_phone,
            'channel_label' => $lead->source->label(),
            'reason' => $lead->state->label(),
            'age_label' => $lead->created_at?->diffForHumans(short: true) ?? '',
            'pressure_score' => null,
            'assigned_label' => filled($lead->assigned_user_id) ? 'Assigned' : null,
            'select_url' => $this->selectionUrl($section, $key),
            'sort_at' => $lead->created_at?->toIso8601String() ?? '',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $selected
     * @return array<string, mixed>|null
     */
    private function threadForSelection(?array $selected, string $section): ?array
    {
        if ($selected === null) {
            return null;
        }

        return match ($selected['kind'] ?? '') {
            'conversation' => $this->conversationThread((int) Str::after($selected['key'], 'conversation:'), $section),
            'lead' => $this->leadThread((int) Str::after($selected['key'], 'lead:')),
            'call' => $this->callThread((int) Str::after($selected['key'], 'call:'), $section),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>|null  $selected
     * @return array<string, mixed>|null
     */
    private function contextForSelection(?array $selected): ?array
    {
        if ($selected === null) {
            return null;
        }

        return match ($selected['kind'] ?? '') {
            'conversation' => $this->contextBuilder->forConversation(
                Conversation::query()->findOrFail((int) Str::after($selected['key'], 'conversation:')),
            ),
            'lead' => $this->contextBuilder->forLead(
                Lead::query()->findOrFail((int) Str::after($selected['key'], 'lead:')),
            ),
            'call' => $this->contextBuilder->forCallSession(
                CallSession::query()->with(['customer', 'repairOrder.vehicle', 'owner:id,name'])->findOrFail((int) Str::after($selected['key'], 'call:')),
            ),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>|null
     */
    private function conversationThread(int $conversationId, string $section): ?array
    {
        $conversation = Conversation::query()->with(['owner:id,name'])->find($conversationId);

        if ($conversation === null) {
            return null;
        }

        $phone = $conversation->smsPhone();
        $displayPhone = $phone !== null && $phone !== ''
            ? (PhoneNumber::display($phone) ?? $phone)
            : (string) $conversation->contact_address;
        $events = $this->conversationEvents($conversation, self::THREAD_PAGE + 1);
        $older = null;
        if (count($events) > self::THREAD_PAGE) {
            $events = array_slice($events, -self::THREAD_PAGE);
            $older = $this->eventCursor($events[0]);
        }

        $composerContext = $this->contextBuilder->conversationComposerContext($conversation);
        $identity = $this->identityProjection->forConversation(
            $conversation,
            callContext: null,
            lead: $composerContext['lead'] ?? null,
            customer: $composerContext['customer'] ?? null,
        );
        ['deliveries' => $deliveries, 'event_deliveries' => $eventDeliveries, 'event_notes' => $eventNotes] = $this->eventSignals($events);
        $permission = $this->signals->contactPermission($conversation, $composerContext['customer'] ?? null);
        $identity['permission'] = $permission === null ? null : CommunicationsWorkspaceSignalPresenter::permission($permission);
        $directoryName = $this->directoryNames->forConversations([$conversation->id])[$conversation->id] ?? null;
        if ($directoryName !== null) {
            $identity['name'] = $directoryName;
            $identity['directory_name'] = $directoryName;
        }

        $customer = $composerContext['customer'] ?? null;
        $customerIsThreadOwner = $customer instanceof \App\Ark\Operations\Customers\Customer
            && $conversation->isWithCustomer($customer);
        $unified = app(UnifiedCustomerConversationProjection::class);
        // Customer-owned threads need the full endpoint set so Email/SMS composers resolve from
        // authoritative customer contact data even when the other channel has no messages in the
        // loaded timeline page. Warranty/vendor email stays single-endpoint.
        // Read-only: never create hubs or claim endpoints here — ConversationResolver::forCustomer
        // remains a lifecycle write. Existing hubs/email endpoints are discovered via the query.
        $knownEndpoints = match (true) {
            $customerIsThreadOwner => $unified
                ->endpointsForCustomer($customer)
                ->whenEmpty(fn () => $unified->endpointsFromEvents($conversation, $events)),
            default => collect([$conversation]),
        };
        $composeTargets = $customerIsThreadOwner
            ? $unified->composeTargets($customer, $conversation, $knownEndpoints)
            : $unified->composeTargets(null, $conversation, $knownEndpoints);
        $smsNeedsSelection = collect($composeTargets)->contains(
            fn (array $target): bool => $target['channel'] === 'sms' && ! empty($target['requires_selection']),
        );
        $emailNeedsSelection = collect($composeTargets)->contains(
            fn (array $target): bool => $target['channel'] === 'email' && ! empty($target['requires_selection']),
        );
        $smsTarget = collect($composeTargets)->first(
            fn (array $target): bool => $target['channel'] === 'sms' && ! empty($target['selected']),
        );
        $emailTarget = collect($composeTargets)->first(
            fn (array $target): bool => $target['channel'] === 'email' && ! empty($target['selected']),
        );
        $endpointsById = $knownEndpoints->keyBy(fn (Conversation $endpoint): int => (int) $endpoint->id);
        $smsConversation = (! $smsNeedsSelection && $smsTarget !== null)
            ? ($endpointsById->get((int) $smsTarget['conversation_id'])
                ?? Conversation::query()->find((int) $smsTarget['conversation_id']))
            : ((! $smsNeedsSelection && $conversation->acceptsSmsComposer())
                ? $conversation
                : null);
        $emailConversation = (! $emailNeedsSelection && $emailTarget !== null)
            ? ($endpointsById->get((int) $emailTarget['conversation_id'])
                ?? Conversation::query()->find((int) $emailTarget['conversation_id']))
            : ((! $emailNeedsSelection && in_array($conversation->contact_surface, [
                ConversationContactSurface::Email,
                ConversationContactSurface::Customer,
            ], true))
                ? $conversation
                : null);
        // Prefer the selected email endpoint (hub or email surface). Never fall back to a phone
        // endpoint — Shop email replies reject phone-surface conversations.
        $emailReplyConversation = $emailConversation;
        $channelBadges = $customerIsThreadOwner
            ? array_values(array_unique(array_map(
                function (array $target): string {
                    $channelId = (string) ($target['channel'] ?? '');

                    return app(CommunicationChannelRegistry::class)->adapter($channelId)?->label()
                        ?? $channelId;
                },
                $composeTargets,
            )))
            : [];

        return [
            'title' => $identity['name'] ?? $displayPhone,
            'subtitle' => $identity['turn_label'] ?? null,
            'status_label' => $conversation->status->label(),
            'assignment_label' => $conversation->owner?->name ?? 'Unassigned',
            'identity' => $identity,
            'events' => $events,
            'deliveries' => $deliveries,
            'event_deliveries' => $eventDeliveries,
            'event_notes' => $eventNotes,
            'event_keys' => array_map(fn (mixed $event): string => $this->eventCursor($event)['key'], $events),
            'older' => $older,
            'empty_label' => 'No messages in this thread yet.',
            'channel_badges' => $channelBadges,
            'endpoint_keys' => array_map(
                fn (array $target): string => 'conversation:'.$target['conversation_id'],
                $composeTargets,
            ),
            'composer' => $section === 'history' ? null : [
                'kind' => 'conversation',
                'section' => $section,
                'conversation' => $conversation,
                'sms_conversation' => $smsConversation,
                'email_conversation' => $emailConversation,
                'compose_targets' => $composeTargets,
                'display_phone' => $smsTarget['destination']
                    ?? $displayPhone,
                'display_name' => $composerContext['display_name'] ?? $identity['name'] ?? null,
                'lead' => $composerContext['lead'],
                'customer' => $composerContext['customer'],
                'repair_order' => $composerContext['repair_order'],
                'open_repair_orders' => $composerContext['open_repair_orders'],
                'email_reply_url' => ($emailNeedsSelection || ! $emailReplyConversation instanceof Conversation)
                    ? null
                    : $this->signals->emailReplyUrl($emailReplyConversation),
                'sms_unavailable' => match (true) {
                    $smsNeedsSelection => 'Choose which phone number to text.',
                    $smsConversation instanceof Conversation
                        && $smsConversation->acceptsSmsComposer()
                        && CoreCommunicationsWorkspaceSignals::messagingReady() => null,
                    $smsConversation instanceof Conversation
                        && $smsConversation->acceptsSmsComposer()
                        && ! CoreCommunicationsWorkspaceSignals::messagingReady() => 'Texting is not set up for this shop.',
                    $conversation->contact_surface === ConversationContactSurface::Email => 'This conversation is by email. Text the customer from the Customer panel.',
                    ! $conversation->acceptsSmsComposer() => 'This conversation is not by phone.',
                    ! CoreCommunicationsWorkspaceSignals::messagingReady() => 'Texting is not set up for this shop.',
                    default => null,
                },
                // Email destination is the customer's email endpoint when present, not an arbitrary timeline row.
                'email_address' => $emailTarget['destination']
                    ?? ($conversation->contact_surface === ConversationContactSurface::Email
                        ? (string) $conversation->contact_address
                        : ($identity['email'] ?? null)),
                'email_subject' => $this->emailComposerSubject($emailReplyConversation),
                'email_cc' => $this->emailComposerCc($emailReplyConversation),
            ],
        ];
    }

    /**
     * The page of a conversation's timeline just older than the entry the reader has reached (the cursor), with the
     * same signals as the thread, and where the next older page starts, if there is one.
     *
     * @param  array{before: string, key: string}  $cursor
     * @return array{events: list<mixed>, event_deliveries: list<?array<string, mixed>>, event_notes: list<list<array<string, mixed>>>, event_keys: list<string>, older: ?array{before: string, key: string}}|null
     */
    public function olderConversationEvents(int $conversationId, array $cursor, int $loaded): ?array
    {
        $conversation = Conversation::query()->find($conversationId);

        if ($conversation === null) {
            return null;
        }

        try {
            $beforeAt = Carbon::parse($cursor['before']);
        } catch (\Throwable) {
            return null;
        }

        // SQL-bounded page: each source is filtered before $beforeAt. Fixed size — does not
        // grow with $loaded (previous growing-window rebuild).
        $fetch = self::OLDER_PAGE + 1;
        $events = $this->conversationEventsBefore($conversation, $beforeAt, $fetch);
        $before = array_values(array_filter(
            $events,
            function (mixed $event) use ($cursor): bool {
                $mark = $this->eventCursor($event);
                if ($mark['before'] < $cursor['before']) {
                    return true;
                }
                if ($mark['before'] > $cursor['before']) {
                    return false;
                }

                // Same timestamp: keep events that sort before the cursor key.
                return strcmp($mark['key'], $cursor['key']) < 0;
            },
        ));
        $page = array_slice($before, -self::OLDER_PAGE);
        $more = count($before) > self::OLDER_PAGE;
        ['event_deliveries' => $eventDeliveries, 'event_notes' => $eventNotes] = $this->eventSignals($page);

        return [
            'events' => $page,
            'event_deliveries' => $eventDeliveries,
            'event_notes' => $eventNotes,
            'event_keys' => array_map(fn (mixed $event): string => $this->eventCursor($event)['key'], $page),
            'older' => $more && $page !== [] ? $this->eventCursor($page[0]) : null,
        ];
    }

    /**
     * A conversation's timeline, oldest first: the newest $limit entries of the customer's whole relationship, with
     * website requests as cards.
     *
     * @return list<mixed>
     */
    private function conversationEvents(Conversation $conversation, int $limit): array
    {
        $events = array_reverse($this->timeline->forConversationRelationship($conversation, $limit)->all());
        $phone = $conversation->contact_surface === ConversationContactSurface::Phone
            ? trim((string) $conversation->contact_address)
            : null;
        $requestCards = $this->websiteRequests->cardsFor($conversation->id, $phone);

        if ($requestCards === []) {
            return $events;
        }

        $events = array_values(array_filter(
            $events,
            fn (mixed $event): bool => ! ($event instanceof OperationalEventEntry
                && $event->subject instanceof ConversationMessage
                && ($event->subject->metadata['website_lead'] ?? false) === true),
        ));

        return $this->websiteRequests->merge($events, $requestCards);
    }

    /**
     * Older timeline page, oldest first: SQL-bounded to events before $before.
     *
     * @return list<mixed>
     */
    private function conversationEventsBefore(Conversation $conversation, Carbon $before, int $limit): array
    {
        $events = array_reverse(
            $this->timeline->forConversationRelationshipBefore($conversation, $before, $limit)->all()
        );
        $phone = $conversation->contact_surface === ConversationContactSurface::Phone
            ? trim((string) $conversation->contact_address)
            : null;
        $requestCards = array_values(array_filter(
            $this->websiteRequests->cardsFor($conversation->id, $phone),
            function (mixed $card) use ($before): bool {
                $at = is_array($card) && filled($card['occurred_at'] ?? null)
                    ? Carbon::parse($card['occurred_at'])
                    : null;

                return $at !== null && $at->lt($before);
            },
        ));

        if ($requestCards === []) {
            return $events;
        }

        $events = array_values(array_filter(
            $events,
            fn (mixed $event): bool => ! ($event instanceof OperationalEventEntry
                && $event->subject instanceof ConversationMessage
                && ($event->subject->metadata['website_lead'] ?? false) === true),
        ));

        return $this->websiteRequests->merge($events, $requestCards);
    }

    /**
     * @return array{before: string, key: string}
     */
    private function eventCursor(mixed $event): array
    {
        if ($event instanceof OperationalEventEntry) {
            $subject = $event->subject;

            return [
                'before' => $event->occurredAt->copy()->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'key' => $event->source->value.':'.($subject instanceof Model ? $subject->getKey() : md5($event->headline.$event->occurredAt->toIso8601String())),
            ];
        }

        $occurredAt = is_array($event) && filled($event['occurred_at'] ?? null) ? Carbon::parse($event['occurred_at']) : now();

        return [
            'before' => $occurredAt->copy()->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'key' => 'card:'.(is_array($event) ? (string) ($event['id'] ?? $event['key'] ?? md5(json_encode($event) ?: '')) : ''),
        ];
    }

    /**
     * Each timeline entry's delivery and notes, by its place in the timeline (the thread view finds them that way).
     *
     * @param  list<mixed>  $events
     * @return array{deliveries: array<int, array<string, mixed>>, event_deliveries: list<?array<string, mixed>>, event_notes: list<list<array<string, mixed>>>}
     */
    private function eventSignals(array $events): array
    {
        $messages = array_values(array_filter(array_map(
            fn (mixed $event): ?ConversationMessage => $event instanceof OperationalEventEntry && $event->subject instanceof ConversationMessage ? $event->subject : null,
            $events,
        )));
        $deliveries = array_map(
            fn (array $delivery): array => CommunicationsWorkspaceSignalPresenter::delivery($delivery),
            $this->signals->deliveries($messages),
        );
        $notes = $this->signals->messageNotes($messages);
        $messageOf = fn (mixed $event): ?ConversationMessage => $event instanceof OperationalEventEntry && $event->subject instanceof ConversationMessage ? $event->subject : null;

        return [
            'deliveries' => $deliveries,
            'event_deliveries' => array_map(fn (mixed $event): ?array => ($message = $messageOf($event)) !== null ? ($deliveries[(int) $message->getKey()] ?? null) : null, $events),
            'event_notes' => array_map(fn (mixed $event): array => ($message = $messageOf($event)) !== null
                ? CommunicationsWorkspaceSignalPresenter::messageNotes($notes[(int) $message->getKey()] ?? [])
                : [], $events),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function leadThread(int $leadId): ?array
    {
        $lead = Lead::query()->find($leadId);

        if ($lead === null) {
            return null;
        }

        return [
            'title' => filled($lead->contact_name) ? (string) $lead->contact_name : 'Lead',
            'subtitle' => $lead->source->label(),
            'status_label' => $lead->state->label(),
            'assignment_label' => filled($lead->assigned_user_id) ? 'Assigned' : 'Unassigned',
            'events' => filled($lead->concern) ? [[
                'direction' => 'inbound',
                'direction_label' => 'Inbound',
                'body' => (string) $lead->concern,
                'channel_label' => $lead->source->label(),
                'occurred_at_label' => $lead->created_at
                    ?->timezone(config('app.display_timezone'))
                    ->format('M j, g:i A') ?? '',
            ]] : [],
            'empty_label' => 'No concern recorded on this lead.',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function callThread(int $callSessionId, string $section): ?array
    {
        $session = CallSession::query()->with(['customer', 'owner:id,name'])->find($callSessionId);

        if ($session === null) {
            return null;
        }

        // Stage 2: completed/historical calls open the universal conversation composer.
        $conversationKey = $this->conversationKeyForCallSession($callSessionId);
        if ($conversationKey !== null && str_starts_with($conversationKey, 'conversation:')) {
            return $this->conversationThread((int) Str::after($conversationKey, 'conversation:'), $section);
        }

        $presented = $this->presentCallSession($session);
        $events = array_reverse($this->timeline->forCallSession($session, 50)->all());
        $identity = $this->identityProjection->forCallSession($session);
        $directoryName = $this->directoryNames->forPhones([$identity['normalized_phone'] ?? null])[(string) ($identity['normalized_phone'] ?? '')] ?? null;
        if ($directoryName !== null) {
            $identity['name'] = $directoryName;
            $identity['directory_name'] = $directoryName;
        }

        return [
            'title' => $identity['name'] ?? $presented['display_phone'],
            'subtitle' => $presented['direction_label'],
            'status_label' => $presented['status_label'],
            'assignment_label' => filled($session->owned_by_user_id)
                ? ($session->owner?->name ?? 'Owned')
                : 'Unassigned',
            'identity' => $identity,
            'events' => $events,
            'empty_label' => 'No call detail recorded.',
            'composer' => $section === 'history' ? null : [
                'kind' => 'call',
                'section' => $section,
                'call_session_id' => $session->id,
            ],
        ];
    }

    /**
     * @return array{
     *     display_phone: string,
     *     headline: string,
     *     status_label: string,
     *     direction_label: string,
     * }
     */
    private function presentCallSession(CallSession $session): array
    {
        $session->loadMissing(['customer', 'owner:id,name']);

        $normalizedPhone = $this->callerDisplayPhone->normalizedForSession($session);
        $context = $this->callContextForSession($session, $normalizedPhone);
        $base = $this->incomingCallContextPresenter->present($session, $context);

        return [
            'display_phone' => (string) ($base['display_phone'] ?? 'Unknown caller'),
            'headline' => ($base['matched'] ?? false)
                ? (string) ($base['customer_name'] ?? 'Unknown')
                : (string) ($base['display_phone'] ?? 'Unknown caller'),
            'status_label' => (string) ($base['status_label'] ?? $session->status->operationalLabel()),
            'direction_label' => $session->direction->queueLabel(),
        ];
    }

    /**
     * Call rows only show the caller's name and phone, so they use the identity context,
     * once per customer or phone for the request.
     */
    private function callContextForSession(CallSession $session, ?string $normalizedPhone): ?CustomerCallContext
    {
        if ($session->customer_id !== null) {
            return $this->callIdentityContexts['customer:'.$session->customer_id]
                ??= $this->callContextResolver->resolveIdentityForCustomer($session->customer);
        }

        if ($normalizedPhone === null || $normalizedPhone === '') {
            return null;
        }

        $key = 'phone:'.$normalizedPhone;
        if (! array_key_exists($key, $this->callIdentityContexts)) {
            $this->callIdentityContexts[$key] = $this->callContextResolver->resolveIdentity($normalizedPhone);
        }

        return $this->callIdentityContexts[$key];
    }

    /**
     * @return array{customer_id: int|null, normalized_phone: string|null}
     */
    private function callListIdentity(CallSession $session): array
    {
        $normalizedPhone = $this->callerDisplayPhone->normalizedForSession($session);
        $context = $this->callContextForSession($session, $normalizedPhone);

        return [
            'customer_id' => $session->customer_id ?? $context?->customer?->id,
            'normalized_phone' => $normalizedPhone,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function internalThread(InternalChannel $channel): array
    {
        $events = InternalMessage::query()
            ->where('internal_channel_id', $channel->id)
            ->with('user:id,name')
            ->orderBy('created_at')
            ->limit(50)
            ->get()
            ->map(fn (InternalMessage $message): array => [
                'direction' => 'internal',
                'direction_label' => $message->user?->name ?? 'Staff',
                'body' => (string) $message->body,
                'channel_label' => 'Internal',
                'occurred_at_label' => $message->created_at
                    ?->timezone(config('app.display_timezone'))
                    ->format('M j, g:i A') ?? '',
            ])
            ->all();

        return [
            'title' => $channel->name,
            'subtitle' => $channel->description ?? 'Internal coordination',
            'status_label' => 'Internal',
            'assignment_label' => count($events).' messages',
            'events' => $events,
            'empty_label' => 'No internal messages yet - messaging arrives in a later phase.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function internalContext(InternalChannel $channel): array
    {
        $memberCount = $channel->members()->count();

        return [
            'link_status' => 'Internal only',
            'fields' => array_filter([
                'Channel' => $channel->name,
                'Purpose' => $channel->description,
                'Members' => $memberCount > 0 ? (string) $memberCount : 'Default shop access',
                'Visibility' => $channel->is_private ? 'Private' : 'Shop',
            ]),
            'quick_actions' => [
                'View members',
                'Pinned notes',
                'Linked RO references',
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $listItems
     * @return list<array<string, mixed>>
     */
    private function withListPreviews(array $listItems): array
    {
        return array_map(function (array $item): array {
            $item['preview'] = $this->listPreviewLine($item);

            return $item;
        }, $listItems);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function listPreviewLine(array $item): string
    {
        $segments = [];

        $snippet = trim((string) ($item['snippet'] ?? ''));

        if ($snippet !== '') {
            $segments[] = $snippet;
        } elseif (filled($item['subtitle'] ?? null)) {
            $subtitle = trim((string) $item['subtitle']);
            $headline = trim((string) ($item['headline'] ?? $item['name'] ?? ''));

            if ($subtitle !== '' && $subtitle !== $headline) {
                $segments[] = $subtitle;
            }
        }

        if (filled($item['attention_reasons'] ?? null)) {
            $attentionReason = trim((string) ($item['attention_reasons'][0] ?? ''));

            if ($attentionReason !== '') {
                $segments[] = $attentionReason;
            }
        } elseif (filled($item['reason'] ?? null)) {
            $reason = trim((string) $item['reason']);

            if ($reason !== '' && ! in_array($reason, $segments, true)) {
                $segments[] = $reason;
            }
        }

        $assigned = trim((string) ($item['assigned_label'] ?? ''));

        if ($assigned !== '' && ! in_array(strtolower($assigned), ['unassigned', 'unowned', 'assigned'], true)) {
            $segments[] = $assigned;
        }

        return implode(' · ', array_values(array_unique(array_filter($segments))));
    }

    /**
     * @param  array<string, mixed>|null  $selected
     * @param  array<string, mixed>|null  $context
     * @param  array<string, mixed>|null  $thread
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    private function enrichSelectedAttention(
        ?array $selected,
        ?User $viewer,
        ?array $context,
        ?array $thread,
    ): array {
        if ($selected === null) {
            return [$context, $thread];
        }

        $context = is_array($context) ? $context : [];
        $kind = (string) ($selected['kind'] ?? '');
        $isShopTurn = (bool) ($context['turn']['is_shop_turn'] ?? false);
        $isCall = $kind === 'call';

        if ($kind === 'conversation' && $isShopTurn) {
            $conversationId = (int) Str::after((string) ($selected['key'] ?? ''), 'conversation:');
            $candidate = $this->attentionCandidateBuilder->forConversationId($conversationId);

            if ($candidate !== null) {
                $reasons = array_values(array_filter(
                    $candidate->reasons,
                    fn (string $reason): bool => ! str_starts_with($reason, 'Customer waiting'),
                ));

                if ($reasons !== []) {
                    $context['attention'] = [
                        'pressure_score' => $candidate->pressureScore,
                        'reasons' => $reasons,
                    ];
                }
            }
        }

        $nudge = $this->nudges->forSelection($selected, $viewer);

        if (is_array($nudge) && ($nudge['key'] ?? '') === 'conversation.waiting_response') {
            $nudge = null;
        }

        if (is_array($nudge) && ! $isShopTurn && ! $isCall && ! str_starts_with((string) ($nudge['key'] ?? ''), 'call.')) {
            $nudge = null;
        }

        if ($nudge !== null) {
            $context['nudge'] = $nudge;

            if (is_array($thread)) {
                $composer = $thread['composer'] ?? null;

                if (is_array($composer) && in_array($composer['kind'] ?? '', ['conversation', 'call'], true)) {
                    $thread['composer']['nudge_key'] = $nudge['key'] ?? null;
                    $thread['composer']['entity_key'] = $nudge['entity_key'] ?? null;
                }
            }
        }

        $insight = $this->analysisInsight->forSelection($selected);

        if (($isShopTurn || $isCall) && $this->analysisInsight->shouldShowAlongsideNudge($nudge ?? null, $insight)) {
            $insight['entity_key'] = (string) ($selected['key'] ?? '');
            $context['analysis_insight'] = $insight;
        }

        return [$context, $thread];
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function placeholderPressureScore(array $row, int $index): int
    {
        $score = max(35, 96 - ($index * 7));

        if (($row['kind'] ?? '') === 'call' && ($row['status'] ?? '') === CallSessionStatus::Ringing->value) {
            $score += 8;
        }

        if (! ($row['matched'] ?? true)) {
            $score += 5;
        }

        if (($row['state'] ?? '') === 'unread' || ($row['state'] ?? '') === 'shop_turn') {
            $score += 4;
        }

        if (($row['kind'] ?? '') === 'website_lead') {
            $score += 6;
        }

        return min(100, $score);
    }

    /**
     * @return array<string, int|string>
     */
    private function selectionQuery(string $key, ?string $turn = null, ?string $filter = null): array
    {
        [$kind, $id] = explode(':', $key, 2);

        $params = match ($kind) {
            'conversation' => ['conversation' => (int) $id],
            'lead' => ['lead' => (int) $id],
            'call' => ['call' => (int) $id],
            default => [],
        };

        // Prefer an explicit filter, then the advisor's current Inbox context, then turn mapping.
        // Never invent filter=needs when the advisor is already in All / Waiting / Resolved.
        $resolvedFilter = $filter
            ?? $this->currentInboxFilterOrNull()
            ?? match ($turn) {
                'shop' => 'needs',
                'customer' => 'waiting',
                default => null,
            };

        if ($resolvedFilter !== null && $resolvedFilter !== '') {
            $params['filter'] = $this->normalizeListFilter($resolvedFilter, $turn);
        }

        foreach (['owner', 'channel', 'shown'] as $contextKey) {
            $value = request()->string($contextKey)->toString();
            if ($value !== '') {
                $params[$contextKey] = $contextKey === 'shown' ? (int) $value : $value;
            }
        }

        return $params;
    }

    private function sectionRoute(string $section): string
    {
        return match ($section) {
            'history' => 'operations.communications.history',
            'attention' => 'operations.communications.inbox',
            default => 'operations.communications.inbox',
        };
    }

    private function selectionUrl(string $section, string $key): string
    {
        $filter = $section === 'inbox'
            ? $this->currentInboxFilter()
            : ($section === 'attention' ? 'needs' : null);

        $params = $this->selectionQuery($key, filter: $filter);

        if ($section === 'history') {
            $params = array_merge(request()->only(['q', 'from', 'to', 'media', 'page']), $params);
        }

        return route($this->sectionRoute($section), $params);
    }

    /**
     * The filter the advisor is currently working under. Defaults to All Inbox.
     */
    private function currentInboxFilter(string $default = 'all'): string
    {
        return $this->currentInboxFilterOrNull() ?? match (request()->string('turn')->toString()) {
            'customer' => 'waiting',
            'shop' => 'needs',
            default => $default,
        };
    }

    private function currentInboxFilterOrNull(): ?string
    {
        $filter = request()->string('filter')->toString();

        return in_array($filter, ['all', 'needs', 'waiting', 'resolved', 'archived', 'spam'], true) ? $filter : null;
    }

    private function normalizeListFilter(?string $listFilter, ?string $turnFilter): string
    {
        if (in_array($listFilter, ['all', 'needs', 'waiting', 'resolved', 'archived', 'spam'], true)) {
            return $listFilter;
        }

        return match ($turnFilter) {
            'customer' => 'waiting',
            'shop' => 'needs',
            default => 'all',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $listItems
     * @return list<array<string, mixed>>
     */
    private function enrichListIdentities(array $listItems): array
    {
        $conversationIds = [];
        $nonConversationPhones = [];

        foreach ($listItems as $item) {
            if (($item['kind'] ?? '') === 'conversation') {
                $conversationIds[] = (int) Str::after((string) ($item['key'] ?? ''), 'conversation:');
            } else {
                $nonConversationPhones[] = (string) ($item['normalized_phone'] ?? $item['phone'] ?? '');
            }
        }

        $contexts = $nonConversationPhones === []
            ? []
            : $this->callContextResolver->mapForAttentionList($nonConversationPhones);
        $conversations = $conversationIds === []
            ? collect()
            : Conversation::query()->with('owner:id,name')->whereIn('id', array_values(array_filter($conversationIds)))->get();
        $relationships = $this->relationshipContext->mapForConversations($conversations);

        return array_map(function (array $item) use ($contexts, $relationships): array {
            $normalized = PhoneNumber::normalize((string) ($item['normalized_phone'] ?? $item['phone'] ?? ''));
            $context = $normalized !== null ? ($contexts[$normalized] ?? null) : null;
            $conversationId = ($item['kind'] ?? '') === 'conversation'
                ? (int) Str::after((string) ($item['key'] ?? ''), 'conversation:')
                : 0;
            $relationship = $conversationId > 0 ? ($relationships[$conversationId] ?? null) : null;
            $identity = $this->identityProjection->forListRow($item, $context, $relationship);

            $item['headline'] = (string) ($identity['name'] ?? $item['headline'] ?? 'Unmatched');
            $item['phone'] = $identity['phone'] ?? $item['phone'] ?? null;
            $item['subtitle'] = $identity['phone'] ?? $item['subtitle'] ?? '';
            $item['email'] = $identity['email'] ?? null;
            $item['known_customer'] = (bool) ($identity['known_customer'] ?? false);
            $item['link_status'] = (string) ($identity['link_status'] ?? 'Unmatched');
            $item['vehicle_label'] = $identity['vehicle_label'] ?? null;
            $item['ro_label'] = $identity['ro_label'] ?? null;
            $item['ro_status'] = $identity['ro_status'] ?? null;
            $item['visit_source'] = $identity['visit_source'] ?? CommunicationsVisitSource::None->value;
            $item['visit_label'] = $identity['visit_label'] ?? 'No current visit';
            $item['turn_label'] = $identity['turn_label'] ?? ($item['reason'] ?? '');
            $item['shop_hint'] = $this->listVisitHint($identity);
            $item['customer_id'] = $identity['customer_id'] ?? $item['customer_id'] ?? null;
            $item['normalized_phone'] = $identity['normalized_phone'] ?? $item['normalized_phone'] ?? null;

            return $item;
        }, $listItems);

        return $this->withDirectoryNames($listItems);
    }

    /**
     * Multi-channel discussion badges for canonical authorities.
     *
     * Stage 2 retired presentation ListDedupe; SMS/Email presence is derived from the
     * authority plus redirected endpoint surfaces in one batched query (no N+1).
     *
     * @param  list<array<string, mixed>>  $listItems
     * @return list<array<string, mixed>>
     */
    private function attachCanonicalChannelBadges(array $listItems): array
    {
        $authorityIds = [];
        foreach ($listItems as $item) {
            if (($item['kind'] ?? '') !== 'conversation') {
                continue;
            }
            $id = (int) Str::after((string) ($item['key'] ?? ''), 'conversation:');
            if ($id > 0) {
                $authorityIds[] = $id;
            }
        }
        $authorityIds = array_values(array_unique($authorityIds));
        if ($authorityIds === []) {
            return $listItems;
        }

        $surfaces = Conversation::query()
            ->where(function (Builder $query) use ($authorityIds): void {
                $query->whereIn('id', $authorityIds)
                    ->orWhereIn('canonical_conversation_id', $authorityIds);
            })
            ->get(['id', 'canonical_conversation_id', 'contact_surface']);

        /** @var array<int, \Illuminate\Support\Collection<int, Conversation>> $byAuthority */
        $byAuthority = [];
        foreach ($surfaces as $surface) {
            $authorityId = $surface->canonical_conversation_id !== null
                ? (int) $surface->canonical_conversation_id
                : (int) $surface->id;
            if (! in_array($authorityId, $authorityIds, true)) {
                continue;
            }
            $byAuthority[$authorityId] ??= collect();
            $byAuthority[$authorityId]->push($surface);
        }

        $unified = app(UnifiedCustomerConversationProjection::class);

        return array_map(function (array $item) use ($byAuthority, $unified): array {
            if (($item['kind'] ?? '') !== 'conversation') {
                return $item;
            }
            $id = (int) Str::after((string) ($item['key'] ?? ''), 'conversation:');
            $endpoints = $byAuthority[$id] ?? collect();
            if ($endpoints->isEmpty()) {
                return $item;
            }

            $labels = array_values(array_filter(
                $unified->channelLabelsForEndpoints($endpoints),
                static fn (string $label): bool => $label !== 'Customer',
            ));
            if (count($labels) > 1) {
                $item['channel_badges'] = $labels;
                $item['grouped'] = true;
                $item['channel_text'] = implode(' · ', $labels);
            }

            return $item;
        }, $listItems);
    }

    /**
     * A linked directory person or organization names the row instead of a raw phone or email (then customer
     * name, then endpoint). Two batched lookups per list; calls borrow the name from the phone thread.
     *
     * @param  list<array<string, mixed>>  $listItems
     * @return list<array<string, mixed>>
     */
    private function withDirectoryNames(array $listItems): array
    {
        $conversationIds = [];
        $phones = [];

        foreach ($listItems as $item) {
            if (($item['kind'] ?? '') === 'conversation') {
                $conversationIds[] = (int) Str::after((string) ($item['key'] ?? ''), 'conversation:');
            } elseif (($item['kind'] ?? '') === 'call') {
                $phones[] = PhoneNumber::normalize((string) ($item['normalized_phone'] ?? $item['phone'] ?? ''));
            }
        }

        $byConversation = $this->directoryNames->forConversations($conversationIds);
        $byPhone = $this->directoryNames->forPhones($phones);

        if ($byConversation === [] && $byPhone === []) {
            return $listItems;
        }

        return array_map(function (array $item) use ($byConversation, $byPhone): array {
            $name = ($item['kind'] ?? '') === 'conversation'
                ? ($byConversation[(int) Str::after((string) ($item['key'] ?? ''), 'conversation:')] ?? null)
                : ($byPhone[(string) PhoneNumber::normalize((string) ($item['normalized_phone'] ?? $item['phone'] ?? ''))] ?? null);

            if ($name !== null) {
                $item['headline'] = $name;
                $item['directory_name'] = $name;
            }

            return $item;
        }, $listItems);
    }

    /**
     * @param  array<string, mixed>  $identity
     */
    private function listVisitHint(array $identity): string
    {
        $source = (string) ($identity['visit_source'] ?? CommunicationsVisitSource::None->value);

        if ($source === CommunicationsVisitSource::Multiple->value) {
            return 'Multiple open visits';
        }

        $parts = array_filter([
            (string) ($identity['vehicle_label'] ?? ''),
            (string) ($identity['ro_label'] ?? ''),
            (string) ($identity['ro_status'] ?? ''),
            $source === CommunicationsVisitSource::Inferred->value ? 'Inferred' : null,
        ]);

        return $parts !== [] ? implode(' · ', $parts) : 'No current visit';
    }

    public static function listLimit(?int $requested): int
    {
        $requested = max(self::LIST_PAGE_SIZE, (int) $requested);

        return min(self::LIST_MAX, (int) ceil($requested / self::LIST_PAGE_SIZE) * self::LIST_PAGE_SIZE);
    }

    /**
     * Rows strictly after the advisor's last loaded Inbox key (stable cursor for append pagination).
     * When the cursor is missing (row left the filter), return the full page so the client can reconcile.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function listItemsAfter(array $items, string $afterKey): array
    {
        if ($afterKey === '' || $items === []) {
            return $items;
        }

        $keys = array_map(fn (array $item): string => (string) ($item['key'] ?? ''), $items);
        $at = array_search($afterKey, $keys, true);

        if ($at === false) {
            return $items;
        }

        return array_values(array_slice($items, $at + 1));
    }

    /**
     * One row per list key; keep the newer activity. Prevents call→conversation remaps from
     * emitting a second conversation:X with an older call timestamp.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function dedupeByListKey(array $items): array
    {
        $winners = [];

        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '');
            if ($key === '') {
                $winners[] = $item;

                continue;
            }

            if (! isset($winners[$key])) {
                $winners[$key] = $item;

                continue;
            }

            $winners[$key] = $this->listItemSortDescending($winners[$key], $item) <= 0
                ? $winners[$key]
                : $item;
        }

        return array_values($winners);
    }

    /**
     * Align conversation sort_at with the SQL activity clock (max message/call).
     * Remapped call rows otherwise keep an older call timestamp and reappear on later pages.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function applyCanonicalConversationSortAt(array $items): array
    {
        $ids = [];
        foreach ($items as $item) {
            $key = (string) ($item['key'] ?? '');
            if (str_starts_with($key, 'conversation:')) {
                $ids[] = (int) substr($key, strlen('conversation:'));
            }
        }
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return $items;
        }

        $canonical = $this->canonicalActivityByConversationId($ids);

        return array_map(function (array $item) use ($canonical): array {
            $key = (string) ($item['key'] ?? '');
            if (! str_starts_with($key, 'conversation:')) {
                return $item;
            }
            $id = (int) substr($key, strlen('conversation:'));
            $at = $canonical[$id] ?? null;
            if ($at === null || $at === '') {
                return $item;
            }
            $current = (string) ($item['sort_at'] ?? '');
            if ($current === '' || $at > $current) {
                $item['sort_at'] = $at;
            }

            return $item;
        }, $items);
    }

    /**
     * @param  list<int>  $conversationIds
     * @return array<int, string> ISO-8601 activity times keyed by conversation id
     */
    private function canonicalActivityByConversationId(array $conversationIds): array
    {
        if ($conversationIds === [] || ! SchemaPresence::hasTable('conversations')) {
            return [];
        }

        $query = Conversation::query()->whereIn('conversations.id', $conversationIds);
        if ($this->usesCanonicalAuthorityList()
            && SchemaPresence::hasColumn('conversations', 'last_communication_at')
            && ! $this->needsHistoricalActivityFallback()) {
            $rows = $query
                ->select('conversations.id')
                ->selectRaw('conversations.last_communication_at as canonical_activity_at')
                ->get();
        } else {
            $this->joinLatestCommunicationActivityAggregates($query);
            $activity = $this->effectiveCommunicationActivitySql();
            $rows = $query
                ->select('conversations.id')
                ->selectRaw("({$activity}) as canonical_activity_at")
                ->get();
        }

        $out = [];
        foreach ($rows as $row) {
            $raw = $row->canonical_activity_at ?? null;
            if ($raw === null || $raw === '') {
                continue;
            }
            try {
                $out[(int) $row->id] = Carbon::parse((string) $raw)->toIso8601String();
            } catch (\Throwable) {
                $out[(int) $row->id] = (string) $raw;
            }
        }

        return $out;
    }

    private function usesCanonicalAuthorityList(): bool
    {
        return app(ConversationCanonical::class)->writesEnabled();
    }

    /**
     * Remapped call→conversation rows carry the call's older sort_at. After canonicalization,
     * any conversation whose activity is still before the cursor belongs on an earlier page.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function excludeRowsDeliveredBeforeCursor(array $items, string $afterSortAt, string $afterKey): array
    {
        return array_values(array_filter(
            $items,
            function (array $item) use ($afterSortAt, $afterKey): bool {
                $sortAt = (string) ($item['sort_at'] ?? '');
                $key = (string) ($item['key'] ?? '');
                if ($key === '') {
                    return false;
                }

                // Null activity sorts after every timestamp — never "already delivered" vs a real cursor.
                if ($sortAt === '') {
                    if (trim($afterSortAt) === '') {
                        return $this->listKeySortsAfterCursor($key, $afterKey);
                    }

                    return true;
                }

                // Newer than cursor → already on a prior page.
                if ($sortAt > $afterSortAt) {
                    return false;
                }
                if ($sortAt === $afterSortAt && ! $this->listKeySortsAfterCursor($key, $afterKey)) {
                    return false;
                }

                return true;
            },
        ));
    }

    /**
     * Next Inbox page after a stable (sort_at, key) cursor. Fetches and enriches only the new page —
     * never reloads previously delivered rows. Pins/archive/internal staff lanes stay chronological
     * overlays on this same activity order later; they must not rewrite this keyset.
     *
     * @return array{
     *     list_items: list<array<string, mixed>>,
     *     has_more: bool,
     *     list_total: int|null,
     *     list_filter: string,
     *     owner_filter: string,
     *     poll_signature: string,
     *     filter_counts: array<string, int>,
     * }
     */
    public function inboxAppendPage(
        User $viewer,
        string $listFilter,
        string $ownerFilter,
        ?string $channel,
        string $afterKey,
        string $afterSortAt,
    ): array {
        $filter = $this->normalizeListFilter($listFilter, null);
        $ownerFilter = in_array($ownerFilter, ['everyone', 'mine', 'unassigned'], true) ? $ownerFilter : 'everyone';
        $channelFilter = CommunicationsSurfaceChannel::fromQuery($channel);
        $pageSize = self::LIST_PAGE_SIZE;
        $pollSignature = $this->pollSignature($filter, null, null, null);
        $filterCounts = $this->cheapFilterCounts($viewer, null, $filter);

        $cursorSort = $this->normalizeListCursorSortAt($afterSortAt);
        // Over-fetch: remapped call→conversation rows that already belonged on earlier pages
        // are dropped after canonical activity is applied (see excludeRowsDeliveredBeforeCursor).
        $items = $this->discoverableListItemsAfter($viewer, $filter, $ownerFilter, $cursorSort, $afterKey, ($pageSize + 1) * 2);
        $items = $this->dedupeByListKey($items);
        $items = $this->enrichListIdentities($items);
        if (! $this->usesCanonicalAuthorityList()) {
            $items = $this->listDedupe->dedupe($items);
        } else {
            $items = $this->attachCanonicalChannelBadges($items);
        }
        // Must match first-page inbox(): SQL keyset and PHP sort_at use the same activity clock.
        $items = $this->applyLatestCallCommunicationActivity($items);
        $items = $this->applyCanonicalConversationSortAt($items);
        usort($items, $this->listItemSortDescending(...));
        $presentation = app(CommunicationsInboxPresentation::class);
        $items = $presentation->decorateList($items, $viewer);
        $items = $presentation->applyOwnerFilter($items, $ownerFilter, $viewer);

        if ($channelFilter !== CommunicationsSurfaceChannel::All) {
            $items = array_values(array_filter(
                $items,
                fn (array $item): bool => ($item['channel'] ?? null) === $channelFilter->value,
            ));
        }

        $items = array_map(fn (array $item): array => $this->withChannelPresentation($item), $items);
        // Drop remapped call rows whose conversation already appeared earlier (newer activity).
        $items = $this->excludeRowsDeliveredBeforeCursor($items, $cursorSort, $afterKey);
        $items = $this->listItemsAfterCursor($items, $cursorSort, $afterKey);
        $hasMore = count($items) > $pageSize;
        $items = array_slice($items, 0, $pageSize);

        return [
            'list_items' => $items,
            'has_more' => $hasMore,
            'list_total' => $channelFilter === CommunicationsSurfaceChannel::All
                ? (int) ($filterCounts[$filter] ?? $filterCounts['all'] ?? 0)
                : null,
            'list_filter' => $filter,
            'owner_filter' => $ownerFilter,
            'poll_signature' => $pollSignature,
            'filter_counts' => $filterCounts,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function listItemsAfterCursor(array $items, string $afterSortAt, string $afterKey): array
    {
        return array_values(array_filter(
            $items,
            function (array $item) use ($afterSortAt, $afterKey): bool {
                $sortAt = (string) ($item['sort_at'] ?? '');
                $key = (string) ($item['key'] ?? '');
                if ($key === '' || $key === $afterKey) {
                    return false;
                }

                // Null/empty activity sorts after every timestamp (same as SQL nulls-last).
                if (trim($afterSortAt) === '') {
                    return $sortAt === '' && $this->listKeySortsAfterCursor($key, $afterKey);
                }

                if ($sortAt === '') {
                    return true;
                }
                if ($sortAt < $afterSortAt) {
                    return true;
                }
                if ($sortAt > $afterSortAt) {
                    return false;
                }

                // Same timestamp: keep rows that sort after the cursor (numeric id DESC for conversations).
                return $this->listKeySortsAfterCursor($key, $afterKey);
            },
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function discoverableListItemsAfter(
        User $viewer,
        string $lane,
        string $ownerFilter,
        string $afterSortAt,
        string $afterKey,
        int $limit,
    ): array {
        $items = $this->inboxConversationItemsAfter($lane, $viewer, $ownerFilter, $afterSortAt, $afterKey, $limit);
        if ($this->usesCanonicalAuthorityList()) {
            usort($items, $this->listItemSortDescending(...));

            return array_slice($items, 0, $limit);
        }

        $calls = array_values(array_filter(
            $this->inboxCallItems(),
            function (array $item) use ($afterSortAt, $afterKey): bool {
                $sortAt = (string) ($item['sort_at'] ?? '');
                $key = (string) ($item['key'] ?? '');
                if ($sortAt === '' || $key === '' || $key === $afterKey) {
                    return false;
                }
                if ($sortAt < $afterSortAt) {
                    return true;
                }
                if ($sortAt > $afterSortAt) {
                    return false;
                }

                return $this->listKeySortsAfterCursor($key, $afterKey);
            },
        ));
        $listItems = $this->threadCallRowsIntoConversations(array_merge($calls, $items));
        usort($listItems, $this->listItemSortDescending(...));

        return array_slice($listItems, 0, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function inboxConversationItemsAfter(
        string $lane,
        User $viewer,
        string $ownerFilter,
        string $afterSortAt,
        string $afterKey,
        int $limit,
    ): array {
        $query = $this->scopeToOwner(Conversation::query(), $ownerFilter, $viewer)
            ->with([
                'owner:id,name',
                'customer:id,first_name,last_name,phone,email',
                'messages' => fn ($query) => $query
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->limit(1)
                    ->with('attachments'),
            ]);
        $this->orderByLatestCommunicationActivity($query);
        $this->constrainToActivityAfterCursor($query, $afterSortAt, $afterKey);
        $query->limit($limit);
        app(ConversationWork::class)->applyLane($query, $lane);
        $this->excludePinnedFromActiveLane($query, $lane, $viewer);

        return $query
            ->get()
            ->reject(fn (Conversation $conversation): bool => $this->hidesAutomatedConfirmation($lane, $conversation)
                || $this->hidesHandledWebsiteLead($lane, $conversation))
            ->pipe(function ($conversations) use ($lane) {
                $leadsByConversationId = $this->conversationLeadResolver->mapForConversations($conversations);

                return $conversations->map(function (Conversation $conversation) use ($leadsByConversationId, $lane): array {
                    $resolved = $conversation->status === ConversationStatus::Resolved;
                    $itemFilter = $lane === 'all' ? 'all' : ($lane ?? 'all');

                    return $this->cheapConversationQueueItem(
                        $conversation,
                        $leadsByConversationId[$conversation->id] ?? null,
                        filter: $itemFilter,
                        resolved: $resolved,
                    );
                });
            })
            ->all();
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    private function constrainToActivityAfterCursor(Builder $query, string $afterSortAt, string $afterKey): void
    {
        $afterId = str_starts_with($afterKey, 'conversation:')
            ? (int) substr($afterKey, strlen('conversation:'))
            : null;

        // Must match orderByLatestCommunicationActivity (stamped-only or coalesce fallback).
        $activity = $this->usesCanonicalAuthorityList()
            && SchemaPresence::hasColumn('conversations', 'last_communication_at')
            && ! $this->needsHistoricalActivityFallback()
            ? 'conversations.last_communication_at'
            : $this->effectiveCommunicationActivitySql();

        // Null-activity cursor: only older null-activity rows (smaller id). Matches
        // orderByLatestCommunicationActivity nulls-last + id DESC tie-break.
        if (trim($afterSortAt) === '') {
            $query->where(function (Builder $outer) use ($activity, $afterId): void {
                $outer->whereRaw("({$activity}) IS NULL");
                if ($afterId !== null && $afterId > 0) {
                    $outer->where('conversations.id', '<', $afterId);
                }
            });

            return;
        }

        try {
            $sqlSortAt = Carbon::parse($afterSortAt)->utc()->format('Y-m-d H:i:s');
        } catch (\Throwable) {
            $sqlSortAt = $afterSortAt;
        }

        // Null activity sorts after every timestamp, so include IS NULL when paging
        // forward from a real activity cursor.
        $query->where(function (Builder $outer) use ($activity, $sqlSortAt, $afterId): void {
            $outer->whereRaw("({$activity}) < ?", [$sqlSortAt])
                ->orWhereRaw("({$activity}) IS NULL");
            if ($afterId !== null && $afterId > 0) {
                $outer->orWhere(function (Builder $tie) use ($activity, $sqlSortAt, $afterId): void {
                    $tie->whereRaw("({$activity}) = ?", [$sqlSortAt])
                        ->where('conversations.id', '<', $afterId);
                });
            }
        });
    }

    /**
     * Latest message or call time only. Intentionally omits conversations.updated_at so
     * identity stamps, hub provision, and administrative saves cannot promote Inbox rows.
     * Phone rows use phone-keyed calls; customer hubs also use customer-keyed calls.
     */
    private function latestCommunicationActivitySql(): string
    {
        $hasMessages = SchemaPresence::hasTable('conversation_messages');
        $hasCalls = SchemaPresence::hasTable('call_sessions');
        $hasCallConversation = $hasCalls && SchemaPresence::hasColumn('call_sessions', 'conversation_id');
        $messageAt = $hasMessages ? 'comms_last_message.last_message_at' : 'NULL';
        $phoneCallAt = $hasCalls ? 'comms_last_call.last_call_at' : 'NULL';
        $hubCallAt = $hasCalls ? 'comms_last_call_customer.last_call_at' : 'NULL';
        $conversationCallAt = $hasCallConversation ? 'comms_last_call_conversation.last_call_at' : 'NULL';
        // Portable null-safe max (SQLite has no GREATEST).
        $callAt = $hasCalls
            ? $this->sqlNullableTimestampMax(
                $this->sqlNullableTimestampMax($conversationCallAt, $phoneCallAt),
                $hubCallAt,
            )
            : 'NULL';

        return 'CASE'
            ." WHEN {$messageAt} IS NULL THEN ({$callAt})"
            ." WHEN ({$callAt}) IS NULL THEN {$messageAt}"
            ." WHEN ({$callAt}) > {$messageAt} THEN ({$callAt})"
            ." ELSE {$messageAt}"
            .' END';
    }

    /**
     * Null-safe timestamp max that works on MySQL and SQLite.
     */
    private function sqlNullableTimestampMax(string $left, string $right): string
    {
        return 'CASE'
            ." WHEN ({$left}) IS NULL THEN ({$right})"
            ." WHEN ({$right}) IS NULL THEN ({$left})"
            ." WHEN ({$left}) > ({$right}) THEN ({$left})"
            ." ELSE ({$right})"
            .' END';
    }

    private function normalizeListCursorSortAt(string $afterSortAt): string
    {
        try {
            // Keep the same ISO-8601 shape cheapConversationQueueItem stores on sort_at.
            return Carbon::parse($afterSortAt)->toIso8601String();
        } catch (\Throwable) {
            return $afterSortAt;
        }
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     */
    private function listItemSortDescending(array $left, array $right): int
    {
        $byTime = strcmp((string) ($right['sort_at'] ?? ''), (string) ($left['sort_at'] ?? ''));
        if ($byTime !== 0) {
            return $byTime;
        }

        // Match SQL orderByDesc(conversations.id): numeric id DESC, never lexicographic key strings
        // (conversation:9 must sort after conversation:10).
        return $this->compareListKeysDescending(
            (string) ($left['key'] ?? ''),
            (string) ($right['key'] ?? ''),
        );
    }

    /**
     * Conversation list keys use numeric id order (same as SQL). Other keys keep string DESC.
     *
     * @return int Negative when $left should sort before $right in descending order.
     */
    private function compareListKeysDescending(string $leftKey, string $rightKey): int
    {
        $leftId = $this->conversationIdFromListKey($leftKey);
        $rightId = $this->conversationIdFromListKey($rightKey);
        if ($leftId !== null && $rightId !== null) {
            return $rightId <=> $leftId;
        }

        return strcmp($rightKey, $leftKey);
    }

    /**
     * True when $key sorts after $afterKey under the same DESC id/key rule as SQL+PHP list order.
     */
    private function listKeySortsAfterCursor(string $key, string $afterKey): bool
    {
        $id = $this->conversationIdFromListKey($key);
        $afterId = $this->conversationIdFromListKey($afterKey);
        if ($id !== null && $afterId !== null) {
            return $id < $afterId;
        }

        return strcmp($key, $afterKey) < 0;
    }

    private function conversationIdFromListKey(string $key): ?int
    {
        if (! str_starts_with($key, 'conversation:')) {
            return null;
        }

        $raw = substr($key, strlen('conversation:'));
        if ($raw === '' || ! ctype_digit($raw)) {
            return null;
        }

        return (int) $raw;
    }

    /**
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    private function scopeToOwner(Builder $query, string $ownerFilter, User $viewer): Builder
    {
        return match ($ownerFilter) {
            'mine' => $query->where('owned_by_user_id', $viewer->id),
            'unassigned' => $query->whereNull('owned_by_user_id'),
            default => $query,
        };
    }

    /**
     * Active Inbox pages exclude pinned keys so the pinned section owns those rows.
     * Archive/Spam folders keep chronological order without a pin section.
     *
     * @param  Builder<Conversation>  $query
     */
    private function excludePinnedFromActiveLane(Builder $query, string $lane, User $viewer): void
    {
        if (in_array($lane, ['archived', 'spam'], true)) {
            return;
        }

        $pinnedIds = $this->activePinnedConversationIds($viewer);
        if ($pinnedIds === []) {
            return;
        }

        $query->whereNotIn('id', $pinnedIds);
    }

    /**
     * Pins only reorder open and resolved conversations. Archived history stays
     * in All as an ordinary row.
     *
     * @return list<int>
     */
    private function activePinnedConversationIds(User $viewer): array
    {
        $ids = app(ConversationPinning::class)->effectivePinnedConversationIds($viewer);
        if ($ids === []) {
            return [];
        }

        return Conversation::query()
            ->whereIn('id', $ids)
            ->whereIn('status', [
                ConversationStatus::Open->value,
                ConversationStatus::Resolved->value,
            ])
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Prepend effective pins for the active Inbox. Pins never appear in Archive/Spam.
     *
     * @param  list<array<string, mixed>>  $listItems
     * @return list<array<string, mixed>>
     */
    private function withPinnedSection(
        array $listItems,
        User $viewer,
        string $filter,
        string $ownerFilter,
        int $limit,
    ): array {
        if (in_array($filter, ['archived', 'spam'], true)) {
            return array_map(static function (array $item): array {
                $item['pinned'] = false;
                $item['pin_personal'] = false;
                $item['pin_shop'] = false;

                return $item;
            }, $listItems);
        }

        $pinning = app(ConversationPinning::class);
        $pinnedIds = $this->activePinnedConversationIds($viewer);
        if ($pinnedIds === []) {
            return array_map(static function (array $item): array {
                $item['pinned'] = false;
                $item['pin_personal'] = false;
                $item['pin_shop'] = false;

                return $item;
            }, $listItems);
        }

        $lane = in_array($filter, ['needs', 'waiting', 'resolved'], true) ? $filter : 'all';
        $pinnedItems = $this->inboxConversationItemsForIds($lane, $viewer, $ownerFilter, $pinnedIds);
        $pinState = $pinning->pinStateFor($viewer, $pinnedIds);

        $pinnedItems = array_map(function (array $item) use ($pinState): array {
            $id = (int) Str::after((string) ($item['key'] ?? ''), 'conversation:');
            $state = $pinState[$id] ?? ['personal' => false, 'shop' => false];
            $item['pinned'] = true;
            $item['pin_personal'] = (bool) $state['personal'];
            $item['pin_shop'] = (bool) $state['shop'];

            return $this->withChannelPresentation($item);
        }, $pinnedItems);

        usort($pinnedItems, $this->listItemSortDescending(...));

        $unpinned = array_map(static function (array $item): array {
            $item['pinned'] = false;
            $item['pin_personal'] = false;
            $item['pin_shop'] = false;

            return $item;
        }, $listItems);

        // Pinned first; keep overall page budget so append still pages ordinary rows.
        $merged = array_merge($pinnedItems, $unpinned);

        return array_slice($merged, 0, max($limit, count($pinnedItems) + count($unpinned)));
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function inboxConversationItemsForIds(string $lane, User $viewer, string $ownerFilter, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $query = $this->scopeToOwner(Conversation::query(), $ownerFilter, $viewer)
            ->whereIn('id', $ids)
            ->with([
                'owner:id,name',
                'customer:id,first_name,last_name,phone,email',
                'messages' => fn ($query) => $query
                    ->orderByDesc('occurred_at')
                    ->orderByDesc('id')
                    ->limit(1)
                    ->with('attachments'),
            ]);
        $this->orderByLatestCommunicationActivity($query);
        app(ConversationWork::class)->applyLane($query, $lane);

        return $query
            ->get()
            ->reject(fn (Conversation $conversation): bool => $this->hidesAutomatedConfirmation($lane, $conversation)
                || $this->hidesHandledWebsiteLead($lane, $conversation))
            ->pipe(function ($conversations) use ($lane) {
                $leadsByConversationId = $this->conversationLeadResolver->mapForConversations($conversations);

                return $conversations->map(function (Conversation $conversation) use ($leadsByConversationId, $lane): array {
                    $resolved = $conversation->status === ConversationStatus::Resolved;
                    $itemFilter = $lane === 'all' ? 'all' : ($lane ?? 'all');

                    return $this->cheapConversationQueueItem(
                        $conversation,
                        $leadsByConversationId[$conversation->id] ?? null,
                        filter: $itemFilter,
                        resolved: $resolved,
                    );
                });
            })
            ->all();
    }

    /**
     * Conversation totals come from the lane queries so the advisor filter
     * counts the whole lane, not just the page that was loaded.
     *
     * @param  array{all: int, needs: int, waiting: int, resolved: int}  $filterCounts
     * @param  list<array<string, mixed>>  $listItems
     * @return array{everyone: int, mine: int, unassigned: int}
     */
    private function ownerCounts(string $filter, array $filterCounts, User $viewer, array $listItems): array
    {
        $lane = $filter === 'all' ? 'all' : $filter;
        $everyoneConversations = (int) ($filterCounts[$lane === 'all' ? 'all' : $lane] ?? 0);
        $callRows = array_values(array_filter($listItems, fn (array $item): bool => ($item['kind'] ?? '') !== 'conversation'));

        // Single lane scan with conditional owner aggregates — avoids repeating the
        // discoverability filter once for mine and again for unassigned (~1s each on LNP).
        $owned = Conversation::query();
        app(ConversationWork::class)->applyLane($owned, $lane);
        $row = $owned
            ->toBase()
            ->selectRaw(
                'SUM(CASE WHEN owned_by_user_id = ? THEN 1 ELSE 0 END) as mine_count',
                [$viewer->id],
            )
            ->selectRaw('SUM(CASE WHEN owned_by_user_id IS NULL THEN 1 ELSE 0 END) as unassigned_count')
            ->first();

        return [
            'everyone' => $everyoneConversations + count($callRows),
            'mine' => (int) ($row->mine_count ?? 0)
                + count(array_filter($callRows, fn (array $item): bool => (int) ($item['owner_id'] ?? 0) === (int) $viewer->id)),
            'unassigned' => (int) ($row->unassigned_count ?? 0)
                + count(array_filter($callRows, fn (array $item): bool => (int) ($item['owner_id'] ?? 0) === 0)),
        ];
    }

    /**
     * @return array{all: int, needs: int, waiting: int, resolved: int}
     */
    private function cheapFilterCounts(?User $viewer, ?Carbon $previousLastSeenAt, string $filter = 'all'): array
    {
        return app(ConversationWork::class)->counts();
    }

    private function conversationKeyForCallSession(int $callSessionId): ?string
    {
        $session = CallSession::query()->find($callSessionId);

        if ($session === null) {
            return null;
        }

        // A live call is an interrupt, not history - keep the call selection
        // so the advisor sees ringing/active state instead of the quiet
        // conversation shell.
        if (in_array($session->status, [CallSessionStatus::Ringing, CallSessionStatus::Answered], true)) {
            return null;
        }

        if ($this->usesCanonicalAuthorityList() && filled($session->conversation_id)) {
            $canonical = app(ConversationCanonical::class)->resolveId((int) $session->conversation_id);

            return $canonical !== null ? 'conversation:'.$canonical->id : 'conversation:'.(int) $session->conversation_id;
        }

        $phone = $this->callerDisplayPhone->normalizedForSession($session)
            ?? $session->normalized_from
            ?? PhoneNumber::normalize((string) $session->from_number);

        if ($phone === null || $phone === '') {
            return null;
        }

        $conversationId = Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Phone)
            ->where('contact_address', $phone)
            ->where('status', ConversationStatus::Open->value)
            ->value('id');

        return $conversationId !== null ? 'conversation:'.$conversationId : null;
    }

    /**
     * @param  list<array<string, mixed>>  $listItems
     * @param  array<string, mixed>  $callItem
     * @return array<string, mixed>|null
     */
    private function matchingConversationListItem(array $listItems, array $callItem): ?array
    {
        $customerByPhone = [];

        foreach (array_merge([$callItem], $listItems) as $item) {
            $normalized = PhoneNumber::normalize((string) ($item['normalized_phone'] ?? ''));

            if ($normalized !== null && isset($item['customer_id']) && (int) $item['customer_id'] > 0) {
                $customerByPhone[$normalized] = (int) $item['customer_id'];
            }
        }

        $callIdentity = $this->listDedupe->identityKey($callItem, $customerByPhone);

        foreach ($listItems as $item) {
            if (($item['kind'] ?? '') !== 'conversation') {
                continue;
            }

            if ($this->listDedupe->identityKey($item, $customerByPhone) === $callIdentity) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $listItems
     * @return array{shop: int, customer: int, all: int}
     */
    private function turnCounts(array $listItems): array
    {
        $shop = 0;
        $customer = 0;

        foreach ($listItems as $item) {
            if (($item['turn'] ?? '') === 'shop') {
                $shop++;
            } elseif (($item['turn'] ?? '') === 'customer') {
                $customer++;
            }
        }

        return [
            'shop' => $shop,
            'customer' => $customer,
            'all' => count($listItems),
        ];
    }

    /**
     * Lightweight nav badges - COUNT only, never full list presenters.
     *
     * @return array{shop: int, customer: int, all: int}
     */
    private function cheapTurnCounts(): array
    {
        if (! SchemaPresence::hasTable('conversations')) {
            return ['shop' => 0, 'customer' => 0, 'all' => 0];
        }

        $rows = Conversation::query()
            ->where('status', ConversationStatus::Open->value)
            ->selectRaw('waiting_on, COUNT(*) as aggregate')
            ->groupBy('waiting_on')
            ->pluck('aggregate', 'waiting_on');

        $shop = (int) ($rows[ConversationWaitingOn::Shop->value] ?? $rows['shop'] ?? 0);
        $customer = (int) ($rows[ConversationWaitingOn::Customer->value] ?? $rows['customer'] ?? 0);

        return [
            'shop' => $shop,
            'customer' => $customer,
            'all' => $shop + $customer,
        ];
    }

    /**
     * Cheap queue row - conversation + latest message + batched identity later.
     * Does not call WorkboardPresenter / CustomerCallContextResolver::resolve().
     *
     * @return array<string, mixed>
     */
    /**
     * Order inbox conversation queries by latest message or call activity without a
     * correlated per-row subquery. Production LugsNPlugs (~800 conversations) spent
     * ~2.1s on the old ORDER BY; dual aggregate joins measure ~22ms.
     *
     * @param  Builder<Conversation>  $query
     */
    private function orderByLatestCommunicationActivity(Builder $query): void
    {
        $hasMessages = SchemaPresence::hasTable('conversation_messages');
        $hasCalls = SchemaPresence::hasTable('call_sessions');
        $hasClock = $this->usesCanonicalAuthorityList()
            && SchemaPresence::hasColumn('conversations', 'last_communication_at');

        if (! $hasMessages && ! $hasCalls && ! $hasClock) {
            // No communication tables: stable id order only (never updated_at).
            $query->orderByDesc('conversations.id');

            return;
        }

        // After activity-clock backfill, stamped timestamps are equivalent to historical
        // aggregates — skip O(history) joins. Incomplete clocks keep the coalesce fallback.
        if ($hasClock && ! $this->needsHistoricalActivityFallback()) {
            $query
                ->orderByRaw('('.DatabaseDialect::conditionOrder('conversations.last_communication_at IS NULL', $query).') ASC')
                ->orderByDesc('conversations.last_communication_at')
                ->orderByDesc('conversations.id');

            return;
        }

        $this->joinLatestCommunicationActivityAggregates($query);

        // Stamped Stage 1 clock when present; otherwise real message/call history so
        // pre-migration rows (null last_communication_at) stay discoverable and pageable.
        $activity = $this->effectiveCommunicationActivitySql();

        $query
            ->orderByRaw('('.DatabaseDialect::conditionOrder("{$activity} IS NULL", $query).') ASC')
            ->orderByRaw("({$activity}) DESC")
            ->orderByDesc('conversations.id');
    }

    private function needsHistoricalActivityFallback(): bool
    {
        return app(\App\Ark\Operations\Conversations\ConversationCommunicationActivity::class)
            ->needsHistoricalActivityFallback();
    }

    /**
     * Dual aggregate joins for message/call activity (shared by order + keyset cursor).
     *
     * @param  Builder<Conversation>  $query
     */
    private function joinLatestCommunicationActivityAggregates(Builder $query): void
    {
        $hasMessages = SchemaPresence::hasTable('conversation_messages');
        $hasCalls = SchemaPresence::hasTable('call_sessions');

        if (! $hasMessages && ! $hasCalls) {
            return;
        }

        $query->select('conversations.*');

        if ($hasMessages) {
            $latestMessages = ConversationMessage::query()
                ->select('conversation_id')
                ->selectRaw('MAX(occurred_at) as last_message_at')
                ->groupBy('conversation_id');

            $query->leftJoinSub($latestMessages, 'comms_last_message', function ($join): void {
                $join->on('comms_last_message.conversation_id', '=', 'conversations.id');
            });
        }

        if ($hasCalls) {
            // Prefer Stage 1 conversation_id aggregates (indexed, grows with bindings not raw legs).
            if (SchemaPresence::hasColumn('call_sessions', 'conversation_id')) {
                $latestCallsByConversation = DB::table('call_sessions')
                    ->select('conversation_id')
                    ->selectRaw('MAX(started_at) as last_call_at')
                    ->whereNotNull('conversation_id')
                    ->groupBy('conversation_id');

                $query->leftJoinSub($latestCallsByConversation, 'comms_last_call_conversation', function ($join): void {
                    $join->on('comms_last_call_conversation.conversation_id', '=', 'conversations.id');
                });
            }

            // Legacy / unmatched legs only (null conversation_id) — keeps phone-surface ordering
            // correct without rescanning every historically bound call row as volume grows.
            $fromLegs = DB::table('call_sessions')
                ->selectRaw('normalized_from as phone, started_at')
                ->whereNotNull('normalized_from')
                ->where('normalized_from', '!=', '')
                ->when(
                    SchemaPresence::hasColumn('call_sessions', 'conversation_id'),
                    fn ($query) => $query->whereNull('conversation_id'),
                );
            $toLegs = DB::table('call_sessions')
                ->selectRaw('normalized_to as phone, started_at')
                ->whereNotNull('normalized_to')
                ->where('normalized_to', '!=', '')
                ->when(
                    SchemaPresence::hasColumn('call_sessions', 'conversation_id'),
                    fn ($query) => $query->whereNull('conversation_id'),
                );
            $latestCalls = DB::query()
                ->fromSub($fromLegs->unionAll($toLegs), 'comms_call_legs')
                ->select('phone')
                ->selectRaw('MAX(started_at) as last_call_at')
                ->groupBy('phone');

            $query->leftJoinSub($latestCalls, 'comms_last_call', function ($join): void {
                $join->on('conversations.contact_address', '=', 'comms_last_call.phone')
                    ->where('conversations.contact_surface', '=', 'phone');
            });

            // Customer hubs: call activity stamped to the customer (not phone-surface rows).
            $latestCallsByCustomer = DB::table('call_sessions')
                ->select('customer_id')
                ->selectRaw('MAX(started_at) as last_call_at')
                ->whereNotNull('customer_id')
                ->groupBy('customer_id');

            $query->leftJoinSub($latestCallsByCustomer, 'comms_last_call_customer', function ($join): void {
                $join->on('comms_last_call_customer.customer_id', '=', 'conversations.customer_id')
                    ->where('conversations.contact_surface', '=', 'customer');
            });
        }
    }

    /**
     * Prefer conversations.last_communication_at; fall back to joined message/call maxima
     * for rows that predate the Stage 1 activity column.
     */
    private function effectiveCommunicationActivitySql(): string
    {
        $historical = $this->latestCommunicationActivitySql();

        if ($this->usesCanonicalAuthorityList()
            && SchemaPresence::hasColumn('conversations', 'last_communication_at')) {
            return "COALESCE(conversations.last_communication_at, ({$historical}))";
        }

        return $historical;
    }

    /**
     * @deprecated Prefer orderByLatestCommunicationActivity(). Kept for any diagnostic callers.
     */
    private function lastCommunicationActivityOrderSql(): string
    {
        return '(SELECT MAX(occurred_at) FROM conversation_messages WHERE conversation_messages.conversation_id = conversations.id)';
    }

    /**
     * When the newest communication for a conversation is a call/voicemail, surface it as the
     * row's channel, preview, and sort time so Calls & VM and All stay accurate without an SMS row.
     *
     * @param  list<array<string, mixed>>  $listItems
     * @return list<array<string, mixed>>
     */
    private function applyLatestCallCommunicationActivity(array $listItems): array
    {
        if ($listItems === [] || ! SchemaPresence::hasTable('call_sessions')) {
            return $listItems;
        }

        $phones = [];
        foreach ($listItems as $item) {
            if (($item['kind'] ?? '') !== 'conversation') {
                continue;
            }
            $phone = (string) ($item['normalized_phone'] ?? '');
            if ($phone !== '') {
                $phones[] = $phone;
            }
        }

        $phones = array_values(array_unique($phones));
        if ($phones === []) {
            return $listItems;
        }

        // One round-trip: UNION ALL of indexed LIMIT 1 lookups (not N queries, not full-history OR).
        $union = null;
        foreach ($phones as $phone) {
            $branch = CallSession::query()
                ->excludingFeatureCodeDials()
                ->select('call_sessions.*')
                ->selectRaw('? as ark_match_phone', [$phone])
                ->where(function ($query) use ($phone): void {
                    $query->where('normalized_from', $phone)
                        ->orWhere('normalized_to', $phone);
                })
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->limit(1);
            $union = $union === null ? $branch : $union->unionAll($branch);
        }

        /** @var Collection<string, CallSession> $latestByPhone */
        $latestByPhone = collect();
        if ($union !== null) {
            foreach ($union->get() as $session) {
                if (! $session instanceof CallSession
                    || TelephonyExtensionLegDial::isInboxGhostSession($session)) {
                    continue;
                }
                $phone = (string) ($session->getAttribute('ark_match_phone') ?? '');
                if ($phone !== '' && ! $latestByPhone->has($phone)) {
                    $latestByPhone->put($phone, $session);
                }
            }
        }

        return array_map(function (array $item) use ($latestByPhone): array {
            if (($item['kind'] ?? '') !== 'conversation') {
                return $item;
            }

            $phone = (string) ($item['normalized_phone'] ?? '');
            $session = $phone !== '' ? $latestByPhone->get($phone) : null;
            if (! $session instanceof CallSession || $session->started_at === null) {
                return $item;
            }

            // Established historical ownership must not be overridden by shared/reassigned phones.
            $itemCustomerId = isset($item['customer_id']) ? (int) $item['customer_id'] : null;
            if ($session->customer_id !== null && $itemCustomerId !== null && (int) $session->customer_id !== $itemCustomerId) {
                return $item;
            }

            $callAt = $session->started_at;
            // Snippet is set only for message-backed rows. Call-only threads and call rows
            // folded into conversations have an empty snippet and use created_at as sort
            // fallback — that must not hide newer (or sole) phone activity.
            $hasMessageActivity = trim((string) ($item['snippet'] ?? '')) !== '';
            $messageAt = $hasMessageActivity && filled($item['sort_at'] ?? null)
                ? Carbon::parse((string) $item['sort_at'])
                : null;
            $callIsLatest = $messageAt === null || $callAt->greaterThanOrEqualTo($messageAt);

            if (! $callIsLatest) {
                return $item;
            }

            $activityLabel = $session->inboxActivityLabel();
            $item['channel'] = CommunicationsSurfaceChannel::Phone->value;
            $item['channel_label'] = 'Call';
            $item['snippet'] = $activityLabel;
            $item['sort_at'] = $callAt->toIso8601String();
            $item['age_label'] = $callAt->diffForHumans(short: true);
            $item['call_status'] = $session->status->value;
            if (($item['reason'] ?? '') === '' || in_array((string) $item['reason'], ['Open', 'Needs attention'], true)) {
                $item['reason'] = $activityLabel;
            }

            return $item;
        }, $listItems);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function itemMatchesChannelFilter(array $item, CommunicationsSurfaceChannel $channelFilter): bool
    {
        if ($channelFilter === CommunicationsSurfaceChannel::All) {
            return true;
        }

        if (($item['channel'] ?? null) === $channelFilter->value) {
            return true;
        }

        // Grouped customer discussions match when any sibling endpoint uses the filter channel.
        $groupChannels = $item['channels'] ?? null;
        if (is_array($groupChannels) && in_array($channelFilter->value, $groupChannels, true)) {
            return true;
        }

        // Explicit call rows (live interrupt / unmatched) always belong under Calls & VM.
        return $channelFilter === CommunicationsSurfaceChannel::Phone
            && ($item['kind'] ?? '') === 'call';
    }

    private function cheapConversationQueueItem(
        Conversation $conversation,
        ?Lead $lead,
        string $filter,
        bool $resolved = false,
    ): array {
        /** @var ConversationMessage|null $latest */
        $latest = $conversation->messages->first();
        $key = 'conversation:'.$conversation->id;
        $ownerName = $conversation->owner?->name;
        $turn = $resolved
            ? 'customer'
            : ($conversation->waiting_on === ConversationWaitingOn::Shop ? 'shop' : 'customer');
        $normalizedPhone = $conversation->smsPhone()
            ?? ($conversation->contact_surface === ConversationContactSurface::Phone
                ? PhoneNumber::normalize((string) $conversation->contact_address)
                : null);
        $phone = $normalizedPhone !== null
            ? (PhoneNumber::display($normalizedPhone) ?? $normalizedPhone)
            : null;
        $headline = $phone ?: ((string) $conversation->contact_address !== '' ? (string) $conversation->contact_address : 'Unmatched');
        $originLabel = $lead instanceof Lead ? $lead->source->opportunityLabel() : null;
        // Inbox sort tracks communication activity only (Stage 1 clock when present).
        $activityAt = $conversation->last_communication_at ?? $latest?->occurred_at;
        $ageAt = $activityAt ?? $conversation->created_at;

        return [
            'key' => $key,
            'kind' => 'conversation',
            'headline' => $headline,
            'subtitle' => $phone ?? '',
            'phone' => $phone,
            'shop_hint' => null,
            'snippet' => $this->queueSnippet($latest),
            'channel_label' => $originLabel ?? $this->queueChannelLabel($latest),
            'channel' => CommunicationsSurfaceChannel::forMessage($latest)?->value
                ?? ($conversation->contact_surface === ConversationContactSurface::Email
                    ? CommunicationsSurfaceChannel::Email->value
                    : null),
            'origin_label' => $originLabel,
            'reason' => $resolved ? 'Resolved' : ($conversation->waiting_on?->label() ?? 'Open'),
            'turn' => $turn,
            'needs_attention' => ! $resolved && $turn === 'shop',
            'age_label' => $ageAt?->diffForHumans(short: true) ?? '',
            'pressure_score' => null,
            'assigned_label' => filled($ownerName) ? (string) $ownerName : null,
            'customer_id' => $conversation->customer_id !== null ? (int) $conversation->customer_id : null,
            'normalized_phone' => $normalizedPhone,
            'select_url' => route('operations.communications.inbox', $this->selectionQuery($key, filter: $filter)),
            'sort_at' => $activityAt?->toIso8601String() ?? '',
        ];
    }

    /**
     * The row's channel icon and word, and whether it is a call ringing or in progress (shown as urgent).
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function withChannelPresentation(array $item): array
    {
        $channel = CommunicationsSurfaceChannel::tryFrom((string) ($item['channel'] ?? ''));
        $item['channel_icon'] = $channel?->icon();
        $item['channel_text'] = $channel === null
            ? null
            : (in_array(($item['channel_label'] ?? ''), ['MMS', 'Call'], true) ? (string) $item['channel_label'] : $channel->label());
        $item['live_call'] = ($item['kind'] ?? '') === 'call'
            && in_array($item['call_status'] ?? '', [CallSessionStatus::Ringing->value, CallSessionStatus::Answered->value], true);

        return $item;
    }

    private function queueSnippet(?ConversationMessage $latest): string
    {
        if ($latest === null) {
            return '';
        }

        $body = trim((string) $latest->body);
        if ($body === '' || $body === '(attachment)') {
            $attachments = $latest->relationLoaded('attachments') ? $latest->attachments : collect();
            $body = match (true) {
                $attachments->isEmpty() => '',
                $attachments->count() > 1 => $attachments->count().' attachments',
                default => 'Attachment',
            };
        }

        return Str::limit($body, 140);
    }

    private function queueChannelLabel(?ConversationMessage $latest): string
    {
        if ($latest === null) {
            return 'Message';
        }

        if ($latest->channel === OperationalCommunicationChannel::Sms
            && $latest->relationLoaded('attachments')
            && $latest->attachments->isNotEmpty()) {
            return 'MMS';
        }

        return $latest->channel?->label() ?? 'Message';
    }

    private function emailComposerSubject(?Conversation $conversation): ?string
    {
        if (! $conversation instanceof Conversation) {
            return null;
        }

        $subject = trim((string) (ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('channel', OperationalCommunicationChannel::Email)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first()?->metadata['subject'] ?? ''));

        if ($subject === '') {
            return null;
        }

        return preg_match('/^re:/i', $subject) === 1 ? $subject : 'Re: '.$subject;
    }

    private function emailComposerCc(?Conversation $conversation): string
    {
        if (! $conversation instanceof Conversation) {
            return '';
        }

        $latest = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('channel', OperationalCommunicationChannel::Email)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->first();
        if (! $latest instanceof ConversationMessage || $latest->direction !== OperationalCommunicationDirection::Inbound) {
            return '';
        }

        $shop = [];
        try {
            $from = app(\App\Ark\Installation\Mail\InstallationMailConfiguration::class)->activeResolved()['from_address'] ?? null;
            if (is_string($from) && $from !== '') {
                $shop[] = strtolower($from);
            }
        } catch (\Throwable) {
        }

        $addresses = [];
        foreach (array_merge(
            is_array($latest->metadata['to'] ?? null) ? $latest->metadata['to'] : [],
            is_array($latest->metadata['cc'] ?? null) ? $latest->metadata['cc'] : [],
        ) as $address) {
            $email = strtolower(trim((string) $address));
            if ($email === '' || in_array($email, $shop, true) || in_array($email, $addresses, true)) {
                continue;
            }
            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }
            $addresses[] = $email;
        }

        $primary = strtolower(trim((string) $conversation->contact_address));
        $addresses = array_values(array_filter($addresses, fn (string $email): bool => $email !== $primary));

        return implode(', ', $addresses);
    }

    /**
     * Lightweight poll stamp - aggregates only, never list presenters or timelines.
     */
    /**
     * Compound poll stamp: listHash.threadHash.
     * Background sync can refresh the left rail alone when only listHash moves.
     */
    public function pollSignature(
        string $filter,
        ?int $conversationId = null,
        ?int $leadId = null,
        ?int $callSessionId = null,
    ): string {
        // Never request-memoize poll stamps — they exist to observe mutations in this
        // unit of work (and tests that mutate then re-read). Duplicate reads in one
        // poll HTTP request are cheap aggregate queries.
        return $this->listPollStamp($filter).'.'.$this->threadPollStamp($conversationId, $leadId, $callSessionId);
    }

    /**
     * Shop-wide inbox list stamp — any new message/call in the tenant moves this.
     */
    public function listPollStamp(string $filter): string
    {
        // One grouped scan covers Open/Archived/Spam membership for poll invalidation.
        $statusRows = Conversation::query()
            ->selectRaw('status, count(*) as aggregate_count, max(updated_at) as latest_updated_at')
            ->whereIn('status', [
                ConversationStatus::Open->value,
                ConversationStatus::Archived->value,
                ConversationStatus::Spam->value,
            ])
            ->groupBy('status')
            ->get()
            ->keyBy(function ($row): string {
                $status = $row->status;

                return $status instanceof ConversationStatus ? $status->value : (string) $status;
            });

        $open = $statusRows->get(ConversationStatus::Open->value);
        $archived = $statusRows->get(ConversationStatus::Archived->value);
        $spam = $statusRows->get(ConversationStatus::Spam->value);

        $pinStamp = '0';
        if (SchemaPresence::hasTable('conversation_pins')) {
            $pin = ConversationPin::query()
                ->selectRaw('count(*) as aggregate_count, max(updated_at) as latest_updated_at')
                ->first();
            $pinStamp = (string) ($pin?->aggregate_count ?? 0).'|'.(string) ($pin?->latest_updated_at ?? '');
        }

        $parts = [
            $filter,
            (string) ($open?->aggregate_count ?? 0),
            (string) ($open?->latest_updated_at ?? ''),
            (string) ($archived?->aggregate_count ?? 0),
            (string) ($spam?->aggregate_count ?? 0),
            SchemaPresence::hasTable('conversation_messages')
                ? (string) (ConversationMessage::query()->max('id') ?? 0)
                : '0',
            ...(SchemaPresence::hasTable('call_sessions')
                ? (static function (): array {
                    $row = CallSession::query()
                        ->selectRaw('max(id) as max_id, max(updated_at) as max_updated_at')
                        ->first();

                    return [
                        (string) ($row?->max_id ?? 0),
                        (string) ($row?->max_updated_at ?? ''),
                    ];
                })()
                : ['0', '']),
            // Shop/personal pin changes must invalidate list polls for other advisors.
            $pinStamp,
            $this->signals->signature(null),
        ];

        return md5(implode('|', $parts));
    }

    /**
     * Selected conversation/call/lead stamp — unchanged means the open thread can stay.
     */
    public function threadPollStamp(
        ?int $conversationId = null,
        ?int $leadId = null,
        ?int $callSessionId = null,
    ): string {
        $parts = [
            (string) ($conversationId ?? 0),
            (string) ($leadId ?? 0),
            (string) ($callSessionId ?? 0),
        ];

        if ($conversationId !== null && $conversationId > 0) {
            $parts[] = (string) (Conversation::query()->whereKey($conversationId)->value('updated_at') ?? '');
            $parts[] = SchemaPresence::hasTable('conversation_messages')
                ? (string) (ConversationMessage::query()->where('conversation_id', $conversationId)->max('id') ?? 0)
                : '0';
            $parts[] = $this->collaborationSignature($conversationId);
        }

        if ($callSessionId !== null && $callSessionId > 0) {
            $session = CallSession::query()->select(['id', 'status', 'updated_at', 'worked_at', 'answered_at'])->find($callSessionId);
            $parts[] = (string) ($session?->status?->value ?? '');
            $parts[] = (string) ($session?->updated_at ?? '');
            $parts[] = (string) ($session?->worked_at ?? '');
            $parts[] = (string) ($session?->answered_at ?? '');
        }

        if ($leadId !== null && $leadId > 0 && SchemaPresence::hasTable('leads')) {
            $parts[] = (string) (Lead::query()->whereKey($leadId)->value('updated_at') ?? '');
        }

        $parts[] = $this->signals->signature($conversationId);

        return md5(implode('|', $parts));
    }

    /**
     * True when an incoming compound signature's thread half still matches.
     */
    public function threadStampUnchanged(string $incomingSignature, string $currentSignature): bool
    {
        if ($incomingSignature === '' || ! str_contains($incomingSignature, '.') || ! str_contains($currentSignature, '.')) {
            return false;
        }

        $incomingThread = substr($incomingSignature, strrpos($incomingSignature, '.') + 1);
        $currentThread = substr($currentSignature, strrpos($currentSignature, '.') + 1);

        return $incomingThread !== '' && hash_equals($currentThread, $incomingThread);
    }

    /**
     * Broadcast events, besides Core's own, that refresh an open workspace.
     *
     * @return list<string>
     */
    public function liveEvents(): array
    {
        return $this->signals->liveEvents();
    }

    /**
     * @return array{
     *     section: string,
     *     list_items: list<array<string, mixed>>,
     *     list_count: int,
     *     selected: array<string, mixed>|null,
     *     thread: array<string, mixed>|null,
     *     context: array<string, mixed>|null,
     *     turn_filter: null,
     *     turn_counts: array{shop: int, customer: int, all: int},
     * }
     */
    private function hidesAutomatedConfirmation(string $lane, Conversation $conversation): bool
    {
        if (! in_array($lane, ['needs', 'waiting'], true)) {
            return false;
        }

        return $this->confirmationAudit->suppressFromShopTurn($conversation);
    }

    /**
     * A contacted, lost, or spam website request is not shop-turn pressure by itself.
     * A later customer message on the same conversation still belongs in the lane.
     */
    private function hidesHandledWebsiteLead(string $lane, Conversation $conversation): bool
    {
        if (! in_array($lane, ['needs', 'waiting'], true) || ! SchemaPresence::hasTable('leads')) {
            return false;
        }

        $leads = Lead::query()
            ->where('conversation_id', $conversation->id)
            ->where('source', \App\Ark\Operations\Leads\LeadSource::Website)
            ->get();
        if ($leads->isEmpty()) {
            return false;
        }

        $handled = $leads->every(function (Lead $lead): bool {
            return $lead->first_contacted_at !== null
                || in_array($lead->state, [
                    \App\Ark\Operations\Leads\LeadState::Spam,
                    \App\Ark\Operations\Leads\LeadState::Lost,
                    \App\Ark\Operations\Leads\LeadState::Converted,
                ], true);
        });
        if (! $handled) {
            return false;
        }

        $conversation->unsetRelation('messages');
        $conversation->load('messages');

        return $conversation->messages->every(
            fn ($message): bool => ($message->metadata['website_lead'] ?? false) === true,
        );
    }

    private function emptySection(string $section): array
    {
        return [
            'section' => $section,
            'list_items' => [],
            'list_count' => 0,
            'selected' => null,
            'thread' => null,
            'context' => null,
            'poll_signature' => '',
            'list_filter' => 'all',
            'filter_counts' => ['all' => 0, 'needs' => 0, 'waiting' => 0, 'resolved' => 0, 'archived' => 0, 'spam' => 0],
            'turn_filter' => null,
            'turn_counts' => ['shop' => 0, 'customer' => 0, 'all' => 0],
        ];
    }
}
