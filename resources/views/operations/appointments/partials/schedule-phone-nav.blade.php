@php
    $navView = $w['view'] ?? 'day';
    $navBase = $queryBase ?? ['view' => $navView];
    $navFocus = \Illuminate\Support\Carbon::parse($w['focus_date']);
    $navLabel = match ($navView) {
        'day' => $navFocus->format('D, M j'),
        'week' => 'Week of '.$navFocus->copy()->startOfWeek(\Illuminate\Support\Carbon::MONDAY)->format('M j'),
        default => $navFocus->format('F Y'),
    };
@endphp
<div class="ark-sched-nav">
    <x-tabler.heading title="Service Schedule" :level="2" :context="\App\Ark\Operations\Settings\ShopSettings::current()->displayName()">
        <x-slot:actions>
            <a href="{{ route('operations.schedule') }}" class="btn btn-primary ark-btn-compact"><x-tabler.icon name="plus" />Book</a>
        </x-slot:actions>
    </x-tabler.heading>
    <div class="ark-sched-nav__row">
        <div class="ark-sched-nav__day" @if ($navView === 'day') data-schedule-phone-day @endif>
            <a href="{{ route('operations.appointments.index', array_merge($navBase, ['day' => $w['nav_prev_date'] ?? null])) }}" aria-label="Previous {{ $navView }}"><x-tabler.icon name="chevron-left" /></a>
            <a href="{{ route('operations.appointments.index', array_merge($navBase, ['day' => $w['today_date'] ?? null])) }}" class="ark-sched-nav__label" title="Go to today">{{ $navLabel }}</a>
            <a href="{{ route('operations.appointments.index', array_merge($navBase, ['day' => $w['nav_next_date'] ?? null])) }}" aria-label="Next {{ $navView }}"><x-tabler.icon name="chevron-right" /></a>
        </div>
        <form method="POST" action="{{ route('operations.appointments.board-view') }}" class="ark-segmented" role="group" aria-label="Schedule view">
            @csrf
            <input type="hidden" name="day" value="{{ $w['focus_date'] }}">
            @foreach ($w['view_options'] ?? [] as $option)
                <button type="submit" name="view" value="{{ $option['key'] }}" @if (! empty($option['selected'])) aria-current="true" @endif>{{ $option['label'] }}</button>
            @endforeach
        </form>
    </div>
</div>
