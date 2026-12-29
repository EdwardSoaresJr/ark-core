@php
    $statusColor = function (string $key): string {
        $color = \App\Ark\Operations\RepairOrders\Status\RepairOrderStatusColor::tablerColorForChipTone(
            \App\Ark\Operations\RepairOrders\RepairOrderStatus::tryFrom($key)?->indexTone() ?? 'move',
        );

        return $color === 'dark' ? 'secondary' : $color;
    };
    $flowTotal = max(1, array_sum(array_map(fn (array $row): int => max(1, (int) $row['car_count']), $dashboard->statusRows)));
    $openRepairOrdersLabel = $dashboard->carCount === 1
        ? '1 open repair order'
        : $dashboard->carCount.' open repair orders';
@endphp

<section class="card mb-3" aria-label="Repair Order Workflow">
    <div class="card-header">
        <div>
            <h2 class="card-title">Repair Order Workflow</h2>
            <div class="card-subtitle">{{ $openRepairOrdersLabel }} by current status</div>
        </div>
    </div>
    <div class="card-body">
        @if ($dashboard->statusRows === [])
            <p class="text-secondary mb-0">No open repair orders.</p>
        @else
            <div class="progress progress-separated progress-lg mb-3" aria-hidden="true">
                @foreach ($dashboard->statusRows as $row)
                    <a
                        href="{{ $row['status_url'] }}"
                        class="progress-bar bg-{{ $statusColor($row['key']) }}"
                        style="width: {{ round(max(1, (int) $row['car_count']) / $flowTotal * 100, 2) }}%"
                        tabindex="-1"
                        title="{{ $row['label'] }}: {{ $row['car_count'] }}"
                    ></a>
                @endforeach
            </div>
            <div class="d-flex flex-wrap gap-3">
                @foreach ($dashboard->statusRows as $row)
                    <a
                        href="{{ $row['status_url'] }}"
                        class="d-inline-flex align-items-center text-reset"
                        data-flow="{{ $row['key'] }}"
                        aria-label="{{ $row['label'] }}: {{ $row['car_count'] }} {{ $row['car_count'] === 1 ? 'repair order' : 'repair orders' }}"
                    >
                        <span class="legend me-2 bg-{{ $statusColor($row['key']) }}" aria-hidden="true"></span>
                        {{ $row['label'] }}
                        <span class="ms-2 fw-bold">{{ $row['car_count'] }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>

<section class="mb-3" aria-label="Financial Overview">
    <h2 class="mb-2">Financial Overview</h2>
    <div class="row row-cards" role="list" aria-label="Shop KPIs">
        @foreach ($dashboard->kpis as $kpi)
            @continue($kpi['label'] === 'Car Count' || $kpi['label'] === 'Declined Sales')
            <div class="col-6 col-md-4 col-xl" role="listitem">
                @if (filled($kpi['url'] ?? null))
                    <a href="{{ $kpi['url'] }}" class="card card-sm card-link h-100 text-reset" aria-label="{{ $kpi['label'] }} {{ $kpi['value'] }}. {{ $kpi['hint'] }}">
                @else
                    <div class="card card-sm h-100">
                @endif
                    <div class="card-body">
                        <div class="subheader">{{ $kpi['label'] }}</div>
                        <div class="h2 mb-0 mt-1">{{ $kpi['value'] }}</div>
                        @if (filled($kpi['hint'] ?? null))
                            <div class="text-secondary small mt-1">{{ $kpi['hint'] }}</div>
                        @endif
                    </div>
                @if (filled($kpi['url'] ?? null))
                    </a>
                @else
                    </div>
                @endif
            </div>
        @endforeach
    </div>
    <p class="text-secondary small mt-2 mb-0">
        Approved sales includes all approved dollars on open repair orders. The cards highlight approved work still in the shop and work on pickup-ready repair orders.
    </p>
</section>

<section class="card" aria-label="Sales by Status">
    <div class="card-header">
        <div>
            <h2 class="card-title">Sales by Status</h2>
            <div class="card-subtitle">{{ $dashboard->footnote }}</div>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-vcenter card-table">
            <thead>
                <tr>
                    <th scope="col">Status</th>
                    <th scope="col" class="text-end">Pending ($)</th>
                    <th scope="col" class="text-end">Declined ($)</th>
                    <th scope="col" class="text-end">Approved ($)</th>
                    <th scope="col" class="text-end" title="Approved sales divided by cars in this status">Approved / RO</th>
                    <th scope="col" class="text-end">Car Count</th>
                </tr>
            </thead>
            <tbody>
                <tr class="fw-bold">
                    <th scope="row">Totals</th>
                    <td @class(['text-end', 'text-secondary' => $dashboard->pendingCents === 0])>
                        <a href="{{ $dashboard->pendingUrl }}" class="text-reset">{{ $dashboard->pendingLabel }}</a>
                    </td>
                    <td @class(['text-end', 'text-secondary' => $dashboard->declinedCents === 0])>
                        <a href="{{ $dashboard->declinedUrl }}" class="text-reset">{{ $dashboard->declinedLabel }}</a>
                    </td>
                    <td @class(['text-end', 'text-secondary' => $dashboard->approvedCents === 0])>
                        <a href="{{ $dashboard->approvedUrl }}" class="text-reset">{{ $dashboard->approvedLabel }}</a>
                    </td>
                    <td @class(['text-end', 'text-secondary' => $dashboard->aroCents === 0])>
                        <a href="{{ $dashboard->approvedUrl }}" class="text-reset">{{ $dashboard->aroLabel }}</a>
                    </td>
                    <td class="text-end">
                        <a href="{{ $dashboard->openQueueUrl }}" class="text-reset">{{ $dashboard->carCount }}</a>
                    </td>
                </tr>
                @forelse ($dashboard->statusRows as $row)
                    <tr @class(['table-active' => $row['peak']])>
                        <th scope="row" class="fw-normal">
                            <a href="{{ $row['status_url'] }}" class="text-reset">{{ $row['label'] }}</a>
                        </th>
                        <td @class(['text-end', 'text-secondary' => $row['pending_cents'] === 0])>
                            <a href="{{ $row['pending_url'] }}" class="text-reset">{{ $row['pending_label'] }}</a>
                        </td>
                        <td @class(['text-end', 'text-secondary' => $row['declined_cents'] === 0])>
                            <a href="{{ $row['declined_url'] }}" class="text-reset">{{ $row['declined_label'] }}</a>
                        </td>
                        <td @class(['text-end', 'text-secondary' => $row['approved_cents'] === 0])>
                            <a href="{{ $row['approved_url'] }}" class="text-reset">{{ $row['approved_label'] }}</a>
                        </td>
                        <td @class(['text-end', 'text-secondary' => $row['aro_cents'] === 0])>
                            <a href="{{ $row['approved_url'] }}" class="text-reset">{{ $row['aro_label'] }}</a>
                        </td>
                        <td class="text-end">
                            <a href="{{ $row['status_url'] }}" class="text-reset">{{ $row['car_count'] }}</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="text-secondary">No open repair orders.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
