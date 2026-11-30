<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Platform\Communications\ManagedCommunicationsGate;
use App\Ark\Platform\Communications\PlatformCommunicationsInboxProjection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class CommunicationsWorkspaceFragmentController
{
    public function __invoke(
        Request $request,
        CommunicationsWorkspaceProjection $projection,
    ): JsonResponse {
        $section = $request->string('section', 'inbox')->toString();
        if ($section === 'attention') {
            $section = 'inbox';
        }

        $access = app(ConversationCollaborationAccess::class);

        if (! $access->hasFullInbox($request->user())) {
            // Collaboration-only staff poll the Involved Inbox and nothing else.
            abort_unless($section === 'involved', 403);
        }

        if ($section === 'involved') {
            return $this->involvedPayload($request, $projection, $access);
        }

        $incomingSignature = $request->string('signature')->toString();

        if ($section === 'inbox' && ManagedCommunicationsGate::platformInbox()) {
            $filter = $request->string('filter')->toString();
            if ($filter === '') {
                $filter = 'all';
            }

            $workspace = app(PlatformCommunicationsInboxProjection::class)->inbox(
                $request->user(),
                $request->string('platform_conversation')->toString() ?: null,
                $filter,
                $request->string('owner')->toString() ?: 'everyone',
                $request->integer('conversation') ?: null,
                $request->integer('lead') ?: null,
            );
            $pollSignature = (string) ($workspace['poll_signature'] ?? '');

            if ($incomingSignature !== '' && $pollSignature !== '' && hash_equals($pollSignature, $incomingSignature)) {
                return response()->json([
                    'signature' => $pollSignature,
                    'unchanged' => true,
                ]);
            }

            return $this->workspacePayload($workspace, $section, (string) ($workspace['list_filter'] ?? $filter));
        }

        $filter = $request->string('filter')->toString();
        $turn = $request->string('turn')->toString();

        if ($filter === '' && $turn !== '') {
            $filter = match ($turn) {
                'shop' => 'needs',
                'customer' => 'waiting',
                default => 'all',
            };
        }

        if ($filter === '') {
            $filter = 'all';
        }

        $conversationId = $request->integer('conversation') ?: null;
        $leadId = $request->integer('lead') ?: null;
        $callSessionId = $request->integer('call') ?: null;

        if ($conversationId !== null && $request->filled('older_before')) {
            $older = $projection->olderConversationEvents($conversationId, [
                'before' => $request->string('older_before')->limit(40, '')->toString(),
                'key' => $request->string('older_key')->limit(120, '')->toString(),
            ], max(0, $request->integer('loaded')));
            abort_if($older === null, 404);

            return response()->json([
                'older_html' => view('operations.communications.workspace.partials.thread-events', [
                    'events' => $older['events'],
                    'eventDeliveries' => $older['event_deliveries'],
                    'eventNotes' => $older['event_notes'],
                    'eventKeys' => $older['event_keys'],
                ])->render(),
                'older' => $older['older'],
                'count' => count($older['events']),
            ]);
        }

        // Infinite scroll: only newly requested Inbox rows (after the last visible key).
        // Keeps selection/thread/context untouched and avoids shipping previously loaded HTML.
        if ($section === 'inbox' && $request->boolean('list_append')) {
            $afterKey = $request->string('after')->limit(160, '')->toString();
            abort_if($afterKey === '', 422);

            $workspace = $projection->inbox(
                $request->user(),
                $conversationId,
                $leadId,
                $callSessionId,
                $turn !== '' ? $turn : null,
                $this->previousLastSeenAt($request),
                $filter,
                $request->string('owner')->toString() ?: 'everyone',
                $request->integer('shown') ?: null,
                $request->string('channel')->toString() ?: null,
                includeSelectionDetails: false,
            );

            $appended = $projection->listItemsAfter($workspace['list_items'] ?? [], $afterKey);
            $listNext = $workspace['list_next'] ?? null;
            $listTruncated = (bool) ($workspace['list_truncated'] ?? false);
            $selection = array_filter([
                'filter' => $workspace['list_filter'] ?? $filter,
                'owner' => $workspace['owner_filter'] ?? 'everyone',
                'conversation' => $conversationId,
                'lead' => $leadId,
                'call' => $callSessionId,
                'channel' => $request->string('channel')->toString() ?: null,
            ], fn ($value) => $value !== null && $value !== '');

            $rowsHtml = '';
            foreach ($appended as $item) {
                $rowsHtml .= view('operations.communications.workspace.partials.list-row', [
                    'item' => $item,
                    'isSelected' => false,
                    'listFilter' => (string) ($workspace['list_filter'] ?? $filter),
                ])->render();
            }

            $moreHtml = null;
            if ($listTruncated && filled($listNext) && (int) $listNext > (int) ($workspace['list_shown'] ?? 0)) {
                $moreHtml = view('operations.communications.workspace.partials.list-more', [
                    'selection' => $selection,
                    'ownerFilter' => $workspace['owner_filter'] ?? 'everyone',
                    'listNext' => (int) $listNext,
                    'listShown' => (int) ($workspace['list_shown'] ?? count($workspace['list_items'] ?? [])),
                    'listTotal' => $workspace['list_total'] ?? null,
                ])->render();
            }

            return response()->json([
                'signature' => (string) ($workspace['poll_signature'] ?? ''),
                'unchanged' => false,
                'list_append' => true,
                'rows' => $rowsHtml,
                'more' => $moreHtml,
                'count' => count($appended),
                'list_count' => (int) ($workspace['list_count'] ?? 0),
                'list_shown' => (int) ($workspace['list_shown'] ?? 0),
                'list_next' => $listNext,
                'list_total' => $workspace['list_total'] ?? null,
                'after' => $afterKey,
            ]);
        }

        // Conversation click: selected panels only. Never rebuild the Inbox list.
        // panels=thread|context|thread,context (default both) so the composer can paint
        // before the customer sidebar finishes.
        if ($section === 'inbox' && $request->boolean('selection_only')) {
            $panels = strtolower($request->string('panels')->toString());
            $includeThread = $panels === '' || str_contains($panels, 'thread');
            $includeContext = $panels === '' || str_contains($panels, 'context');

            $workspace = $projection->selectionPanels(
                $request->user(),
                $conversationId,
                $leadId,
                $callSessionId,
                $filter,
                $request->string('owner')->toString() ?: 'everyone',
                $includeThread,
                $includeContext,
            );

            return $this->workspacePayload(
                $workspace,
                $section,
                (string) ($workspace['list_filter'] ?? $filter),
                includeSelectionPanels: true,
                includeListPanels: false,
                includeThread: $includeThread,
                includeContext: $includeContext,
            );
        }

        $includeSelectionDetails = true;

        if ($section === 'inbox') {
            $pollSignature = $projection->pollSignature($filter, $conversationId, $leadId, $callSessionId);

            if ($incomingSignature !== '' && hash_equals($pollSignature, $incomingSignature)) {
                return response()->json([
                    'signature' => $pollSignature,
                    'unchanged' => true,
                ]);
            }

            // Another conversation changed shop-wide: refresh the list, keep the open thread.
            if ($incomingSignature !== ''
                && $projection->threadStampUnchanged($incomingSignature, $pollSignature)) {
                $includeSelectionDetails = false;
            }
        }

        $workspace = match ($section) {
            'inbox' => $projection->inbox(
                $request->user(),
                $conversationId,
                $leadId,
                $callSessionId,
                $turn !== '' ? $turn : null,
                $this->previousLastSeenAt($request),
                $filter,
                $request->string('owner')->toString() ?: 'everyone',
                $request->integer('shown') ?: null,
                $request->string('channel')->toString() ?: null,
                $includeSelectionDetails,
            ),
            'history' => $projection->history(
                $request,
                $request->integer('conversation') ?: null,
                $request->integer('call') ?: null,
            ),
            default => abort(404),
        };

        return $this->workspacePayload(
            $workspace,
            $section,
            (string) ($workspace['list_filter'] ?? $filter),
            includeSelectionPanels: $includeSelectionDetails || $section !== 'inbox',
        );
    }

    private function involvedPayload(
        Request $request,
        CommunicationsWorkspaceProjection $projection,
        ConversationCollaborationAccess $access,
    ): JsonResponse {
        $conversationId = $request->integer('conversation') ?: null;

        if ($conversationId !== null && $request->filled('older_before')) {
            $conversation = Conversation::query()->find($conversationId);
            abort_if($conversation === null, 404);
            abort_unless($access->canViewConversation($request->user(), $conversation), 403);
        }

        $incomingSignature = $request->string('signature')->toString();
        $pollSignature = $projection->involvedPollSignature(
            $access->involvedConversationIds($request->user()),
            $conversationId,
        );

        if ($incomingSignature !== '' && ! $request->filled('older_before') && hash_equals($pollSignature, $incomingSignature)) {
            return response()->json(['signature' => $pollSignature, 'unchanged' => true]);
        }

        if ($request->filled('older_before')) {
            $older = $projection->olderConversationEvents($conversationId, [
                'before' => $request->string('older_before')->limit(40, '')->toString(),
                'key' => $request->string('older_key')->limit(120, '')->toString(),
            ], max(0, $request->integer('loaded')));
            abort_if($older === null, 404);

            return response()->json([
                'older_html' => view('operations.communications.workspace.partials.thread-events', [
                    'events' => $older['events'],
                    'eventDeliveries' => $older['event_deliveries'],
                    'eventNotes' => $older['event_notes'],
                    'eventKeys' => $older['event_keys'],
                ])->render(),
                'older' => $older['older'],
                'count' => count($older['events']),
            ]);
        }

        $workspace = $projection->involved($request->user(), $conversationId, $request->integer('shown') ?: null);

        return $this->workspacePayload($workspace, 'involved', 'all');
    }

    /**
     * @param  array<string, mixed>  $workspace
     */
    private function workspacePayload(
        array $workspace,
        string $section,
        string $listFilter,
        bool $includeSelectionPanels = true,
        bool $includeListPanels = true,
        bool $includeThread = true,
        bool $includeContext = true,
    ): JsonResponse {
        $listTitle = match (true) {
            $section === 'history' => 'History',
            $section === 'involved' => 'Involved',
            $listFilter === 'waiting' => 'Waiting',
            $listFilter === 'resolved' => 'Resolved',
            $listFilter === 'all' => 'Inbox',
            default => 'Needs attention',
        };

        $payload = [
            'signature' => (string) ($workspace['poll_signature'] ?? $this->signature($workspace)),
            'unchanged' => false,
            'list_count' => (int) ($workspace['list_count'] ?? 0),
        ];

        if ($includeListPanels) {
            $payload['nav'] = view('operations.communications.workspace.partials.section-nav', [
                'section' => $section,
                'listFilter' => $listFilter,
                'filterCounts' => $workspace['filter_counts'] ?? null,
                'ownerFilter' => $workspace['owner_filter'] ?? 'everyone',
                'turnFilter' => $workspace['turn_filter'] ?? null,
                'turnCounts' => $workspace['turn_counts'] ?? null,
                'channelOptions' => $workspace['channel_options'] ?? null,
                'listMatched' => $workspace['list_matched'] ?? $workspace['list_count'] ?? null,
                'listMatchedIncomplete' => (bool) ($workspace['list_matched_incomplete'] ?? false),
                'listCount' => $workspace['list_count'] ?? null,
                'listShown' => $workspace['list_shown'] ?? null,
            ])->render();
            $payload['list'] = view('operations.communications.workspace.partials.list-panel', [
                'title' => $listTitle,
                'count' => $workspace['list_count'],
                'items' => $workspace['list_items'],
                'selected' => $workspace['selected'],
                'listFilter' => $listFilter,
                'filterCounts' => $workspace['filter_counts'] ?? null,
                'ownerFilter' => $workspace['owner_filter'] ?? 'everyone',
                'ownerCounts' => $workspace['owner_counts'] ?? null,
                'listShown' => $workspace['list_shown'] ?? null,
                'listTotal' => $workspace['list_total'] ?? null,
                'listTruncated' => $workspace['list_truncated'] ?? false,
                'listNext' => $workspace['list_next'] ?? null,
                'listMatched' => $workspace['list_matched'] ?? $workspace['list_count'] ?? null,
                'listMatchedIncomplete' => (bool) ($workspace['list_matched_incomplete'] ?? false),
                'turnFilter' => $workspace['turn_filter'] ?? null,
                'turnCounts' => $workspace['turn_counts'] ?? null,
                'section' => $section,
                'platformBacked' => (bool) ($workspace['platform_backed'] ?? false),
                'channelOptions' => $workspace['channel_options'] ?? null,
            ])->render();
        }

        if (! $includeSelectionPanels) {
            return response()->json($payload);
        }

        if ($includeThread) {
            $payload['thread'] = view('operations.communications.workspace.partials.thread-panel', [
                'thread' => $workspace['thread'],
                'selected' => $workspace['selected'],
                'section' => $section,
                'listFilter' => $workspace['list_filter'] ?? $listFilter,
                'ownerFilter' => $workspace['owner_filter'] ?? 'everyone',
            ])->render();
        }

        if ($includeContext) {
            $payload['context'] = $section === 'involved'
                ? view('operations.communications.workspace.partials.involved-context-panel', [
                    'context' => $workspace['context'],
                ])->render()
                : view('operations.communications.workspace.partials.context-panel', [
                    'context' => $workspace['context'],
                    'selected' => $workspace['selected'],
                    'section' => $section,
                    'nextActions' => $workspace['thread']['identity']['actions']
                        ?? $workspace['selected']['actions']
                        ?? [],
                ])->render();
        }

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $workspace
     */
    private function signature(array $workspace): string
    {
        $parts = [
            (string) ($workspace['list_count'] ?? 0),
            (string) ($workspace['list_filter'] ?? ''),
        ];

        foreach ($workspace['list_items'] ?? [] as $item) {
            $parts[] = implode(':', [
                (string) ($item['key'] ?? ''),
                (string) ($item['headline'] ?? ''),
                (string) ($item['phone'] ?? $item['subtitle'] ?? ''),
                (string) ($item['reason'] ?? ''),
                (string) ($item['shop_hint'] ?? ''),
                (string) ($item['assigned_label'] ?? ''),
            ]);
        }

        $thread = is_array($workspace['thread'] ?? null) ? $workspace['thread'] : [];
        $identity = is_array($thread['identity'] ?? null) ? $thread['identity'] : [];
        $parts[] = implode(':', [
            (string) ($identity['name'] ?? $thread['title'] ?? ''),
            (string) ($identity['phone'] ?? ''),
            (string) ($identity['email'] ?? ''),
            (string) ($identity['ro_status'] ?? $thread['status_label'] ?? ''),
            (string) ($thread['assignment_label'] ?? ''),
            (string) count($thread['events'] ?? []),
        ]);

        $context = is_array($workspace['context'] ?? null) ? $workspace['context'] : [];
        $parts[] = json_encode([
            'fields' => $context['fields'] ?? [],
            'link_status' => $context['link_status'] ?? null,
            'primary_ro' => $context['primary_ro'] ?? null,
        ]);

        return md5(implode('|', $parts));
    }

    private function previousLastSeenAt(Request $request): ?Carbon
    {
        $previousLastSeen = $request->attributes->get('operations.previous_last_seen_at');

        if ($previousLastSeen instanceof Carbon) {
            return $previousLastSeen;
        }

        return is_string($previousLastSeen) ? Carbon::parse($previousLastSeen) : null;
    }
}
