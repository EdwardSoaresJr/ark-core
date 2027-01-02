@php
    $dashboard = $today->shopDashboard;
    $sections = $today->nonEmptySections();

    $rowsByKey = [];
    foreach ($dashboard?->statusRows ?? [] as $statusRow) {
        $rowsByKey[$statusRow['key']] = $statusRow;
    }

    $rowsFor = function (array $keys) use ($rowsByKey): array {
        $rows = [];
        foreach ($keys as $key) {
            if (isset($rowsByKey[$key])) {
                $rows[] = $rowsByKey[$key];
            }
        }

        return $rows;
    };

    $sumField = function (array $rows, string $field): int {
        $total = 0;
        foreach ($rows as $row) {
            $total += (int) $row[$field];
        }

        return $total;
    };

    $moneyLabel = function (int $cents): string {
        return \Brick\Money\Money::ofMinor($cents, 'USD')->formatTo('en_US');
    };

    $estimateKey = App\Ark\Operations\RepairOrders\RepairOrderStatus::Estimate->value;
    $decisionKey = App\Ark\Operations\RepairOrders\RepairOrderStatus::WaitingApproval->value;
    $approvedWorkKeys = [
        App\Ark\Operations\RepairOrders\RepairOrderStatus::Approved->value,
        App\Ark\Operations\RepairOrders\RepairOrderStatus::WaitingParts->value,
        App\Ark\Operations\RepairOrders\RepairOrderStatus::ReadyForWork->value,
        App\Ark\Operations\RepairOrders\RepairOrderStatus::InProgress->value,
        App\Ark\Operations\RepairOrders\RepairOrderStatus::QualityCheck->value,
    ];
    $pickupKeys = [
        App\Ark\Operations\RepairOrders\RepairOrderStatus::Completed->value,
        App\Ark\Operations\RepairOrders\RepairOrderStatus::Invoiced->value,
        App\Ark\Operations\RepairOrders\RepairOrderStatus::ReadyPickup->value,
    ];

    $estimateRow = $rowsByKey[$estimateKey] ?? null;
    $decisionRow = $rowsByKey[$decisionKey] ?? null;
    $approvedWorkRows = $rowsFor($approvedWorkKeys);
    $pickupRows = $rowsFor($pickupKeys);

    $approvedWorkCount = $sumField($approvedWorkRows, 'car_count');
    $approvedWorkCents = $sumField($approvedWorkRows, 'approved_cents');
    $pickupCount = $sumField($pickupRows, 'car_count');
    $pickupCents = $sumField($pickupRows, 'approved_cents');

    $estimateUrl = $estimateRow['status_url'] ?? route('operations.repair-orders.index', [
        'open' => '1',
        'status' => $estimateKey,
    ]);
    $decisionUrl = $decisionRow['status_url'] ?? route('operations.repair-orders.index', [
        'open' => '1',
        'status' => $decisionKey,
    ]);
    $pickupUrl = count($pickupRows) === 1
        ? $pickupRows[0]['status_url']
        : route('operations.repair-orders.index', ['pickup' => 'all']);

    $board = $today->todayBoard;
    $showFinancials = (bool) ($board['show_financials'] ?? false);
    $commandCards = $dashboard === null ? [] : [
        [
            'tone' => 'estimate',
            'title' => 'Estimates to finish',
            'count' => (int) ($estimateRow['car_count'] ?? 0),
            'money' => $estimateRow['pending_label'] ?? $moneyLabel(0),
            'hint' => 'Recommendations awaiting estimates',
            'cta' => 'Open Estimates',
            'url' => $estimateUrl,
        ],
        [
            'tone' => 'decision',
            'title' => 'Awaiting approval',
            'count' => (int) ($decisionRow['car_count'] ?? 0),
            'money' => $decisionRow['pending_label'] ?? $moneyLabel(0),
            'hint' => 'Pending customer recommendations',
            'cta' => 'Review Approvals',
            'url' => $decisionUrl,
        ],
        [
            'tone' => 'approved',
            'title' => 'Approved work',
            'count' => $approvedWorkCount,
            'money' => $moneyLabel($approvedWorkCents),
            'hint' => 'Approved invoiceable work in the shop',
            'cta' => 'View Approved Jobs',
            'url' => $dashboard->approvedUrl,
        ],
        [
            'tone' => 'pickup',
            'title' => 'Ready for pickup',
            'count' => $pickupCount,
            'money' => $moneyLabel($pickupCents),
            'hint' => 'Approved work on pickup-ready ROs. Not an amount due.',
            'cta' => 'View Pickup Queue',
            'url' => $pickupUrl,
        ],
    ];

    $headlineDate = $dashboard === null
        ? ''
        : \Illuminate\Support\Carbon::parse($dashboard->asOfDate)->format('l, F j');
    // Tabler's dark matches the dark theme's card, so a status in the closed tone would vanish from the bar and legend.
    $statusColor = function (string $key): string {
        $color = \App\Ark\Operations\RepairOrders\Status\RepairOrderStatusColor::tablerColorForChipTone(
            \App\Ark\Operations\RepairOrders\RepairOrderStatus::tryFrom($key)?->indexTone() ?? 'move',
        );

        return $color === 'dark' ? 'secondary' : $color;
    };
    $cardColors = [
        'estimate' => $statusColor($estimateKey),
        'decision' => $statusColor($decisionKey),
        'approved' => $statusColor(App\Ark\Operations\RepairOrders\RepairOrderStatus::Approved->value),
        'pickup' => $statusColor(App\Ark\Operations\RepairOrders\RepairOrderStatus::ReadyPickup->value),
    ];
    $flowTotal = max(1, array_sum(array_map(fn (array $row): int => max(1, (int) $row['car_count']), $dashboard?->statusRows ?? [])));
    $openRepairOrdersLabel = $dashboard === null
        ? ''
        : ($dashboard->carCount === 1
            ? '1 open repair order'
            : $dashboard->carCount.' open repair orders');
@endphp

<x-operations.app title="Today" ui="tabler">
    @if ($dashboard !== null)
        <x-tabler.page layout="fluid">
            <div class="ark-shop-dashboard">
            <header class="ark-shop-dashboard__header">
                <div>
                    <p class="ark-shop-dashboard__shop">{{ $board['shop_name'] ?? 'Shop' }}</p>
                    <h1 class="ark-shop-dashboard__title">Shop Dashboard</h1>
                </div>
                <div class="ark-shop-dashboard__actions">
                    <a class="btn btn-outline-secondary" href="{{ $board['schedule_url'] ?? route('operations.schedule') }}">
                        <x-tabler.icon name="calendar" />
                        {{ $board['date_label'] ?? $headlineDate }}
                        <x-tabler.icon name="chevron-down" />
                    </a>
                    <a class="btn btn-outline-secondary ark-shop-dashboard__board" href="{{ $dashboard->jobBoardUrl }}">
                        <x-tabler.icon name="layout-grid" />
                        Shop Board
                    </a>
                    @if ($board['can_create_repair_order'] ?? false)
                        <a class="btn btn-primary" href="{{ $board['create_repair_order_url'] }}">
                            <x-tabler.icon name="plus" />
                            Create RO
                        </a>
                    @endif
                </div>
            </header>
            @include('operations.dashboard.tabs', ['ui' => 'tabler', 'dashboardTabsStyle' => 'underline'])
            <p class="ark-shop-dashboard__setup" id="ark-dashboard-setup" hidden></p>

            <div class="ark-shop-dashboard__grid">
            <section class="ark-shop-dashboard__cards" aria-label="What Needs You">
                @foreach ($commandCards as $card)
                    <a
                        href="{{ $card['url'] }}"
                        class="ark-shop-dashboard__card ark-shop-dashboard__card--{{ $card['tone'] }}"
                        data-dashboard-card="{{ $card['tone'] }}"
                        aria-label="{{ $card['title'] }}: {{ $card['count'] }} {{ $card['count'] === 1 ? 'repair order' : 'repair orders' }}{{ $showFinancials ? ', '.$card['money'] : '' }}. {{ $card['cta'] }}"
                    >
                        <span class="ark-shop-dashboard__card-icon" aria-hidden="true"><x-tabler.icon :name="$card['tone'] === 'estimate' ? 'file-text' : ($card['tone'] === 'decision' ? 'clock' : ($card['tone'] === 'approved' ? 'tool' : 'circle-check'))" /></span>
                        <span class="ark-shop-dashboard__card-copy">
                            <span class="ark-shop-dashboard__card-title">{{ $card['title'] }}</span>
                            @if ($showFinancials)
                                <strong class="ark-shop-dashboard__card-money">{{ $card['money'] }}</strong>
                            @endif
                            <span class="ark-shop-dashboard__card-count">{{ $card['count'] === 1 ? '1 repair order' : $card['count'].' repair orders' }} →</span>
                        </span>
                    </a>
                @endforeach
            </section>

            <div class="ark-shop-dashboard__split">
                <section class="card ark-shop-dashboard__panel" aria-label="Needs attention">
                    <div class="card-header">
                        <h2 class="card-title"><x-tabler.icon name="alert-triangle" /> Needs attention</h2>
                        <span class="badge bg-yellow-lt">{{ $board['attention_total'] ?? count($board['attention'] ?? []) }}</span>
                        <a class="ms-auto" href="{{ $board['attention_url'] ?? route('operations.today') }}">View all {{ $board['attention_total'] ?? count($board['attention'] ?? []) }}</a>
                    </div>
                    <div class="list-group list-group-flush">
                        @forelse (($board['attention'] ?? []) as $item)
                            @php
                                $attentionTitle = (string) $item['title'];
                                $attentionSplit = strrpos($attentionTitle, ' · ');
                                $attentionConcern = $attentionSplit === false ? $attentionTitle : substr($attentionTitle, 0, $attentionSplit);
                                $attentionCustomer = $attentionSplit === false ? '' : substr($attentionTitle, $attentionSplit + 3);
                            @endphp
                            <div class="list-group-item ark-shop-dashboard__attention">
                                <span class="ark-shop-dashboard__mark ark-shop-dashboard__mark--{{ $item['tone'] }}" aria-hidden="true"><x-tabler.icon :name="$item['tone'] === 'decision' ? 'clock' : ($item['tone'] === 'pickup' ? 'circle-check' : ($item['tone'] === 'approved' ? 'tool' : 'file-text'))" /></span>
                                <span class="ark-shop-dashboard__attention-copy">
                                    <a href="{{ $item['url'] }}" class="fw-semibold text-reset ark-shop-dashboard__attention-link" title="{{ $item['title'] }}">{{ $item['title'] }}</a>
                                    <span class="d-block text-secondary small ark-shop-dashboard__attention-detail" title="{{ $item['detail'] }}">{{ $item['detail'] }}</span>
                                    <a href="{{ $item['url'] }}" class="ark-shop-dashboard__attention-phone">
                                        <span class="ark-shop-dashboard__attention-title">{{ $attentionConcern }}</span>
                                        @if ($attentionCustomer !== '')
                                            <span class="ark-shop-dashboard__attention-customer">{{ $attentionCustomer }}</span>
                                        @endif
                                        <span class="d-block text-secondary small ark-shop-dashboard__attention-detail">{{ $item['detail'] }}</span>
                                    </a>
                                </span>
                                <a href="{{ $item['url'] }}" class="btn btn-sm btn-outline-primary">{{ $item['action'] }}</a>
                            </div>
                        @empty
                            <p class="text-secondary px-3 py-3 mb-0">No repair orders need attention.</p>
                        @endforelse
                    </div>
                </section>

                <section class="card ark-shop-dashboard__panel ark-shop-dashboard__schedule" aria-label="Service Schedule">
                    <div class="card-header">
                        <h2 class="card-title"><x-tabler.icon name="stack-2" /> {{ $board['service_schedule']['title'] ?? 'Bay Schedule' }}</h2>
                        <span class="visually-hidden">Service Schedule</span>
                        <a class="ms-auto" href="{{ $board['schedule_url'] ?? route('operations.schedule') }}"><span class="ark-shop-dashboard__link-full">View schedule →</span><span class="ark-shop-dashboard__link-short">Schedule</span></a>
                    </div>
                    <div class="card-body">
                        @php
                            $serviceSchedule = $board['service_schedule'] ?? ['views' => ['bays'], 'view' => 'bays', 'show_bays' => true, 'stops' => [], 'trucks' => [], 'groups' => [], 'show_tabs' => false];
                            $groupLabels = collect($serviceSchedule['groups'] ?? [])->mapWithKeys(fn ($group) => [$group['key'] => $group['label']]);
                        @endphp
                        @if (! empty($serviceSchedule['show_tabs']))
                            <div class="btn-group mb-3" role="tablist" aria-label="Resource Schedule view">
                                @foreach ($serviceSchedule['views'] as $scheduleView)
                                    <a class="btn btn-sm {{ ($serviceSchedule['view'] ?? '') === $scheduleView ? 'btn-primary' : 'btn-outline-secondary' }}" role="tab" aria-selected="{{ ($serviceSchedule['view'] ?? '') === $scheduleView ? 'true' : 'false' }}" href="{{ route('operations.today', ['schedule_view' => $scheduleView]) }}">{{ $groupLabels[$scheduleView] ?? ucfirst($scheduleView) }}</a>
                                @endforeach
                            </div>
                        @endif
                        @if (! empty($serviceSchedule['empty']) && ($serviceSchedule['kind'] ?? '') !== 'bays' && ($serviceSchedule['kind'] ?? '') !== 'appointments')
                            <p class="text-secondary mb-0">{{ $serviceSchedule['empty'] }}</p>
                        @elseif (in_array(($serviceSchedule['kind'] ?? ''), ['trucks', 'technicians', 'custom'], true))
                            @foreach (($serviceSchedule['rows'] ?? []) as $resourceRow)
                                <div class="ark-shop-dashboard__bay">
                                    <div class="ark-shop-dashboard__bay-head">
                                        <strong>{{ $resourceRow['name'] }}</strong>
                                        <span class="ark-shop-dashboard__bay-line">{{ trim(($resourceRow['vehicle'] ?? '').(($resourceRow['vehicle'] ?? '') !== '' && ($resourceRow['status'] ?? '') !== '' ? ' · ' : '').($resourceRow['status'] ?? '')) }}</span>
                                    </div>
                                    <div class="ark-shop-dashboard__hours" aria-hidden="true">
                                        @foreach (($serviceSchedule['hours'] ?? []) as $hourIndex => $hour)
                                            <span style="left: {{ round($hourIndex / max(1, (int) ($serviceSchedule['hour_count'] ?? count($serviceSchedule['hours'] ?? []))) * 100, 2) }}%;">{{ $hour }}</span>
                                        @endforeach
                                    </div>
                                    <div class="ark-shop-dashboard__track" style="--ark-bay-lanes: {{ (int) ($resourceRow['lanes'] ?? 1) }}; --ark-bay-hours: {{ (int) ($serviceSchedule['hour_count'] ?? 9) }};">
                                        @if (($serviceSchedule['now_percent'] ?? null) !== null)
                                            <span class="ark-shop-dashboard__now" style="left: {{ $serviceSchedule['now_percent'] }}%;" aria-hidden="true"></span>
                                        @endif
                                        @foreach (($resourceRow['blocks'] ?? []) as $block)
                                            @if (($block['kind'] ?? 'appointment') === 'block')
                                                <span class="ark-shop-dashboard__block ark-shop-dashboard__block--blocked" style="left: {{ $block['left'] }}%; width: {{ $block['width'] }}%; top: calc({{ (int) ($block['lane'] ?? 0) }} * 1.9rem + 0.15rem);" title="{{ $block['detail'] ?? $block['label'] }}"><span class="ark-shop-dashboard__block-in">{{ $block['bar'] ?? $block['label'] }}</span></span>
                                            @else
                                                <a href="{{ $block['url'] }}" class="ark-shop-dashboard__block ark-shop-dashboard__block--{{ $block['tone'] ?? 0 }}" style="left: {{ $block['left'] }}%; width: {{ $block['width'] }}%; top: calc({{ (int) ($block['lane'] ?? 0) }} * 1.9rem + 0.15rem);" title="{{ $block['detail'] ?? $block['label'] }}" aria-label="{{ $block['detail'] ?? $block['label'] }}"><span class="ark-shop-dashboard__block-in">{{ $block['bar'] ?? $block['label'] }}</span></a>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                            @if (($serviceSchedule['kind'] ?? '') === 'trucks')
                                @include('operations.today.partials.unassigned-stops', ['serviceSchedule' => $serviceSchedule])
                            @endif
                        @endif
                        @if (($serviceSchedule['kind'] ?? 'bays') === 'bays' || ($serviceSchedule['kind'] ?? '') === 'appointments' || empty($serviceSchedule['kind']))
                        @if (! ($serviceSchedule['show_bays'] ?? true))
                            @if (($serviceSchedule['view'] ?? '') === 'trucks')
                                @forelse (($serviceSchedule['trucks'] ?? []) as $truck)
                                    <div class="ark-shop-dashboard__bay">
                                        <div class="ark-shop-dashboard__bay-head">
                                            <strong>{{ $truck['name'] }}</strong>
                                            <span class="ark-shop-dashboard__bay-line">{{ $truck['vehicle'] ?? 'Available' }}</span>
                                        </div>
                                        <div class="ark-shop-dashboard__hours" aria-hidden="true">
                                            @foreach (($serviceSchedule['hours'] ?? []) as $hourIndex => $hour)
                                                <span style="left: {{ round($hourIndex / max(1, (int) ($serviceSchedule['hour_count'] ?? count($serviceSchedule['hours'] ?? []))) * 100, 2) }}%;">{{ $hour }}</span>
                                            @endforeach
                                        </div>
                                        <div class="ark-shop-dashboard__track" style="--ark-bay-lanes: {{ (int) ($truck['lanes'] ?? 1) }}; --ark-bay-hours: {{ (int) ($serviceSchedule['hour_count'] ?? 9) }};">
                                            @foreach (($truck['blocks'] ?? []) as $block)
                                                <a href="{{ $block['url'] }}" class="ark-shop-dashboard__block ark-shop-dashboard__block--{{ $block['tone'] ?? 0 }} ark-shop-dashboard__block--caption-{{ $block['caption_side'] ?? 'after' }}" style="left: {{ $block['left'] }}%; width: {{ $block['width'] }}%; top: calc({{ (int) ($block['lane'] ?? 0) }} * 1.9rem + 0.15rem);" title="{{ $block['detail'] ?? $block['label'] }}" aria-label="{{ $block['detail'] ?? $block['label'] }}"><span class="ark-shop-dashboard__block-in">{{ $block['bar'] ?? $block['label'] }}</span><span class="ark-shop-dashboard__block-out">{{ $block['bar'] ?? $block['label'] }}</span></a>
                                            @endforeach
                                        </div>
                                        @if (count($truck['blocks'] ?? []) > 0)
                                            <div class="ark-shop-dashboard__bay-captions">
                                                @foreach ($truck['blocks'] as $block)
                                                    <p class="ark-shop-dashboard__bay-caption">{{ $block['detail'] ?? $block['bar'] ?? $block['label'] }}</p>
                                                @endforeach
                                            </div>
                                        @else
                                            <p class="text-secondary small mb-0">No stops on this truck today.</p>
                                        @endif
                                    </div>
                                @empty
                                    <p class="text-secondary mb-0">No trucks are configured for scheduled work.</p>
                                @endforelse
                                @include('operations.today.partials.unassigned-stops', ['serviceSchedule' => $serviceSchedule])
                            @else
                                @forelse (($serviceSchedule['stops'] ?? []) as $stop)
                                    <div class="ark-shop-dashboard__route-stop">
                                        <strong>{{ $stop['time'] }}</strong>
                                        <div>
                                            <div>{{ $stop['customer'] }} · {{ $stop['vehicle'] }}</div>
                                            @if ($stop['address'] !== '')
                                                <div>{{ $stop['address'] }}</div>
                                            @endif
                                            <div>{{ $stop['service'] }}@if (($stop['technician'] ?? '') !== '') · {{ $stop['technician'] }}@endif @if ($stop['truck'] !== '') · {{ $stop['truck'] }}@endif · {{ $stop['status'] }}</div>
                                            @if (($stop['truck_id'] ?? null) === null && ($stop['type_label'] ?? '') !== '')
                                                <div class="ark-shop-dashboard__unassigned-type">{{ $stop['type_label'] }}</div>
                                            @endif
                                        </div>
                                    </div>
                                @empty
                                    <p class="text-secondary mb-0">No stops on today's route.</p>
                                @endforelse
                            @endif
                        @elseif (($board['bays']['configured'] ?? 0) === 0)
                            <p class="text-secondary mb-0">No bays are configured for scheduled work.</p>
                        @else
                            @foreach (($board['bays']['rows'] ?? []) as $bay)
                                <div class="ark-shop-dashboard__bay">
                                    <div class="ark-shop-dashboard__bay-head">
                                        <strong>{{ $bay['name'] }}</strong>
                                        @php
                                            $bayVehicle = trim((string) ($bay['vehicle'] ?? ''));
                                            $bayStatus = trim((string) ($bay['status'] ?? ''));
                                            $bayLine = ($bayVehicle !== '' && $bayStatus !== '' && $bayVehicle !== $bayStatus)
                                                ? $bayVehicle.' · '.$bayStatus
                                                : ($bayStatus !== '' ? $bayStatus : $bayVehicle);
                                        @endphp
                                        <span class="ark-shop-dashboard__bay-line">{{ $bayLine }}</span>
                                        <span class="ark-shop-dashboard__bay-vehicle">{{ $bayVehicle !== '' ? $bayVehicle : $bayStatus }}</span>
                                        @if (! empty($bay['blocks'][0]['range']))
                                            <span class="ark-shop-dashboard__bay-range">{{ $bay['blocks'][0]['range'] }}</span>
                                        @endif
                                    </div>
                                    <div class="ark-shop-dashboard__hours" aria-hidden="true">
                                        @foreach (($board['bays']['hours'] ?? []) as $hourIndex => $hour)
                                            <span style="left: {{ round($hourIndex / max(1, (int) ($board['bays']['hour_count'] ?? count($board['bays']['hours']))) * 100, 2) }}%;">{{ $hour }}</span>
                                        @endforeach
                                    </div>
                                    <div class="ark-shop-dashboard__track" style="--ark-bay-lanes: {{ (int) ($bay['lanes'] ?? 1) }}; --ark-bay-hours: {{ (int) ($board['bays']['hour_count'] ?? 9) }};">
                                        @if (($serviceSchedule['now_percent'] ?? null) !== null)
                                            <span class="ark-shop-dashboard__now" style="left: {{ $serviceSchedule['now_percent'] }}%;" aria-hidden="true"></span>
                                        @endif
                                        @foreach ($bay['blocks'] as $block)
                                            @if (($block['kind'] ?? 'appointment') === 'block')
                                                <span class="ark-shop-dashboard__block ark-shop-dashboard__block--blocked" style="left: {{ $block['left'] }}%; width: {{ $block['width'] }}%; top: calc({{ (int) ($block['lane'] ?? 0) }} * 1.9rem + 0.15rem);" title="{{ $block['detail'] ?? $block['label'] }}"><span class="ark-shop-dashboard__block-in">{{ $block['bar'] ?? $block['label'] }}</span></span>
                                            @else
                                                <a href="{{ $block['url'] }}" class="ark-shop-dashboard__block ark-shop-dashboard__block--{{ $block['tone'] ?? 0 }} ark-shop-dashboard__block--caption-{{ $block['caption_side'] ?? 'after' }}" style="left: {{ $block['left'] }}%; width: {{ $block['width'] }}%; top: calc({{ (int) ($block['lane'] ?? 0) }} * 1.9rem + 0.15rem);" title="{{ $block['detail'] ?? $block['label'] }}" aria-label="{{ $block['detail'] ?? $block['label'] }}"><span class="ark-shop-dashboard__block-in">{{ $block['bar'] ?? $block['label'] }}</span><span class="ark-shop-dashboard__block-out">{{ $block['bar'] ?? $block['label'] }}</span></a>
                                            @endif
                                        @endforeach
                                    </div>
                                    @if (count($bay['blocks']) > 0)
                                        <div class="ark-shop-dashboard__bay-captions">
                                            @foreach ($bay['blocks'] as $block)
                                                <p class="ark-shop-dashboard__bay-caption">{{ $block['bar'] ?? $block['label'] }}</p>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                            @if (($board['bays']['hidden'] ?? 0) > 0)
                                <p class="text-secondary small mb-2">{{ $board['bays']['hidden'] }} more {{ $board['bays']['hidden'] === 1 ? 'bay is' : 'bays are' }} on the schedule.</p>
                            @endif
                            <p class="ark-shop-dashboard__next">{{ $board['bays']['next_opening'] ?? '' }}</p>
                            @include('operations.today.partials.unassigned-stops', ['serviceSchedule' => $serviceSchedule])
                        @endif
                        @endif
                    </div>
                </section>
            </div>

            <section class="card ark-shop-dashboard__panel" aria-label="Today's appointments">
                <div class="card-header">
                    <h2 class="card-title"><x-tabler.icon name="calendar" /> Today's appointments</h2>
                    <a class="ms-auto" href="{{ route('operations.appointments.index') }}"><span class="ark-shop-dashboard__link-full">View all →</span><span class="ark-shop-dashboard__link-short">All</span></a>
                </div>
                <div class="table-responsive ark-shop-dashboard__appointments">
                    <table class="table table-vcenter card-table">
                        <thead>
                            <tr>
                                <th scope="col">Time</th>
                                <th scope="col">Customer</th>
                                <th scope="col">Vehicle</th>
                                <th scope="col">Service</th>
                                <th scope="col">Status</th>
                                <th scope="col">Repair order</th>
                                <th scope="col"><span class="visually-hidden">Open</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse (($board['appointments'] ?? []) as $appointment)
                                <tr class="ark-shop-dashboard__appt" data-href="{{ $appointment['url'] }}">
                                    <td data-label="Time"><a class="ark-shop-dashboard__link" href="{{ $appointment['url'] }}">{{ $appointment['time'] }}</a></td>
                                    <td data-label="Customer">
                                        @if ($appointment['customer_url'] !== '')
                                            <a class="ark-shop-dashboard__link" href="{{ $appointment['customer_url'] }}">{{ $appointment['customer'] }}</a>
                                        @else
                                            {{ $appointment['customer'] }}
                                        @endif
                                    </td>
                                    <td data-label="Vehicle">{{ $appointment['vehicle'] }}</td>
                                    <td data-label="Service">{{ $appointment['service'] !== '' ? $appointment['service'] : '—' }}@if (($appointment['technician'] ?? '') !== '') · {{ $appointment['technician'] }}@endif</td>
                                    <td data-label="Status"><span @class(['badge', 'bg-green-lt' => str_contains(strtolower($appointment['status']), 'confirm') || str_contains(strtolower($appointment['status']), 'schedul'), 'bg-purple-lt' => str_contains(strtolower($appointment['status']), 'progress'), 'bg-azure-lt' => ! str_contains(strtolower($appointment['status']), 'confirm') && ! str_contains(strtolower($appointment['status']), 'schedul') && ! str_contains(strtolower($appointment['status']), 'progress')])>{{ $appointment['status'] }}</span></td>
                                    <td data-label="Repair order">
                                        @if ($appointment['repair_order_url'] !== '')
                                            <a class="ark-shop-dashboard__link" href="{{ $appointment['repair_order_url'] }}">RO #{{ $appointment['repair_order'] }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="ark-shop-dashboard__row-go-cell">
                                        @if ($appointment['url'] !== '')
                                            <a class="ark-shop-dashboard__row-go" href="{{ $appointment['url'] }}" aria-label="Open appointment">›</a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-secondary">No appointments are scheduled today.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            <p class="ark-shop-dashboard__car-count">
                <span>Car Count</span>
                <strong>{{ $dashboard->carCount }}</strong>
                <span>{{ $openRepairOrdersLabel }}</span>
            </p>
            </div>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const prompt = document.getElementById('stancl-setup-prompt');
                    const slot = document.getElementById('ark-dashboard-setup');
                    if (prompt && slot) {
                        const link = prompt.querySelector('a');
                        const text = prompt.querySelector('span');
                        if (link && text) {
                            const tenant = document.querySelector('meta[name="ark-ui-tenant-key"]')?.content || 'local';
                            const user = document.querySelector('meta[name="ark-current-user-id"]')?.content || 'anon';
                            const key = 'ark:dashboard-setup-dismissed:' + tenant + ':' + user;
                            if (window.localStorage.getItem(key) !== '1') {
                                const phone = window.matchMedia('(max-width: 700px)').matches;
                                const dismiss = document.createElement('button');
                                dismiss.type = 'button';
                                dismiss.textContent = 'Dismiss';
                                dismiss.addEventListener('click', () => {
                                    window.localStorage.setItem(key, '1');
                                    slot.hidden = true;
                                });
                                if (phone) link.textContent = 'Setup';
                                slot.hidden = false;
                                slot.replaceChildren(document.createTextNode((phone ? 'Finish shop setup.' : text.textContent) + ' '), link, dismiss);
                            }
                        }
                        prompt.remove();
                    }
                    document.querySelectorAll('.ark-shop-dashboard__appt').forEach((row) => {
                        row.addEventListener('click', (event) => {
                            if (event.target.closest('a')) return;
                            const href = row.getAttribute('data-href');
                            if (href) window.location.href = href;
                        });
                    });
                    const fitBayLabels = () => {
                        const phone = window.matchMedia('(max-width: 700px)').matches;
                        document.querySelectorAll('.ark-shop-dashboard__bay').forEach((bay) => {
                            const track = bay.querySelector('.ark-shop-dashboard__track');
                            const captions = bay.querySelector('.ark-shop-dashboard__bay-captions');
                            if (!track) return;
                            if (phone) {
                                track.querySelectorAll('.ark-shop-dashboard__block-in, .ark-shop-dashboard__block-out').forEach((label) => {
                                    label.style.display = 'none';
                                });
                                bay.classList.remove('ark-shop-dashboard__bay--captions-below');
                                track.style.height = '';
                                return;
                            }
                            let below = false;
                            track.querySelectorAll('.ark-shop-dashboard__block').forEach((block) => {
                                const inside = block.querySelector('.ark-shop-dashboard__block-in');
                                const outside = block.querySelector('.ark-shop-dashboard__block-out');
                                if (!inside || !outside) return;
                                inside.style.display = '';
                                outside.style.display = '';
                                outside.style.left = '';
                                outside.style.right = '';
                                outside.style.top = '';
                                outside.style.transform = '';
                                outside.style.maxWidth = '';
                                outside.style.whiteSpace = '';
                                inside.style.display = 'block';
                                outside.style.display = 'none';
                                const fits = inside.scrollWidth <= block.clientWidth - 6;
                                if (fits) return;
                                inside.style.display = 'none';
                                outside.style.display = 'block';
                                outside.style.transform = 'translateY(-50%)';
                                const trackBox = track.getBoundingClientRect();
                                const blockBox = block.getBoundingClientRect();
                                outside.style.top = '50%';
                                const roomAfter = trackBox.right - blockBox.right;
                                const roomBefore = blockBox.left - trackBox.left;
                                if (outside.scrollWidth + 8 <= roomAfter) {
                                    outside.style.left = 'calc(100% + 0.35rem)';
                                    outside.style.right = 'auto';
                                } else if (outside.scrollWidth + 8 <= roomBefore) {
                                    outside.style.left = 'auto';
                                    outside.style.right = 'calc(100% + 0.35rem)';
                                } else {
                                    below = true;
                                }
                                const outBox = outside.getBoundingClientRect();
                                if (!below && (outBox.right > trackBox.right + 1 || outBox.left < trackBox.left - 1)) {
                                    below = true;
                                }
                            });
                            if (below) {
                                track.querySelectorAll('.ark-shop-dashboard__block-in, .ark-shop-dashboard__block-out').forEach((label) => {
                                    label.style.display = 'none';
                                });
                            }
                            bay.classList.toggle('ark-shop-dashboard__bay--captions-below', below && !!captions);
                            const lanes = Number(getComputedStyle(track).getPropertyValue('--ark-bay-lanes')) || 1;
                            track.style.height = (lanes * 1.9) + 'rem';
                        });
                    };
                    fitBayLabels();
                    window.addEventListener('resize', fitBayLabels);
                });
            </script>
        </x-tabler.page>
    @else
        <x-tabler.page layout="fluid" title="Today" :title-count="$today->attentionCount" :subtitle="$today->greeting" actions-label="Today Shortcuts">
            <x-slot:actions>
                <x-tabler.page-action :href="route('operations.workboard')" icon="layout-grid" label="Shop Board" />
            </x-slot:actions>

            @include('operations.today.partials.technician-lanes', ['today' => $today, 'sections' => $sections])
        </x-tabler.page>
    @endif
</x-operations.app>
