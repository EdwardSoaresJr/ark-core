@php
    $user = auth()->user();
    $commsBadgeClass = match (true) {
        (bool) ($commsPressure['has_live_calls'] ?? false) => 'bg-red text-red-fg',
        ($commsNavSummary['since_last_shift_count'] ?? 0) > 0 => 'bg-orange text-orange-fg',
        default => 'bg-secondary-lt',
    };
    $topbarAvatarUser = $workstationPresence->currentOperator ?? $user;
    // These surfaces keep their established composition; they still receive the shared color tokens.
    $arkUiLayout = ! request()->routeIs('operations.index', 'operations.communications.*', 'operations.display*')
        && ! str_contains((string) $slot, 'class="ark-shop-dashboard"')
        && ! str_contains((string) $slot, 'data-comms-workspace');
@endphp

<div class="page" data-ark-foundation>
    <aside class="navbar navbar-vertical navbar-expand-lg d-print-none" data-bs-theme="dark" aria-label="Primary Operations">
        <div class="container-fluid">
            {{-- Mobile hamburger lives in the global top bar so placement stays consistent. --}}
            <div class="navbar-brand">
                <a href="{{ $staffFrontDoorUrl }}" class="ark-sidebar-brand">
                    {{-- Expanded rail: full wordmark. Folded rail: square mark (see tabler.css). --}}
                    <img
                        src="{{ \App\Support\Branding\Branding::logo('full_white') }}"
                        alt="{{ \App\Support\Branding\Branding::tabTitle() }}"
                        class="navbar-brand-image ark-sidebar-brand-full"
                        width="1432"
                        height="434"
                    >
                    <img
                        src="{{ \App\Support\Branding\Branding::sidebarIcon() }}"
                        alt=""
                        class="navbar-brand-image ark-sidebar-brand-mark"
                        width="1024"
                        height="1024"
                        aria-hidden="true"
                    >
                </a>
            </div>
            <div class="collapse navbar-collapse" id="ark-sidebar-menu">
                <ul class="navbar-nav pt-lg-3">
                    @stack('ark-sidebar-context')
                    @foreach ($navSections as $section)
                        @if ($section['label'] !== null)
                            <li class="nav-item">
                                {{-- Tabler fold CSS targets .nav-section-title (not .subheader). --}}
                                <div class="nav-section-title">{{ $section['label'] }}</div>
                            </li>
                        @endif
                        @foreach ($section['items'] as $item)
                            <li @class(['nav-item', 'active' => $item['active']])>
                                <a
                                    href="{{ $item['url'] }}"
                                    class="nav-link"
                                    @if ($item['active']) aria-current="page" @endif
                                    @if ($item['live_count'])
                                        data-ops-comms-nav-link
                                        data-ops-comms-nav-style="tabler"
                                        data-initial-count="{{ $commsNavCount }}"
                                    @endif
                                    @if (! empty($item['label']))
                                        title="{{ $item['label'] }}"
                                    @endif
                                >
                                    <span class="nav-link-icon">
                                        <x-tabler.icon :name="$item['icon']" />
                                    </span>
                                    <span class="nav-link-title">{{ $item['label'] }}</span>
                                    @if ($item['live_count'] && $commsNavCount > 0)
                                        <span class="badge {{ $commsBadgeClass }}" data-ops-comms-nav-count aria-label="{{ $commsNavCount }} need attention">{{ $commsNavCount }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        </div>
    </aside>

    <div class="page-wrapper" @if ($arkUiLayout) data-ark-ui @endif>
        {{-- Global chrome (left) → page context → global account cluster (right). Record actions stay in ark-page-context. --}}
        <header class="navbar navbar-expand d-print-none ark-topbar" data-ark-topbar>
            <div class="container-fluid gap-2 flex-nowrap">
                <div class="navbar-nav flex-row align-items-center gap-1 ark-topbar-global" data-ark-topbar-global>
                    <button
                        class="navbar-toggler ark-topbar-hamburger d-lg-none"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#ark-sidebar-menu"
                        aria-controls="ark-sidebar-menu"
                        aria-expanded="false"
                        aria-label="Toggle Navigation"
                    >
                        <span class="navbar-toggler-icon"></span>
                    </button>
                    <a href="{{ $staffFrontDoorUrl }}" class="ark-topbar-brand" aria-label="{{ \App\Support\Branding\Branding::tabTitle() }}">
                        <img
                            src="{{ \App\Support\Branding\Branding::logo('full_white') }}"
                            alt=""
                            class="ark-topbar-brand-image"
                            width="1432"
                            height="434"
                        >
                    </a>
                    <button
                        type="button"
                        class="btn btn-icon d-none d-lg-inline-flex"
                        data-bs-toggle="sidebar-folded"
                        aria-pressed="false"
                        aria-label="Collapse Sidebar"
                        title="Collapse Sidebar"
                    >
                        <x-tabler.icon name="layout-sidebar" />
                    </button>
                    @can(App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)
                        <button
                            type="button"
                            class="ark-topbar-search d-none d-lg-inline-flex"
                            data-ops-global-search-open
                            aria-label="Search customers, vehicles or repair orders"
                            title="Search (⌘K)"
                        >
                            <x-tabler.icon name="search" />
                            <span class="ark-topbar-search__full">Search customers, vehicles or ROs...</span>
                            <span class="ark-topbar-search__short" aria-hidden="true">Search</span>
                        </button>
                        <button
                            type="button"
                            class="btn btn-icon d-lg-none"
                            data-ops-global-search-open
                            aria-label="Search"
                            title="Search (⌘K)"
                        >
                            <x-tabler.icon name="search" />
                        </button>
                    @endcan
                </div>
                @stack('ark-page-context')
                <div class="navbar-nav flex-row align-items-center gap-2 ms-auto flex-shrink-0">
                    {{-- The Inbox sits with the header's own items on every staff page, Communications included. --}}
                    @if ($commsChannelTabs !== [])
                        @include('operations.communications.partials.channel-strip', [
                            'comms_channel_tabs' => $commsChannelTabs,
                            'variant' => 'tabler',
                            'urgent' => (bool) ($commsPressure['has_live_calls'] ?? false),
                        ])
                    @endif
                    <x-operations.workstation-presence :presence="$workstationPresence" ui="tabler" />
                    @include('components.operations.shell.tabler-user-menu', [
                        'menuUser' => $user,
                        'avatarUser' => $topbarAvatarUser,
                    ])
                </div>
            </div>
        </header>

        @include('components.operations.workspace-tabs', ['ui' => 'tabler'])

        @can(App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)
            @if ($commsAccountabilityEnabled && $commsNavCount > 0 && ! request()->routeIs('operations.index', 'operations.communications.attention', 'operations.communications.inbox', 'operations.communications.history', 'operations.communications.calls', 'operations.communications.internal', 'operations.communications.internal.channel'))
                <x-operations.comms-pressure-bar ui="tabler" :pressure="[
                    'count' => $commsNavCount,
                    'summary' => $commsNavSummary,
                    'attention_url' => $commsPressure['attention_url'],
                    'has_live_calls' => (bool) ($commsNavSummary['has_live_calls'] ?? false),
                ]" />
            @endif
        @endcan

        @if ($learnTrainingSnooze || session('learn_snoozed'))
            <div class="container-fluid pt-3">
                <div class="alert alert-info mb-0" role="status">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="flex-fill">
                            @if ($learnTrainingSnooze)
                                Required training snoozed until <strong>{{ $learnTrainingSnooze['snoozed_until_label'] }}</strong>.
                            @else
                                Training snoozed for {{ session('learn_snoozed.hours') }} hours - back at <strong>{{ session('learn_snoozed.until_label') }}</strong>.
                            @endif
                        </div>
                        <a href="{{ \App\Ark\Operations\Learn\ArkademyUrls::staffNavUrl() }}" class="alert-link">Resume Guides</a>
                        @if ($learnTrainingSnooze && ($canSnoozeTraining ?? false))
                            <form method="POST" action="{{ route('operations.learn.progress.snooze') }}">
                                @csrf
                                <button type="submit" class="btn btn-sm">
                                    Snooze {{ \App\Ark\Operations\Learn\LearnArkCurriculum::SNOOZE_HOURS }}H More
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <main>
            {{ $slot }}
        </main>
    </div>

    @if (($phoneBar ?? []) !== [])
        <nav class="ark-phone-bar d-print-none" aria-label="Phone" data-ark-phone-bar>
            @foreach ($phoneBar as $item)
                @if ($item['menu'])
                    <button
                        type="button"
                        class="ark-phone-bar__item{{ $item['active'] ? ' is-current' : '' }}"
                        data-bs-toggle="collapse"
                        data-bs-target="#ark-sidebar-menu"
                        aria-controls="ark-sidebar-menu"
                        aria-expanded="false"
                        @if ($item['active']) aria-current="page" @endif
                    >
                        <x-tabler.icon :name="$item['icon']" />
                        <span>{{ $item['label'] }}</span>
                    </button>
                @else
                    <a
                        href="{{ $item['url'] }}"
                        class="ark-phone-bar__item{{ $item['active'] ? ' is-current' : '' }}"
                        @if ($item['active']) aria-current="page" @endif
                    >
                        <x-tabler.icon :name="$item['icon']" />
                        <span>{{ $item['label'] }}</span>
                        @if ($item['count'] > 0)
                            <span class="ark-phone-bar__count" aria-label="{{ $item['count'] }} need attention">{{ $item['count'] }}</span>
                        @endif
                    </a>
                @endif
            @endforeach
        </nav>
        <script>
            (() => {
                const bar = document.querySelector('[data-ark-phone-bar]');
                const viewport = window.visualViewport;
                if (!bar || !viewport) return;
                const sync = () => {
                    const keyboard = window.innerHeight - viewport.height > 120;
                    document.body.classList.toggle('ark-phone-keyboard', keyboard);
                };
                viewport.addEventListener('resize', sync);
                viewport.addEventListener('scroll', sync);
                sync();
            })();
        </script>
    @endif
</div>

{{--
    Each overlay is one .modal (z-index 1055, above the sidebar) with its backdrop inside, so later overlays cover earlier
    ones: this order keeps the legacy stacking.
--}}
@can(App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)
    <x-operations.global-search ui="tabler" />
    <x-operations.learn.guide-modal ui="tabler" />
    <x-operations.comms-interrupt-panel ui="tabler" />
    <x-operations.call-queue :poller-only="true" ui="tabler" />
@endcan
<x-operations.image-lightbox ui="tabler" />
