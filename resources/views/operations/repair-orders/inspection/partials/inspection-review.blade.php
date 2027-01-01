@php
    $passedCount = 0;
    $monitorCount = 0;
    $attentionCount = 0;
    $flagged = [];
    foreach (($section_walk['stages'] ?? []) as $stage) {
        foreach (($stage['sections'] ?? []) as $section) {
            foreach (($section['points'] ?? []) as $point) {
                $status = (string) ($point['status'] ?? '');
                if ($status === 'good') {
                    $passedCount++;
                } elseif ($status === 'monitor') {
                    $monitorCount++;
                    $flagged[] = $point;
                } elseif (in_array($status, ['needs_attention', 'failed'], true)) {
                    $attentionCount++;
                    $flagged[] = $point;
                }
            }
        }
    }
    $isTerminal = $repairOrder->isTerminal();
@endphp
<section class="card ark-inspection-review" id="inspection-review" data-inspection-review>
    <div class="card-body p-3">
        <h2 class="card-title mb-1">Review inspection</h2>
        <div class="text-secondary mb-3" data-inspection-review-progress>
            {{ (int) ($checked ?? 0) }} of {{ (int) ($total ?? 0) }} checked
        </div>
        <div class="ark-inspection-review__counts">
            <div class="ark-inspection-review__count ark-inspection-review__count--pass" data-inspection-review-passed>
                <div class="fw-bold">{{ $passedCount }}</div>
                <div>Passed</div>
            </div>
            <div class="ark-inspection-review__count ark-inspection-review__count--monitor" data-inspection-review-monitor>
                <div class="fw-bold">{{ $monitorCount }}</div>
                <div>Monitor</div>
            </div>
            <div class="ark-inspection-review__count ark-inspection-review__count--attention" data-inspection-review-attention>
                <div class="fw-bold">{{ $attentionCount }}</div>
                <div>Attention</div>
            </div>
        </div>
        <div class="mt-3" data-inspection-flagged>
            <div class="subheader mb-2">Flagged findings</div>
            @if ($flagged === [])
                <p class="text-secondary mb-0">No monitor or attention items are recorded yet.</p>
            @else
                <div class="list-group list-group-flush">
                    @foreach ($flagged as $point)
                        <div class="list-group-item px-0">
                            <div class="fw-semibold">{{ $point['label'] ?? 'Finding' }}</div>
                            <div class="small text-secondary">{{ $point['status_label'] ?? '' }}</div>
                        </div>
                    @endforeach
                </div>
            @endif
            <div class="mt-2">
                <a href="#inspection-sections" class="btn btn-sm" data-inspection-view-all>View all items</a>
            </div>
        </div>
        @can(App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value)
            @unless ($isTerminal)
                <div class="card card-sm mt-3" data-inspection-share>
                    @include('operations.repair-orders.partials.inspection-portal-link', [
                        'repairOrder' => $repairOrder,
                        'isTerminal' => $isTerminal,
                    ])
                </div>
            @endunless
        @endcan
    </div>
</section>
