@php
    $visibleKpi = function (array $kpi) use ($access): bool {
        return $kpi['financial'] ? $access['financial'] : $access['operational'];
    };
    $linkFor = function (string $focus, ?int $days = null) use ($periodKey, $wall, $access): ?string {
        if ($wall || ! $access['drilldown']) {
            return null;
        }
        if (! \App\Ark\Operations\Scoreboard\ShopOperatingScoreboardAccess::canOpenFocus(auth()->user(), $focus)) {
            return null;
        }
        $query = ['period' => $periodKey, 'focus' => $focus];
        if ($days !== null) {
            $query['days'] = $days;
        }

        return route('operations.owner.scoreboard', $query);
    };
    $segmentColor = fn (string $key): string => match ($key) {
        'recommended' => 'yellow',
        'approved' => 'green',
        'declined' => 'secondary',
        default => 'orange',
    };
@endphp

<div data-scoreboard-board>
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
        <h2 class="mb-0">{{ $snapshot['period']['label'] }}</h2>
        <div class="text-secondary small">Updated {{ $snapshot['generated_at'] }}</div>
    </div>

    @if ($access['financial'] && isset($snapshot['performance']))
        @php
            $performance = $snapshot['performance'];
            $series = $performance['series'] ?? [];
            $maxCumulative = max(100, (int) collect($series)->max('cumulative_cents'));
            $chartWidth = 640;
            $chartHeight = 220;
            $chartPadLeft = 58;
            $chartPadRight = 10;
            $chartPadTop = 10;
            $chartPadBottom = 12;
            $plotWidth = $chartWidth - $chartPadLeft - $chartPadRight;
            $plotHeight = $chartHeight - $chartPadTop - $chartPadBottom;
            $pointCount = max(1, count($series) - 1);
            $chartMoney = fn (int $cents): string => \Brick\Money\Money::ofMinor($cents, 'USD')->formatTo('en_US');
            $chartY = function (int $cents) use ($chartPadTop, $plotHeight, $maxCumulative): float {
                return $chartPadTop + $plotHeight - (($cents / $maxCumulative) * $plotHeight);
            };
            $chartPoints = collect($series)->values()->map(function (array $point, int $index) use ($chartPadLeft, $plotWidth, $pointCount, $chartY): string {
                $x = $chartPadLeft + ($pointCount === 0 ? 0 : ($index / $pointCount) * $plotWidth);
                $y = $chartY((int) $point['cumulative_cents']);

                return round($x, 1).','.round($y, 1);
            })->implode(' ');
            $chartTicks = [0, (int) round($maxCumulative / 2), $maxCumulative];
        @endphp

        <p class="subheader mb-2">{{ $snapshot['period']['label'] }} business performance</p>
        <div class="row row-cards mb-3" data-scoreboard-performance>
            <div class="col-12 col-sm-6 col-xl-3">
                <article class="card card-sm h-100">
                    <div class="card-status-top bg-azure"></div>
                    <div class="card-body">
                        <div class="subheader">Posted sales</div>
                        <div class="h1 mb-0 mt-1">{{ $performance['posted_sales_label'] }}</div>
                    </div>
                </article>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <article class="card card-sm h-100">
                    <div class="card-status-top bg-orange"></div>
                    <div class="card-body">
                        <div class="subheader">Gross profit</div>
                        <div class="h1 mb-0 mt-1">{{ $performance['gross_profit_label'] }}</div>
                        <div class="small text-secondary mt-2">{{ $performance['gross_profit_hint'] }}</div>
                    </div>
                </article>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <article class="card card-sm h-100">
                    <div class="card-status-top bg-teal"></div>
                    <div class="card-body">
                        <div class="subheader">Average RO</div>
                        <div class="h1 mb-0 mt-1">{{ $performance['average_ro_label'] }}</div>
                        <div class="small text-secondary mt-2">
                            {{ $performance['average_ro_hint'] }}
                            @if ($performance['average_ro_target_label'])
                                · {{ $performance['average_ro_target_label'] }}
                            @endif
                        </div>
                    </div>
                </article>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <article class="card card-sm h-100">
                    <div class="card-status-top bg-green"></div>
                    <div class="card-body">
                        <div class="subheader">Close ratio</div>
                        <div class="h1 mb-0 mt-1">{{ $performance['close_ratio_label'] }}</div>
                        <div class="small text-secondary mt-2">{{ $performance['close_ratio_hint'] }}</div>
                    </div>
                </article>
            </div>
        </div>

        <div class="row row-cards mb-3" data-scoreboard-charts>
            <div class="col-12 col-xl-8">
                <section class="card h-100" data-scoreboard-sales-chart>
                    <div class="card-header">
                        <h3 class="card-title">Sales vs goal</h3>
                    </div>
                    <div class="card-body">
                        @if ($series === [])
                            <p class="text-secondary mb-0">No posted sales in this period.</p>
                        @else
                            <svg class="ark-scoreboard-chart" viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" role="img" aria-label="Cumulative posted sales from {{ $chartMoney(0) }} to {{ $chartMoney($maxCumulative) }}">
                                @foreach ($chartTicks as $tick)
                                    @php $tickY = $chartY($tick); @endphp
                                    <line x1="{{ $chartPadLeft }}" y1="{{ round($tickY, 1) }}" x2="{{ $chartWidth - $chartPadRight }}" y2="{{ round($tickY, 1) }}" stroke="currentColor" stroke-opacity="0.18"></line>
                                    <text x="{{ $chartPadLeft - 6 }}" y="{{ round($tickY + 4, 1) }}" text-anchor="end" fill="currentColor" fill-opacity="0.72" font-size="11">{{ $chartMoney($tick) }}</text>
                                @endforeach
                                <polygon fill="currentColor" fill-opacity="0.16" points="{{ $chartPadLeft }},{{ $chartY(0) }} {{ $chartPoints }} {{ $chartPadLeft + $plotWidth }},{{ $chartY(0) }}"></polygon>
                                <polyline fill="none" stroke="currentColor" stroke-width="3" points="{{ $chartPoints }}"></polyline>
                            </svg>
                            <div class="d-flex justify-content-between small text-secondary mt-2">
                                <span>{{ $series[0]['label'] }}</span>
                                <span>{{ $series[array_key_last($series)]['label'] }} · {{ $performance['posted_sales_label'] }}</span>
                            </div>
                        @endif
                        @if ($performance['goal_label'] === null)
                            <p class="small text-secondary mb-0 mt-2">No monthly sales goal is set. Posted sales still use the existing posted-invoice definition.</p>
                        @endif
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="card h-100" data-scoreboard-goal>
                    <div class="card-header">
                        <h3 class="card-title">{{ ($snapshot['period']['key'] ?? '') === 'this_month' ? 'Monthly goal' : 'Period goal' }}</h3>
                    </div>
                    <div class="card-body">
                        @if ($performance['goal_label'])
                            <div class="ark-scoreboard-goal-ring mb-2" style="--ark-goal-percent: {{ (int) $performance['goal_percent'] }}">
                                <span>{{ $performance['goal_percent'] }}%</span>
                            </div>
                            <div class="small text-secondary">{{ $performance['goal_remaining_label'] }} to go</div>
                        @else
                            <div class="h1 mb-1">{{ $performance['posted_sales_label'] }}</div>
                            <div class="small text-secondary">Posted sales this period</div>
                            <div class="small text-secondary mt-2">No monthly sales goal is set.</div>
                            <div class="small text-secondary mt-2">
                                @if ((int) $performance['remaining_days'] > 0)
                                    {{ $performance['remaining_days'] }} {{ \Illuminate\Support\Str::plural('day', (int) $performance['remaining_days']) }} left in this period
                                @else
                                    This period runs through today.
                                @endif
                            </div>
                        @endif
                    </div>
                </section>
            </div>
        </div>

        <section class="card mb-3" data-scoreboard-productivity>
            <div class="card-header">
                <h3 class="card-title">Technician productivity</h3>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Technician</th>
                            <th>Available hours</th>
                            <th>Billed hours</th>
                            <th>Labor</th>
                            <th>Productivity</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($performance['technicians'] as $technician)
                            <tr>
                                <td>{{ $technician['name'] }}</td>
                                <td class="text-secondary">n/a</td>
                                <td>{{ $technician['hours'] }}</td>
                                <td>{{ $technician['labor'] }}</td>
                                <td class="text-secondary">n/a</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-secondary">No posted labor assigned in this period.</td>
                            </tr>
                        @endforelse
                        @if ($performance['technicians'] !== [])
                            <tr>
                                <td class="fw-bold">Total</td>
                                <td class="text-secondary">n/a</td>
                                <td class="fw-bold">{{ $performance['billed_hours_label'] }}</td>
                                <td></td>
                                <td class="text-secondary">n/a</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>
            <div class="card-body pt-0">
                <p class="small text-secondary mb-0">Available hours stay blank until time-clock totals are recorded. Productivity is billed hours on posted labor.</p>
            </div>
        </section>
    @endif

    @if ($access['financial'] && isset($snapshot['performance']))
        <details class="mb-3" data-scoreboard-more>
            <summary class="fw-medium">More scoreboard</summary>
    @endif

    @if ($access['operational'] || $access['financial'])
        <div class="row row-cards mb-3" role="list" aria-label="Scoreboard KPIs">
            @foreach ($snapshot['kpis'] as $kpi)
                @continue(! $visibleKpi($kpi))
                @php
                    $href = $linkFor($kpi['focus']);
                    $tone = match ($kpi['tone']) {
                        'good' => 'green',
                        'warn' => 'yellow',
                        default => null,
                    };
                @endphp
                <div class="col-12 col-sm-6 col-xl" role="listitem">
                    <article class="card card-sm h-100" data-scoreboard-kpi="{{ $kpi['focus'] }}">
                        @if ($tone)
                            <div class="card-status-top bg-{{ $tone }}"></div>
                        @endif
                        <div class="card-body">
                            <div class="subheader">{{ $kpi['label'] }}</div>
                            @if ($href)
                                <a href="{{ $href }}" class="h1 d-block mb-0 mt-1 text-reset">{{ $kpi['value'] }}</a>
                            @else
                                <div class="h1 mb-0 mt-1">{{ $kpi['value'] }}</div>
                            @endif
                            <div class="small fw-medium mt-2">{{ $kpi['target_label'] }}</div>
                            <div class="small text-secondary mt-1">{{ $kpi['hint'] }}</div>
                            @if ($kpi['trend'] !== null)
                                <div class="small text-secondary fw-medium mt-1">{{ $kpi['trend'] }} {{ $kpi['trend_caption'] }}</div>
                            @endif
                        </div>
                    </article>
                </div>
            @endforeach
        </div>
    @endif

    @if ($access['financial'])
        <section class="card mb-3" data-scoreboard-money>
            <div class="card-header">
                <h3 class="card-title">Money Flow</h3>
                <div class="card-actions h3 mb-0">{{ $snapshot['money']['presented_label'] }} presented</div>
            </div>
            <div class="card-body p-2 p-md-3">
                <p class="fw-medium text-warning mb-3">{{ $snapshot['money']['waiting_label'] }} awaiting a decision</p>
                @php $presentedShare = array_sum(array_column($snapshot['money']['segments'], 'share')); @endphp
                @if ($presentedShare > 0)
                    <div class="progress progress-separated progress-lg mb-3" aria-hidden="true">
                        @foreach ($snapshot['money']['segments'] as $segment)
                            @if ($segment['share'] > 0)
                                <div class="progress-bar bg-{{ $segmentColor($segment['key']) }}" style="width: {{ $segment['share'] }}%"></div>
                            @endif
                        @endforeach
                    </div>
                @else
                    <p class="small text-secondary mb-3">No customer-facing work on repair orders opened in this period.</p>
                @endif
                <dl class="datagrid mb-0">
                    @foreach ($snapshot['money']['segments'] as $segment)
                        <div class="datagrid-item">
                            <dt class="datagrid-title">
                                <span class="legend me-1 bg-{{ $segmentColor($segment['key']) }}" aria-hidden="true"></span>{{ $segment['label'] }}
                            </dt>
                            <dd class="datagrid-content fw-bold mb-0">{{ $segment['label_money'] }}</dd>
                        </div>
                    @endforeach
                    <div class="datagrid-item">
                        <dt class="datagrid-title">Draft</dt>
                        <dd class="datagrid-content fw-bold mb-0">{{ $snapshot['money']['draft_label'] }}</dd>
                    </div>
                </dl>
                <details class="small text-secondary mt-3">
                    <summary class="fw-medium text-body">How Dollar Close Is Counted</summary>
                    <p class="mt-1 mb-0">{{ $snapshot['explanation'] }}</p>
                </details>
            </div>
        </section>

        <div class="row row-cards mb-3">
            <div class="col-12 col-lg-6">
                <div class="card card-sm h-100" data-scoreboard-authorized>
                    <div class="card-status-start bg-green"></div>
                    <div class="card-body">
                        <div class="subheader text-green">Authorized Backlog</div>
                        @php $authorizedHref = $linkFor('authorized'); @endphp
                        @if ($authorizedHref)
                            <a href="{{ $authorizedHref }}" class="h1 d-block mb-0 mt-1 text-reset">{{ $snapshot['now']['authorized_label'] }}</a>
                        @else
                            <div class="h1 mb-0 mt-1">{{ $snapshot['now']['authorized_label'] }}</div>
                        @endif
                        <div class="small text-secondary mt-1">{{ $snapshot['now']['authorized_count'] }} open repair orders with approved work</div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-lg-6">
                <div class="card card-sm h-100" data-scoreboard-not-authorized>
                    <div class="card-status-start bg-secondary"></div>
                    <div class="card-body">
                        <div class="subheader">Not Authorized</div>
                        @php $notAuthorizedHref = $linkFor('not_authorized'); @endphp
                        @if ($notAuthorizedHref)
                            <a href="{{ $notAuthorizedHref }}" class="h1 d-block mb-0 mt-1 text-reset">{{ $snapshot['now']['not_authorized_label'] }}</a>
                        @else
                            <div class="h1 mb-0 mt-1">{{ $snapshot['now']['not_authorized_label'] }}</div>
                        @endif
                        <div class="small text-secondary mt-1">{{ $snapshot['now']['not_authorized_count'] }} open repair orders with draft, recommended, or deferred dollars</div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($access['operational'] || $access['queues'])
        <section class="card mb-3" data-scoreboard-now>
            <div class="card-header">
                <div>
                    <h3 class="card-title">Right Now</h3>
                    <div class="card-subtitle">Every repair order still open. The period rates above keep the reporting floor.</div>
                </div>
                <div class="card-actions text-secondary fw-medium">{{ $snapshot['now']['open_count'] }} open repair orders</div>
            </div>
            <div class="card-body p-2 p-md-3">
                <dl class="datagrid mb-0">
                    @foreach ($snapshot['now']['counts'] as $count)
                        <div class="datagrid-item">
                            <dt class="datagrid-title">{{ $count['label'] }}</dt>
                            <dd class="datagrid-content h2 mb-0">{{ $count['count'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>
    @endif

    @if ($access['queues'])
        <section class="card mb-3" data-scoreboard-queues>
            <div class="card-header">
                <h3 class="card-title">Needs a Person</h3>
            </div>
            <div class="card-body p-2 p-md-3">
                <div class="datagrid">
                    @foreach ($snapshot['queues'] as $queue)
                        @php $queueHref = $linkFor($queue['focus']); @endphp
                        <div class="datagrid-item" data-scoreboard-queue="{{ $queue['focus'] }}">
                            <div class="datagrid-title">{{ $queue['label'] }}</div>
                            @if ($queueHref)
                                <a href="{{ $queueHref }}" class="datagrid-content h1 d-block mb-0 text-reset">{{ $queue['count'] === null ? 'n/a' : $queue['count'] }}</a>
                            @else
                                <div class="datagrid-content h1 mb-0">{{ $queue['count'] === null ? 'n/a' : $queue['count'] }}</div>
                            @endif
                            <div class="small text-secondary mt-1">{{ $queue['hint'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($access['operational'])
        <section class="card mb-3" data-scoreboard-cycle>
            <div class="card-header">
                <h3 class="card-title">Cycle</h3>
            </div>
            <div class="card-body p-2 p-md-3">
                <p class="mb-3">Median <span class="fw-bold">{{ $snapshot['cycle']['median'] }}</span> · Average <span class="fw-medium">{{ $snapshot['cycle']['average'] }}</span></p>
                <div class="datagrid">
                    @foreach ($snapshot['cycle']['aging'] as $bucket)
                        @php $agingHref = $linkFor('aging', $bucket['days']); @endphp
                        <div class="datagrid-item">
                            <div class="datagrid-title">Over {{ $bucket['days'] }} Days</div>
                            @if ($agingHref)
                                <a href="{{ $agingHref }}" class="datagrid-content h2 d-block mb-0 text-reset">{{ $bucket['count'] }}</a>
                            @else
                                <div class="datagrid-content h2 mb-0">{{ $bucket['count'] }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    @if ($access['financial'] && ! $wall)
        <div class="row row-cards">
            <div class="col-12 col-xl-4">
                <section class="card h-100" data-scoreboard-sales>
                    <div class="card-header">
                        <h3 class="card-title">Sales</h3>
                        @php $lostHref = $linkFor('lost'); @endphp
                        @if ($lostHref)
                            <div class="card-actions">
                                <a href="{{ $lostHref }}">Lost Repair Orders</a>
                            </div>
                        @endif
                    </div>
                    <div class="card-body p-2 p-md-3">
                        <dl class="mb-0">
                            @foreach ($snapshot['sales'] as $line)
                                <div class="d-flex align-items-baseline justify-content-between gap-3 py-1">
                                    <dt class="fw-normal text-secondary">{{ $line['label'] }}</dt>
                                    <dd class="fw-bold mb-0">{{ $line['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="card h-100" data-scoreboard-production>
                    <div class="card-header">
                        <h3 class="card-title">Production</h3>
                    </div>
                    <div class="card-body p-2 p-md-3">
                        <dl class="mb-0">
                            @foreach ($snapshot['production']['lines'] as $line)
                                <div class="d-flex align-items-baseline justify-content-between gap-3 py-1">
                                    <dt class="fw-normal text-secondary">{{ $line['label'] }}</dt>
                                    <dd class="fw-bold mb-0">{{ $line['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                        @if ($snapshot['production']['technicians'] !== [])
                            <div class="subheader mt-3">Assigned on Posted Labor</div>
                            <ul class="list-unstyled small mt-1 mb-0">
                                @foreach ($snapshot['production']['technicians'] as $technician)
                                    <li class="d-flex justify-content-between gap-3 py-1">
                                        <span>{{ $technician['name'] }}</span>
                                        <span class="fw-medium">{{ $technician['hours'] }} h · {{ $technician['labor'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>
            </div>
            <div class="col-12 col-xl-4">
                <section class="card h-100" data-scoreboard-parts>
                    <div class="card-header">
                        <h3 class="card-title">Parts</h3>
                        @php $partsHref = $linkFor('parts'); @endphp
                        @if ($partsHref)
                            <div class="card-actions">
                                <a href="{{ $partsHref }}">Lines</a>
                            </div>
                        @endif
                    </div>
                    <div class="card-body p-2 p-md-3">
                        <dl class="mb-0">
                            <div class="d-flex justify-content-between gap-3 py-1"><dt class="fw-normal text-secondary">Sales</dt><dd class="fw-bold mb-0">{{ $snapshot['parts']['sales_label'] }}</dd></div>
                            <div class="d-flex justify-content-between gap-3 py-1"><dt class="fw-normal text-secondary">Cost</dt><dd class="fw-bold mb-0">{{ $snapshot['parts']['cost_label'] }}</dd></div>
                            <div class="d-flex justify-content-between gap-3 py-1"><dt class="fw-normal text-secondary">Gross profit</dt><dd class="fw-bold mb-0">{{ $snapshot['parts']['gp_label'] }}</dd></div>
                            <div class="d-flex justify-content-between gap-3 py-1"><dt class="fw-normal text-secondary">Margin</dt><dd class="fw-bold mb-0">{{ $snapshot['parts']['margin_label'] }}</dd></div>
                        </dl>
                        <ul class="list-unstyled small border-top mt-2 pt-2 mb-0">
                            @foreach ($snapshot['parts']['buckets'] as $bucket)
                                <li class="d-flex justify-content-between gap-3 py-1">
                                    <span>{{ $bucket['label'] }}</span>
                                    <span class="fw-medium">{{ $bucket['count'] }} · {{ $bucket['sales_label'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            </div>
        </div>
    @endif

    @if ($access['financial'] && isset($snapshot['performance']))
            @if ($dashboard)
                <div class="mt-3">
                    @include('operations.dashboard.partials.preserved-financials', ['dashboard' => $dashboard])
                </div>
            @endif
        </details>
    @endif
</div>
