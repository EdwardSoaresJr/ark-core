@props([
    'card',
    'pxPerMinute' => 1.35,
])

@php
    $appointmentId = (int) ($card['id'] ?? 0);
    $top = (int) round(($card['minutes_from_open'] ?? 0) * $pxPerMinute);
    $height = max(32, (int) round(($card['duration_minutes'] ?? 30) * $pxPerMinute));
    $hasComms = filled($card['call_url'] ?? null) || filled($card['text_url'] ?? null);
    $columnIndex = max(0, (int) ($card['column_index'] ?? 0));
    $columnCount = max(1, (int) ($card['column_count'] ?? 1));
    $widthPct = 100 / $columnCount;
    $leftPct = $columnIndex * $widthPct;
    $shortTime = fn (?string $label): string => str_replace(':00 ', ' ', (string) $label);
    $isShort = $height < 64;
    $cardTone = match ($card['status'] ?? '') {
        'confirmed' => 'action',
        'arrived' => 'success',
        'completed' => 'neutral',
        'no_show', 'canceled' => 'danger',
        default => 'info',
    };
@endphp

<article
    class="ark-cal-card ark-tone--{{ $cardTone }}{{ $isShort ? ' is-short' : '' }}"
    style="top: calc({{ $top }}px + 1px); height: calc({{ $height }}px - 2px); left: calc({{ number_format($leftPct, 4, '.', '') }}% + 0.375rem); width: calc({{ number_format($widthPct, 4, '.', '') }}% - 0.75rem);"
    :class="{ 'is-open': openAppointmentId === {{ $appointmentId }} }"
    data-schedule-card
>
    <button
        type="button"
        class="ark-cal-card__body"
        @click.stop="toggle({{ $appointmentId }}, $event.currentTarget)"
        :aria-expanded="(openAppointmentId === {{ $appointmentId }}).toString()"
    >
        <span class="ark-cal-card__icon"><x-tabler.icon name="tool" /></span>
        <span class="ark-cal-card__text">
            <span class="ark-cal-card__top">
                <span class="text-truncate">{{ $shortTime($card['time_label']) }}–{{ $shortTime($card['ends_label']) }}</span>
                <x-tabler.badge :tone="$cardTone">{{ $card['status_label'] }}</x-tabler.badge>
            </span>
            <span class="ark-cal-card__who text-truncate">{{ $card['customer_name'] }}</span>
            @if ($card['vehicle_label'])
                <span class="d-block text-truncate">{{ $card['vehicle_label'] }}</span>
            @endif
            @if (filled($card['concern']) || filled($card['repair_order_number'] ?? null))
                <span class="d-block text-truncate ark-cal-card__meta">@if (filled($card['repair_order_number'] ?? null))<strong>RO #{{ $card['repair_order_number'] }}</strong>@if (filled($card['concern'])) · @endif @endif{{ \Illuminate\Support\Str::limit((string) $card['concern'], 48) }}</span>
            @endif
            @if ($card['estimated_labor_label'] || $card['arrival_type_label'])
                <span class="d-block text-truncate ark-cal-card__meta">{{ collect([$card['estimated_labor_label'] ? $card['estimated_labor_label'].' scheduled' : null, $card['arrival_type_label']])->filter()->implode(' · ') }}</span>
            @endif
        </span>
    </button>
    @if ($hasComms)
        <div class="ark-cal-card__comms btn-list" @click.stop data-schedule-card-comms>
            @if (! empty($card['call_url']))
                <a href="{{ $card['call_url'] }}" class="btn btn-sm px-2 py-0">Call</a>
            @endif
            @if (! empty($card['text_url']))
                <a href="{{ $card['text_url'] }}" class="btn btn-sm px-2 py-0">Text</a>
            @endif
        </div>
    @endif

    @include('operations.appointments.partials.appointment-detail-popover', [
        'card' => $card,
    ])
</article>
