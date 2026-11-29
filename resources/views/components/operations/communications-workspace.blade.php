@props([
    'section',
    'listItems' => [],
    'listCount' => 0,
    'selected' => null,
    'thread' => null,
    'context' => null,
    'listTitle' => 'Queue',
    'listDescription' => null,
    'filters' => null,
    'paginator' => null,
    'turnFilter' => null,
    'turnCounts' => null,
    'listFilter' => null,
    'filterCounts' => null,
    'ownerFilter' => 'everyone',
    'ownerCounts' => null,
    'listShown' => null,
    'listTotal' => null,
    'listTruncated' => false,
    'listNext' => null,
    'listMatched' => null,
    'listMatchedIncomplete' => false,
    'pollSignature' => null,
    'liveEvents' => [],
    'platformBacked' => false,
    'channelOptions' => null,
])

@php
    $isInbox = $section === 'inbox';
    $isInvolved = $section === 'involved';
    $unreadStaffNotices = auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::CommunicationsCollaborate->value)
        ? app(\App\Ark\Operations\Conversations\StaffNotifier::class)->unreadCount(auth()->user())
        : null;
    $threadOpen = request()->filled('conversation')
        || request()->filled('lead')
        || request()->filled('call')
        || request()->filled('platform_conversation');
@endphp

<div
    class="d-flex flex-column flex-fill ark-split"
    data-comms-workspace
    x-data="{ threadOpen: {{ $threadOpen ? 'true' : 'false' }}, contextOpen: false }"
    :class="{ 'ark-comms-thread-open': threadOpen || contextOpen }"
>
    <x-tabler.page
        layout="split"
        :title="$isInbox ? 'Inbox' : ($isInvolved ? 'Involved' : 'Communications')"
        :title-id="$isInbox ? null : 'ops-comms-workspace'"
        :title-count="$isInbox ? null : $listCount"
        :subtitle="$isInbox ? null : $listDescription"
        actions-label="Communications commands"
    >
        @if ($isInvolved)
            <x-slot:actions>
                <x-tabler.page-action
                    :href="route('operations.staff-notifications.index')"
                    icon="bell"
                    :label="'Notifications'.($unreadStaffNotices ? ' ('.$unreadStaffNotices.')' : '')"
                    data-staff-notifications-link
                />
            </x-slot:actions>
        @elseif ($isInbox)
            <x-slot:actions>
                @if ($unreadStaffNotices !== null)
                    <x-tabler.page-action
                        :href="route('operations.staff-notifications.index')"
                        icon="bell"
                        :label="'Notifications'.($unreadStaffNotices ? ' ('.$unreadStaffNotices.')' : '')"
                        data-staff-notifications-link
                    />
                @endif
                <x-tabler.page-action icon="search" label="Search conversations" data-ops-global-search-open />
                <x-tabler.page-action
                    :href="route('operations.communications.compose.create')"
                    icon="message"
                    label="Compose"
                />
                @if (\Illuminate\Support\Facades\Route::has('saas.communication-controls.index')
                    && (bool) config('saas.communication_controls.enabled', false)
                    && auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::SettingsManage->value))
                    <x-tabler.page-action
                        :href="route('saas.communication-controls.index')"
                        icon="settings"
                        label="Communication Controls"
                    />
                @endif
            </x-slot:actions>
        @endif

        {{ $slot }}

        @include('operations.communications.workspace.partials.section-nav', [
            'section' => $section,
            'listFilter' => $listFilter,
            'filterCounts' => $filterCounts,
            'ownerFilter' => $ownerFilter,
            'turnFilter' => $turnFilter,
            'turnCounts' => $turnCounts,
            'channelOptions' => $channelOptions,
            'listMatched' => $listMatched ?? $listCount,
            'listMatchedIncomplete' => $listMatchedIncomplete,
            'listCount' => $listCount,
            'listShown' => $listShown,
        ])

        <div
            id="ops-comms-workspace-live"
            class="row g-2 g-lg-3"
            data-fragment-url="{{ route($isInvolved ? 'operations.communications.involved.fragment' : 'operations.communications.workspace.fragment', array_merge(request()->query(), ['section' => $section])) }}"
            data-poll-signature="{{ $pollSignature ?? '' }}"
            data-live-events="{{ json_encode(array_values($liveEvents)) }}"
            data-section="{{ $section }}"
        >
            <aside
                id="ops-comms-workspace-list"
                class="col-12 col-lg-4 col-xl-3 flex-column"
                :class="threadOpen ? 'd-none d-lg-flex' : 'd-flex'"
                aria-label="{{ $listTitle }}"
            >
                <div class="card flex-fill overflow-hidden">
                    @if (is_array($filters))
                        @include('operations.communications.workspace.partials.history-filters', ['filters' => $filters])
                    @endif
                    <div id="ops-comms-workspace-list-body" class="d-flex flex-column flex-fill overflow-hidden">
                        @include('operations.communications.workspace.partials.list-panel', [
                            'title' => $listTitle,
                            'count' => $listCount,
                            'items' => $listItems,
                            'selected' => $selected,
                            'listFilter' => $listFilter,
                            'filterCounts' => $filterCounts,
                            'ownerFilter' => $ownerFilter,
                            'ownerCounts' => $ownerCounts,
                            'listShown' => $listShown,
                            'listTotal' => $listTotal,
                            'listTruncated' => $listTruncated,
                            'listNext' => $listNext,
                            'section' => $section,
                            'platformBacked' => $platformBacked,
                            'channelOptions' => $channelOptions,
                        ])
                    </div>
                    @if ($paginator !== null && $paginator->hasPages())
                        <div class="card-footer py-2 d-flex justify-content-center">
                            {{ $paginator->withQueryString()->links('pagination::simple-bootstrap-5') }}
                        </div>
                    @endif
                </div>
            </aside>

            <section
                id="ops-comms-workspace-thread"
                class="col-12 col-lg flex-column"
                :class="! threadOpen ? 'd-none d-lg-flex' : (contextOpen ? 'd-none d-xl-flex' : 'd-flex')"
                aria-label="Conversation"
            >
                @include('operations.communications.workspace.partials.thread-panel', [
                    'thread' => $thread,
                    'selected' => $selected,
                    'section' => $section,
                    'listFilter' => $listFilter,
                    'ownerFilter' => $ownerFilter,
                ])
            </section>

            <aside
                id="ops-comms-workspace-context"
                class="col-12 col-lg col-xl-3 flex-column"
                :class="contextOpen ? 'd-flex' : 'd-none d-xl-flex'"
                aria-label="Customer and work"
            >
                @if ($isInvolved)
                    @include('operations.communications.workspace.partials.involved-context-panel', ['context' => $context])
                @else
                    @include('operations.communications.workspace.partials.context-panel', [
                        'context' => $context,
                        'selected' => $selected,
                        'section' => $section,
                    ])
                @endif
            </aside>
        </div>
    </x-tabler.page>
</div>

@if ($unreadStaffNotices !== null)
    <script>
        (() => {
            const url = @json(route('operations.staff-notifications.unread-count'));
            let inflight = false;
            const apply = (count) => {
                const label = count > 0 ? `Notifications (${count})` : 'Notifications';
                document.querySelectorAll('[data-staff-notifications-link]').forEach((link) => {
                    link.setAttribute('aria-label', label);
                    const text = link.querySelector('.ark-page-action__label');
                    if (text) text.textContent = label;
                });
            };
            const poll = async () => {
                if (inflight || document.hidden) return;
                inflight = true;
                try {
                    const response = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (response.ok) apply(Number((await response.json()).count ?? 0));
                } catch (error) {
                    // Quiet: the next tick retries.
                } finally {
                    inflight = false;
                }
            };
            window.setInterval(poll, 25000);
        })();
    </script>
@endif

