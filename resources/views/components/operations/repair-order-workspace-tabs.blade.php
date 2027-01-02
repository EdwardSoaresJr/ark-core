@props([
    'workspaceMode' => 'review',
    'repairOrder',
    'totals',
    'estimateVersion',
    'isTerminal' => false,
    'partsBlockingCount' => 0,
    'partsReadinessCounts' => null,
    'approvedConcerns' => null,
    'priorVehicleFutureWorkCount' => 0,
    'recordedFindingCount' => 0,
    'recommendationOpenCount' => 0,
    'recommendationSafetyCount' => 0,
    'builderView' => false,
])

@php
    $approvedConcerns = $approvedConcerns ?? collect();
    $partsReadinessCounts = $partsReadinessCounts ?? [
        'needs_ordered' => 0,
        'sourcing' => 0,
        'ordered' => 0,
        'partial' => 0,
        'backordered' => 0,
        'received' => 0,
        'installed' => 0,
    ];
    $workspaceTabs = $workspaceMode === 'review'
        ? ['builder', 'inspect', 'parts', 'recommendations', 'comms', 'history']
        : ['builder'];
    $lazyTabs = array_values(array_filter(
        $workspaceTabs,
        fn (string $tab): bool => $tab !== 'builder',
    ));
    $workspaceDefaultTab = 'builder';
    $showTabNav = count($workspaceTabs) > 1;
    $tabLabels = [
        'builder' => $builderView ? 'Estimate' : ($workspaceMode === 'builder' ? 'Builder' : 'Work'),
        'inspect' => 'Inspection',
        'parts' => 'Parts',
        'recommendations' => 'Recommendations',
        'comms' => 'Communications',
        'history' => 'History',
    ];
    $tabCounts = [
        'inspect' => $recordedFindingCount > 0
            ? ['count' => $recordedFindingCount, 'meta' => 'findings', 'tone' => 'bg-azure-lt']
            : null,
        'recommendations' => $recommendationOpenCount > 0
            ? [
                'count' => $recommendationOpenCount,
                'meta' => $recommendationSafetyCount > 0 ? 'safety' : 'open',
                'tone' => $recommendationSafetyCount > 0 ? 'bg-red-lt' : 'bg-secondary-lt',
            ]
            : null,
        'history' => $priorVehicleFutureWorkCount > 0
            ? ['count' => $priorVehicleFutureWorkCount, 'meta' => 'future-work', 'tone' => 'bg-secondary-lt']
            : null,
    ];
    $workspaceTabUrl = url('/app/repair-orders/'.$repairOrder->repair_order_id.'/workspace-tabs');
    $inspectionPosture = in_array('inspect', $workspaceTabs, true)
        ? app(\App\Ark\Operations\Inspections\InspectionPostureProjection::class)->forRepairOrder($repairOrder)
        : null;
    $inspectionPostureColor = match ($inspectionPosture?->key) {
        \App\Ark\Operations\Inspections\InspectionPosture::IN_PROGRESS => 'azure',
        \App\Ark\Operations\Inspections\InspectionPosture::COMPLETE => 'green',
        \App\Ark\Operations\Inspections\InspectionPosture::NEEDS_REVIEW => 'orange',
        default => 'secondary',
    };
@endphp

<div
    id="repair-order-workspace-tabs"
    {{ $attributes->class(['card scroll-mt-6 ark-ro-workspace-tabs']) }}
    x-data="arkRoWorkspaceTabs({
        defaultTab: @js($workspaceDefaultTab),
        storageKey: @js('ark:ro-workspace-tab:'.$workspaceMode.':'.$repairOrder->repair_order_id),
        tabs: @js($workspaceTabs),
        lazyTabs: @js($lazyTabs),
        tabUrl: @js($workspaceTabUrl),
        workspaceMode: @js($workspaceMode),
    })"
>
    @if ($showTabNav)
        <div class="card-header">
            <ul class="nav nav-tabs card-header-tabs" role="tablist" aria-label="Repair Order Workspace">
                @foreach ($workspaceTabs as $workspaceTab)
                    <li class="nav-item" role="presentation">
                        <button
                            type="button"
                            role="tab"
                            id="repair-order-workspace-tab-{{ $workspaceTab }}"
                            aria-controls="repair-order-workspace-panel-{{ $workspaceTab }}"
                            class="nav-link"
                            data-workspace-tab="{{ $workspaceTab }}"
                            data-workspace-tab-label="{{ $tabLabels[$workspaceTab] }}"
                            @if ($workspaceTab === 'inspect' && $inspectionPosture) title="{{ collect(['Inspection', $inspectionPosture->label(), $inspectionPosture->detail, $inspectionPosture->templateName])->filter()->implode(' · ') }}" @endif
                            :class="{ active: tab === @js($workspaceTab) }"
                            x-on:click="selectTab(@js($workspaceTab))"
                            :aria-selected="tab === @js($workspaceTab)"
                        >
                            {{ $tabLabels[$workspaceTab] }}
                            @if ($workspaceTab === 'builder' && $builderView)
                                <span class="visually-hidden">Work</span>
                            @elseif ($workspaceTab === 'builder' && $workspaceMode !== 'builder')
                                <span class="visually-hidden">Estimate</span>
                            @endif
                            @if ($workspaceTab === 'inspect' && $inspectionPosture)
                                {{-- Worksheet continuity replaces this signal by its id. --}}
                                <span
                                    id="ro-inspection-tab-signal"
                                    class="d-inline-flex align-items-center gap-1 ms-2 small fw-normal text-secondary"
                                    data-inspection-posture="{{ $inspectionPosture->key }}"
                                    title="{{ collect(['Inspection', $inspectionPosture->label(), $inspectionPosture->detail, $inspectionPosture->templateName])->filter()->implode(' · ') }}"
                                >
                                    <span class="status-dot status-{{ $inspectionPostureColor }}" aria-hidden="true"></span>
                                    <span class="d-none d-sm-inline">{{ $inspectionPosture->label() }}</span>
                                    <span class="visually-hidden d-sm-none">{{ $inspectionPosture->label() }}</span>
                                </span>
                            @endif
                            @if ($tabCounts[$workspaceTab] ?? null)
                                <span class="badge {{ $tabCounts[$workspaceTab]['tone'] }} ms-2" data-workspace-tab-count="{{ $tabCounts[$workspaceTab]['meta'] }}">{{ $tabCounts[$workspaceTab]['count'] }}</span>
                            @endif
                        </button>
                    </li>
                @endforeach
                <li class="nav-item ark-ro-tabs-more" role="presentation" data-ro-tabs-more>
                    <x-tabler.menu label="More repair order sections" text="More" text-bind="moreTabLabel()" x-bind:class="{ 'is-active': moreTabLabel() !== 'More' }" x-on:click.capture="if ($event.target.closest('[data-bs-toggle]')) fillMoreTabs($el.querySelector('.ark-menu__list'))" />
                </li>
            </ul>
        </div>
    @endif

    <div class="card-body">
        <div
            x-show="tab === 'builder'"
            role="tabpanel"
            id="repair-order-workspace-panel-builder"
            @if ($showTabNav) aria-labelledby="repair-order-workspace-tab-builder" @endif
        >
            {{ $slot }}
        </div>

        @foreach ($lazyTabs as $lazyTab)
            <div
                x-show="tab === '{{ $lazyTab }}'"
                x-cloak
                role="tabpanel"
                id="repair-order-workspace-panel-{{ $lazyTab }}"
                aria-labelledby="repair-order-workspace-tab-{{ $lazyTab }}"
            >
                <div x-show="tabErrors['{{ $lazyTab }}']" x-cloak class="alert alert-danger">Could not load this tab. Try selecting it again.</div>
                <p x-show="tabLoading['{{ $lazyTab }}']" x-cloak class="text-secondary">
                    <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Loading…
                </p>
                <div data-workspace-tab-panel="{{ $lazyTab }}"></div>
            </div>
        @endforeach
    </div>
</div>
