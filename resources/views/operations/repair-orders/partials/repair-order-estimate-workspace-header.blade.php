<div class="mb-2" data-ro-work-heading>
    <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 mb-1">
        <h2 class="subheader mb-0">Recommended Work</h2>
        <div class="d-flex align-items-center gap-2">
            <span id="worksheet-count" class="small text-secondary" data-continuity-region="worksheet-count">{{ $repairOrder->concerns->count() }} scopes · {{ $repairOrder->lines->count() }} lines</span>
            <button
                type="button"
                class="btn btn-sm"
                data-bs-toggle="collapse"
                data-bs-target="#ro-estimate-instruments"
                aria-expanded="false"
                aria-controls="ro-estimate-instruments"
            >Show estimate totals</button>
            @if (isset($jobSectionDefaults))
                @include('operations.repair-orders.partials.repair-order-job-section-defaults', [
                    'jobSectionDefaults' => $jobSectionDefaults,
                ])
            @endif
        </div>
    </div>

    <div class="collapse" id="ro-estimate-instruments">
        @include('operations.repair-orders.partials.repair-order-estimate-instrument-strip', [
            'repairOrder' => $repairOrder,
            'totals' => $totals,
            'estimateInstruments' => $estimateInstruments ?? null,
            'partsBlockingCount' => $partsBlockingCount ?? 0,
        ])
    </div>
</div>
