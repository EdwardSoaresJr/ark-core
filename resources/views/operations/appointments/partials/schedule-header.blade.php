@php
    $shopName = \App\Ark\Operations\Settings\ShopSettings::current()->displayName();
    $focusLabel = $w['focus_label'] ?? '';
    if (($w['view'] ?? 'day') === 'day' && ($w['focus_date'] ?? '') === ($w['today_date'] ?? '')) {
        $focusLabel = 'Today, '.$focusLabel;
    }
@endphp
<header class="ark-schedule-header" data-schedule-header>
    <div class="ark-schedule-header__copy">
        <p class="ark-schedule-header__shop">{{ $shopName }}</p>
        <h1 class="ark-schedule-header__title">Schedule</h1>
        <p class="text-secondary mb-0" data-schedule-count>{{ $countLabel }}</p>
    </div>
    <div class="ark-schedule-header__nav">
        <a href="{{ route('operations.appointments.index', array_merge($queryBase, ['day' => $w['nav_prev_date']])) }}" class="btn btn-icon" aria-label="Previous" title="Previous">
            <x-tabler.icon name="arrow-left" />
        </a>
        <a href="{{ route('operations.appointments.index', array_merge($queryBase, ['day' => $w['today_date']])) }}" class="btn btn-outline-secondary">
            <x-tabler.icon name="calendar" />
            {{ $focusLabel }}
        </a>
        <a href="{{ route('operations.appointments.index', array_merge($queryBase, ['day' => $w['nav_next_date']])) }}" class="btn btn-icon" aria-label="Next" title="Next">
            <x-tabler.icon name="arrow-right" />
        </a>
    </div>
    <div class="ark-schedule-header__actions">
        <form method="POST" action="{{ route('operations.appointments.board-view') }}" class="btn-group" role="group" aria-label="Schedule View" data-schedule-view-switch-page>
            @csrf
            <input type="hidden" name="day" value="{{ $w['focus_date'] }}">
            @if (($w['lens'] ?? 'agenda') !== 'agenda')
                <input type="hidden" name="lens" value="{{ $w['lens'] }}">
            @endif
            @if (($w['view'] ?? 'day') === 'week' && ($w['allocate'] ?? 'day') !== 'day')
                <input type="hidden" name="allocate" value="{{ $w['allocate'] }}">
            @endif
            @foreach ($w['view_options'] ?? [] as $option)
                <button
                    type="submit"
                    name="view"
                    value="{{ $option['key'] }}"
                    @class(['btn', 'btn-primary' => ! empty($option['selected']), 'btn-outline-secondary' => empty($option['selected'])])
                    @if (! empty($option['selected'])) aria-current="true" @endif
                    @if (($option['key'] ?? '') === 'week') aria-label="Week View" @endif
                >{{ $option['label'] }}</button>
            @endforeach
        </form>
        <a href="{{ route('operations.schedule') }}" class="btn btn-primary">
            <x-tabler.icon name="plus" />
            Appointment
        </a>
    </div>
</header>
