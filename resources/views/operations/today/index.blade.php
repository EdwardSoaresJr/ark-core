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
                    <p class="ark-shop-dashboard__setup" id="ark-dashboard-setup" hidden></p>
                </div>
                <div class="ark-shop-dashboard__actions">
                    <a class="btn btn-outline-secondary" href="{{ $board['schedule_url'] ?? route('operations.schedule') }}">
                        <x-tabler.icon name="calendar" />
                        {{ $board['date_label'] ?? $headlineDate }}
                    </a>
                    <a class="btn btn-outline-secondary" href="{{ $dashboard->jobBoardUrl }}">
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
                        <h2 class="card-title"><x-tabler.icon name="clock" /> Needs attention</h2>
                        <span class="badge bg-yellow-lt">{{ $board['attention_total'] ?? count($board['attention'] ?? []) }}</span>
                        <a class="ms-auto" href="{{ $board['attention_url'] ?? route('operations.communications.attention') }}">View all →</a>
                    </div>
                    <div class="list-group list-group-flush">
                        @forelse (($board['attention'] ?? []) as $item)
                            <div class="list-group-item ark-shop-dashboard__attention">
                                <span class="ark-shop-dashboard__mark ark-shop-dashboard__mark--{{ $item['tone'] }}" aria-hidden="true"><x-tabler.icon :name="$item['tone'] === 'decision' ? 'clock' : ($item['tone'] === 'pickup' ? 'circle-check' : ($item['tone'] === 'approved' ? 'tool' : 'file-text'))" /></span>
                                <span>
                                    <a href="{{ $item['url'] }}" class="fw-semibold text-reset">{{ $item['title'] }}</a>
                                    <span class="d-block text-secondary small">{{ $item['detail'] }}</span>
                                </span>
                                <a href="{{ $item['url'] }}" class="btn btn-sm btn-outline-primary">{{ $item['action'] }}</a>
                            </div>
                        @empty
                            <p class="text-secondary px-3 py-3 mb-0">No repair orders need attention.</p>
                        @endforelse
                    </div>
                </section>

                <section class="card ark-shop-dashboard__panel" aria-label="Bay schedule">
                    <div class="card-header">
                        <h2 class="card-title"><x-tabler.icon name="car" /> Bay schedule</h2>
                        <a class="ms-auto" href="{{ $board['schedule_url'] ?? route('operations.schedule') }}">View schedule →</a>
                    </div>
                    <div class="card-body">
                        @if (($board['bays']['configured'] ?? 0) === 0)
                            <p class="text-secondary mb-0">No bays are configured for scheduled work.</p>
                        @else
                            <div class="ark-shop-dashboard__hours" aria-hidden="true">
                                @foreach (($board['bays']['hours'] ?? []) as $hour)
                                    <span>{{ $hour }}</span>
                                @endforeach
                            </div>
                            @foreach (($board['bays']['rows'] ?? []) as $bay)
                                <div class="ark-shop-dashboard__bay">
                                    <div>
                                        <strong>{{ $bay['name'] }}</strong>
                                        <span class="d-block text-secondary small">{{ $bay['vehicle'] }}</span>
                                        @if (! empty($bay['detail']))
                                            <span class="d-block text-secondary small">{{ $bay['detail'] }}</span>
                                        @endif
                                    </div>
                                    <div class="ark-shop-dashboard__track">
                                        @foreach ($bay['blocks'] as $block)
                                            <a href="{{ $block['url'] }}" class="ark-shop-dashboard__block ark-shop-dashboard__block--{{ $block['tone'] ?? 0 }}" style="left: {{ $block['left'] }}%; width: {{ $block['width'] }}%;" title="{{ $block['detail'] ?? $block['label'] }}" aria-label="{{ $block['detail'] ?? $block['label'] }}"><span>{{ $block['bar'] ?? $block['label'] }}</span></a>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                            @if (($board['bays']['hidden'] ?? 0) > 0)
                                <p class="text-secondary small mb-2">{{ $board['bays']['hidden'] }} more {{ $board['bays']['hidden'] === 1 ? 'bay is' : 'bays are' }} on the schedule.</p>
                            @endif
                            <p class="ark-shop-dashboard__next">{{ $board['bays']['next_opening'] ?? '' }}</p>
                        @endif
                    </div>
                </section>
            </div>

            <section class="card ark-shop-dashboard__panel" aria-label="Today's appointments">
                <div class="card-header">
                    <h2 class="card-title">Today's appointments</h2>
                    <a class="ms-auto" href="{{ route('operations.appointments.index') }}">View all →</a>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter card-table">
                        <thead>
                            <tr>
                                <th scope="col">Time</th>
                                <th scope="col">Customer</th>
                                <th scope="col">Vehicle</th>
                                <th scope="col">Service</th>
                                <th scope="col">Status</th>
                                <th scope="col">Repair order</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse (($board['appointments'] ?? []) as $appointment)
                                <tr>
                                    <td><a href="{{ $appointment['url'] }}">{{ $appointment['time'] }}</a></td>
                                    <td>
                                        @if ($appointment['customer_url'] !== '')
                                            <a href="{{ $appointment['customer_url'] }}">{{ $appointment['customer'] }}</a>
                                        @else
                                            {{ $appointment['customer'] }}
                                        @endif
                                    </td>
                                    <td>{{ $appointment['vehicle'] }}</td>
                                    <td>{{ $appointment['service'] !== '' ? $appointment['service'] : '—' }}</td>
                                    <td><span @class(['badge', 'bg-green-lt' => str_contains(strtolower($appointment['status']), 'confirm') || str_contains(strtolower($appointment['status']), 'schedul'), 'bg-purple-lt' => str_contains(strtolower($appointment['status']), 'progress'), 'bg-azure-lt' => ! str_contains(strtolower($appointment['status']), 'confirm') && ! str_contains(strtolower($appointment['status']), 'schedul') && ! str_contains(strtolower($appointment['status']), 'progress')])>{{ $appointment['status'] }}</span></td>
                                    <td>
                                        @if ($appointment['repair_order_url'] !== '')
                                            <a href="{{ $appointment['repair_order_url'] }}">RO #{{ $appointment['repair_order'] }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-secondary">No appointments are scheduled today.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
            </div>
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const prompt = document.getElementById('stancl-setup-prompt');
                    const slot = document.getElementById('ark-dashboard-setup');
                    if (!prompt || !slot) return;
                    const link = prompt.querySelector('a');
                    const text = prompt.querySelector('span');
                    if (!link || !text) return;
                    slot.hidden = false;
                    slot.replaceChildren(document.createTextNode(text.textContent + ' '), link);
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
