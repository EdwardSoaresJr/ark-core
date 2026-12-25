@props([
    'row',
    'showDayLabel' => false,
])

<li class="list-group-item">
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
        <div class="d-flex min-w-0 flex-fill align-items-start gap-3">
            <div class="text-nowrap" style="width: 4rem">
                @if ($showDayLabel && ! empty($row['day_label']))
                    <div class="small text-secondary">{{ $row['day_label'] }}</div>
                @endif
                <div class="fw-medium">{{ $row['time_label'] }}</div>
            </div>
            <div class="min-w-0">
                <a href="{{ $row['show_url'] }}" class="fw-medium">{{ $row['customer_name'] }}</a>
                @if ($row['vehicle_label'])
                    <div class="small">{{ $row['vehicle_label'] }}</div>
                @else
                    <div class="small text-secondary">Vehicle not set yet</div>
                @endif
                <div class="small text-secondary">
                    @if (! empty($row['is_mine']))
                        <span class="fw-medium text-body">Yours</span>
                        <span>·</span>
                    @endif
                    <span>{{ $row['concern'] }}</span>
                    @if (! empty($row['technician_label']))
                        <span>·</span>
                        <span>{{ $row['technician_label'] }}</span>
                    @endif
                    @if (! empty($row['workstation_label']))
                        <span>·</span>
                        <span>{{ $row['workstation_label'] }}</span>
                    @endif
                    @if (! empty($row['estimated_labor_label']))
                        <span>·</span>
                        <span>{{ $row['estimated_labor_label'] }}</span>
                    @endif
                    @if (! empty($row['arrival_type_label']))
                        <span>·</span>
                        <span>{{ $row['arrival_type_label'] }}</span>
                    @endif
                    @if ($row['advisor_label'])
                        <span>·</span>
                        <span>{{ $row['advisor_label'] }}</span>
                    @endif
                </div>
            </div>
        </div>
        <div class="btn-list flex-nowrap">
            <span class="badge bg-secondary-lt">{{ $row['status_label'] }}</span>
            @if (! empty($row['call_url']))
                <a href="{{ $row['call_url'] }}" class="btn btn-sm">Call</a>
            @endif
            @if (! empty($row['text_url']))
                <a href="{{ $row['text_url'] }}" class="btn btn-sm">Text</a>
            @endif
            @if (! empty($row['customer_url']))
                <a href="{{ $row['customer_url'] }}" class="btn btn-sm">Customer</a>
            @endif
            @if (! empty($row['repair_order_url']))
                <a href="{{ $row['repair_order_url'] }}" class="btn btn-sm">RO</a>
            @endif
        </div>
    </div>
</li>
