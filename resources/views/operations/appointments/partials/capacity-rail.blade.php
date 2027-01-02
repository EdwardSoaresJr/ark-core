@props(['rail'])

@php
    $shop = $rail['shop'] ?? null;
    $shopStatus = $shop['status'] ?? '';
@endphp

<x-tabler.panel :title="$rail['label']" icon="chart-bar" data-schedule-capacity>
    <x-slot:aside><span class="ark-row__detail">{{ $rail['focus_label'] }}</span></x-slot:aside>
    @if ($shop)
        <dl class="ark-lines ark-lines--flush">
            <div><dt>Scheduled</dt><dd class="ark-amount">{{ $shop['scheduled_label'] }}</dd></div>
            <div><dt>Base</dt><dd class="ark-amount">{{ $shop['available'] && $shop['base_label'] ? $shop['base_label'] : '-' }}</dd></div>
            <div><dt>Target</dt><dd class="ark-amount">@if ($shop['available'] && $shop['target_label']){{ $shop['target_label'] }} · {{ $shop['target_percent'] }}%@else - @endif</dd></div>
        </dl>
    @endif
    <div class="ark-sched-capacity">
        @if ($shop && filled($shop['status_copy'] ?? null))
            <p @class(['ark-panel__text', 'text-danger fw-bold' => $shopStatus === 'beyond_target', 'text-warning fw-bold' => $shopStatus === 'overpacked'])>{{ $shop['status_copy'] }}</p>
        @endif
        @if (! empty($rail['warnings']))
            <x-tabler.notice :tone="$shopStatus === 'beyond_target' ? 'danger' : 'warning'" role="status">
                @foreach ($rail['warnings'] as $warning)
                    <div>{{ $warning }}</div>
                @endforeach
            </x-tabler.notice>
        @elseif (! empty($rail['hint']))
            <p class="ark-flow__hint">{{ $rail['hint'] }}</p>
        @endif
        @if (! empty($rail['weekly']))
            <div class="ark-cal-capacity-week">
                @foreach ($rail['weekly'] as $day)
                    <div>
                        <div class="d-flex justify-content-between gap-1 small">
                            <span class="text-secondary">{{ $day['day_label'] }}</span>
                            <span class="ark-money">
                                {{ number_format($day['assigned_hours'], 1) }}@if (($day['capacity_hours'] ?? 0) > 0)/{{ number_format($day['capacity_hours'], 1) }}h @else h @endif
                            </span>
                        </div>
                        @if (($day['capacity_hours'] ?? 0) > 0)
                            <div class="progress progress-sm mt-1" aria-hidden="true">
                                <div
                                    @class([
                                        'progress-bar',
                                        'bg-danger' => $day['ratio'] > 1,
                                        'bg-warning' => $day['ratio'] >= 0.9 && $day['ratio'] <= 1,
                                    ])
                                    style="width: {{ min(100, (int) round($day['ratio'] * 100)) }}%"
                                ></div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-tabler.panel>
