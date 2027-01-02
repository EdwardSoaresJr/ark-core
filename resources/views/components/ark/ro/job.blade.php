@props([
    'title', 'amount', 'expanded' => true,
    'defaults' => ['lines'],
    'detailsSummary' => '', 'linesSummary' => '', 'activitySummary' => '',
])

@once
    @include('components.ark.ro.styles')
@endonce

<details {{ $attributes->class(['card', 'ark-job-ui']) }} @if ($expanded) open @endif>
    <summary class="ark-job-ui__heading">
        <strong>{{ $title }}</strong>
        <span>{{ $priority ?? '' }}</span>
        <strong class="ms-auto text-nowrap">{{ $amount }}</strong>
    </summary>
    <div class="ark-job-ui__row">
        <div class="ark-job-ui__group">{{ $operations }}</div>
        <div class="ark-job-ui__group ark-job-ui__policies">{{ $policies }}</div>
    </div>
    @foreach ([
        ['details', 'Job details', $detailsSummary, $details],
        ['lines', 'Parts & labor', $linesSummary, $lines],
        ['activity', 'Authorization & activity', $activitySummary, $activity],
    ] as [$key, $label, $hint, $content])
        <details data-job-section="{{ $key }}" @if (in_array($key, $defaults, true)) open @endif>
            <summary class="ark-job-ui__heading">
                <span>{{ $label }}</span>
                <small>{{ $hint }}</small>
            </summary>
            <div class="p-3">{{ $content }}</div>
        </details>
    @endforeach
    @isset($actions)
        <div class="ark-job-ui__row border-top">{{ $actions }}</div>
    @endisset
</details>
