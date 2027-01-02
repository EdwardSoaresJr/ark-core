{{-- Contextual Repair Order footer - disposable projection, not a toolbar --}}
@php
    /** @var \App\Ark\Operations\RepairOrders\RepairOrderFooterProjection $footer */
    $footer = $repairOrderFooter;
    $workflow = $footer->workflow;
    $docked = (bool) ($docked ?? false);
    $estimatingTools = $estimatingTools ?? null;
    $footerWorkspaceFallback = $footerWorkspaceFallback ?? null;
    // On phones a page's own primary action takes the dock, and the order's actions move into its menu.
    $dockPrimaryAction = ($estimatingTools === null && filled($footerWorkspaceFallback)) ? ($dockPrimaryAction ?? null) : null;
    $footerShortLabels = ($footerSummaryToggle ?? false)
        ? ['+ Add Document' => '+ Document', 'Customer Display' => 'Display']
        : [];
    $printItems = App\Ark\Operations\RepairOrders\RepairOrderPrintMenuProjection::items(
        $repairOrder,
        $financial ?? null,
        auth()->user(),
    );
@endphp

{{-- Own x-data so @click binds wherever the dock renders. Print uses Bootstrap dropup (not Alpine open) so the toggle cannot be cancelled by click.outside. --}}
<footer
    @class([
        'border-top mt-1 pt-1 mt-md-2 pt-md-2' => $docked,
    ])
    data-ro-footer
    @if ($docked) data-ro-footer-docked @endif
    aria-label="Repair Order Actions"
    @if ($estimatingTools === null && filled($footerWorkspaceFallback))
        data-ro-footer-subpage
        x-data="{ more: false }"
        x-on:click.outside="more = false"
        x-on:keydown.escape="more = false"
    @else
    x-data
    @endif
>
    <div @class([
        'd-flex align-items-center',
        'flex-wrap gap-2' => $estimatingTools === null,
        'flex-nowrap flex-md-wrap gap-1 gap-sm-2' => $estimatingTools !== null,
    ])>
        @if ($dockPrimaryAction)
            <a href="{{ $dockPrimaryAction['href'] }}" class="btn btn-primary ark-ro-dock-primary d-md-none" {{ $dockPrimaryAction['hook'] ?? '' }}>{{ $dockPrimaryAction['label'] }}</a>
        @endif
        <div class="d-flex align-items-center gap-2" @if ($dockPrimaryAction) data-ro-footer-workflow @endif>
            @if ($workflow->key !== 'none')
                @if ($workflow->opensModal && filled($footerWorkspaceFallback))
                    <a
                        href="{{ $footerWorkspaceFallback }}"
                        class="btn btn-primary btn-sm"
                        @if ($workflow->title) title="{{ $workflow->title }}" @endif
                    >
                        {{ $workflow->label }}
                    </a>
                @elseif ($workflow->opensModal)
                    <button
                        type="button"
                        class="btn btn-primary btn-sm"
                        @if ($workflow->title) title="{{ $workflow->title }}" @endif
                        data-workspace-modal-trigger="add-work"
                        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: '{{ $workflow->modalTask }}', invokeEl: $event.currentTarget } }))"
                    >
                        {{ $workflow->label }}
                    </button>
                @elseif ($workflow->opensInNewTab)
                    <a
                        href="{{ $workflow->href }}"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-primary btn-sm"
                        @if ($workflow->title) title="{{ $workflow->title }}" @endif
                    >
                        {{ $workflow->label }}
                    </a>
                @else
                    <a
                        href="{{ $workflow->href }}"
                        class="btn btn-primary btn-sm"
                        @if ($workflow->title) title="{{ $workflow->title }}" @endif
                    >
                        {{ $workflow->label }}
                    </a>
                @endif
            @endif
        </div>

        @if ($estimatingTools !== null)
            @include('operations.repair-orders.partials.repair-order-footer-estimating-tools', [
                'tools' => $estimatingTools,
                'presentActions' => $footer->present,
                'repairOrder' => $repairOrder,
            ])
        @endif

        <div @class([
            'flex-wrap align-items-center gap-1 flex-fill',
            'd-flex' => $estimatingTools === null,
            'd-none d-md-flex' => $estimatingTools !== null,
        ]) @if ($estimatingTools === null && filled($footerWorkspaceFallback)) data-ro-footer-more :class="{ 'is-open': more }" id="ro-footer-more" @endif>
            @if ($dockPrimaryAction)
                <div class="ark-menu__note d-md-none" data-ro-footer-more-extra>{{ $workspaceStrip->roLabel }} · {{ $repairOrder->statusDisplayLabel() }}@if (filled($workspaceStrip->vin))<br>VIN {{ $workspaceStrip->vin }}@endif</div>
                @if ($workflow->key !== 'none')
                    <a href="{{ $workflow->opensModal ? $footerWorkspaceFallback : $workflow->href }}" @if ($workflow->opensInNewTab) target="_blank" rel="noopener" @endif class="btn btn-ghost-secondary btn-sm d-md-none" data-ro-footer-more-extra>{{ $workflow->label }}</a>
                @endif
            @endif
            @foreach ($footer->present as $action)
                @if ($action->opensModal && filled($footerWorkspaceFallback))
                    <a
                        href="{{ $footerWorkspaceFallback }}"
                        class="btn btn-ghost-secondary btn-sm"
                        @if ($action->title) title="{{ $action->title }}" @endif
                        @isset($footerShortLabels[$action->label]) aria-label="{{ $action->label }}" @endisset
                    >
                        @isset($footerShortLabels[$action->label])<span class="ark-ro-footer-full">{{ $action->label }}</span><span class="ark-ro-footer-short" aria-hidden="true">{{ $footerShortLabels[$action->label] }}</span>@else{{ $action->label }}@endisset
                    </a>
                @elseif ($action->opensModal)
                    <button
                        type="button"
                        class="btn btn-ghost-secondary btn-sm"
                        @if ($action->title) title="{{ $action->title }}" @endif
                        @isset($footerShortLabels[$action->label]) aria-label="{{ $action->label }}" @endisset
                        data-workspace-modal-trigger="{{ $action->modalTask }}"
                        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: '{{ $action->modalTask }}', invokeEl: $event.currentTarget } }))"
                    >
                        @isset($footerShortLabels[$action->label])<span class="ark-ro-footer-full">{{ $action->label }}</span><span class="ark-ro-footer-short" aria-hidden="true">{{ $footerShortLabels[$action->label] }}</span>@else{{ $action->label }}@endisset
                    </button>
                @else
                    <a
                        href="{{ $action->href }}"
                        @if ($action->opensInNewTab) target="_blank" rel="noopener" @endif
                        class="btn btn-ghost-secondary btn-sm"
                        @if ($action->title) title="{{ $action->title }}" @endif
                        @isset($footerShortLabels[$action->label]) aria-label="{{ $action->label }}" @endisset
                    >
                        @isset($footerShortLabels[$action->label])<span class="ark-ro-footer-full">{{ $action->label }}</span><span class="ark-ro-footer-short" aria-hidden="true">{{ $footerShortLabels[$action->label] }}</span>@else{{ $action->label }}@endisset
                    </a>
                @endif
            @endforeach
            @if ($dockPrimaryAction)
                <button type="button" class="btn btn-ghost-secondary btn-sm d-md-none" data-ro-footer-more-extra x-on:click="more = false; $nextTick(() => $root.querySelector('[data-ro-footer-print] > button').click())"><x-tabler.icon name="printer" />Print</button>
                <button type="button" class="btn btn-ghost-secondary btn-sm d-md-none" data-ro-footer-more-extra x-on:click="more = false; window.scrollTo({ top: 0, behavior: 'smooth' })"><x-tabler.icon name="arrow-up" />Back to top</button>
            @endif
        </div>

        @if ($dockPrimaryAction)
            <button type="button" class="btn btn-icon ms-auto d-md-none" data-ro-footer-more-toggle aria-controls="ro-footer-more" aria-label="Repair order actions" title="Repair order actions" :aria-expanded="more.toString()" aria-expanded="false" x-on:click="more = ! more"><x-tabler.icon name="dots" /></button>
        @elseif ($estimatingTools === null && filled($footerWorkspaceFallback) && count($footer->present) > 0)
            <button type="button" class="btn btn-sm ms-auto d-md-none" data-ro-footer-more-toggle aria-controls="ro-footer-more" :aria-expanded="more.toString()" aria-expanded="false" x-on:click="more = ! more">More</button>
        @endif

        @if ($footerSummaryToggle ?? false)
            <button
                type="button"
                class="btn btn-sm ark-ro-summary-toggle ms-auto{{ $footerSummaryToggle === 'tablet' ? ' ark-ro-summary-toggle--tablet' : '' }}"
                data-ro-summary-toggle
                aria-controls="estimate-builder-rail"
                aria-expanded="false"
                aria-label="Totals and closeout"
                title="Totals and closeout"
            >Totals</button>
        @endif

        <div
            class="dropup ms-auto"
            data-ro-footer-print
            data-ro-print-menu
        >
            <button
                type="button"
                class="btn btn-ghost-secondary btn-sm dropdown-toggle"
                data-bs-toggle="dropdown"
                data-bs-display="static"
                aria-expanded="false"
                aria-haspopup="menu"
                aria-label="Print"
                title="Print"
            >
                <x-tabler.icon name="printer" />
                <span @class(['d-none d-sm-inline' => $estimatingTools !== null, 'd-none d-md-inline' => $estimatingTools === null && filled($footerWorkspaceFallback)])>Print</span>
            </button>
            <div
                class="dropdown-menu dropdown-menu-end"
                role="menu"
                data-ro-footer-print-menu
                style="max-height: min(70vh, 24rem); overflow-y: auto;"
            >
                @include('operations.repair-orders.partials.repair-order-print-menu-items', [
                    'printItems' => $printItems,
                    'closeExpr' => '',
                ])
            </div>
        </div>

        <button
            type="button"
            class="btn btn-icon btn-sm"
            title="Back to Top"
            aria-label="Back to Top"
            data-ro-footer-top
            @click="
                const target = document.querySelector('[data-worksheet-root]')
                    || document.getElementById('review-toolbar');
                (target || document.documentElement).scrollIntoView({ behavior: 'smooth', block: 'start' });
            "
        >
            <x-tabler.icon name="arrow-up" />
        </button>
    </div>
</footer>
