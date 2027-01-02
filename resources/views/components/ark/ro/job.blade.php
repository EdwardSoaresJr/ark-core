@props([
    'concernId',
    'detailsSummary' => '',
    'linesSummary' => '',
    'activitySummary' => '',
    'detailsOpen' => false,
    'linesOpen' => true,
    'activityOpen' => false,
    'warning' => null,
    'warningQuiet' => false,
])

@once
    @include('components.ark.ro.styles')
@endonce

<section {{ $attributes->class(['card', 'ark-job-ui']) }} data-ro-job="{{ $concernId }}">
    {{ $header }}

    @if (filled($warning) && ! $warningQuiet)
        <div class="alert alert-warning ark-job-ui__warning" role="status" data-ro-job-warning="{{ $concernId }}">
            {{ $warning }}
        </div>
    @endif

    @foreach ([
        ['details', 'Job details', $detailsSummary, $detailsOpen, $details],
        ['lines', 'Parts & labor', $linesSummary, $linesOpen, $lines],
        ['activity', 'Authorization & activity', $activitySummary, $activityOpen, $activity],
    ] as [$key, $label, $hint, $open, $content])
        <details
            id="concern-{{ $concernId }}-section-{{ $key }}"
            data-job-section="{{ $key }}"
            data-ro-job-section="{{ $concernId }}"
            @if ($open) open @endif
        >
            <summary class="ark-job-ui__heading">
                <span>{{ $label }}</span>
                @if (filled($hint))
                    <small>{{ $hint }}</small>
                @endif
                @if ($key === 'lines' && filled($warning) && $warningQuiet)
                    <span class="ark-job-ui__note" data-ro-job-warning="{{ $concernId }}" title="{{ $warning }}. A line on this job has no recorded cost.">{{ $warning }}</span>
                @endif
            </summary>
            <div class="ark-job-ui__section">{{ $content }}</div>
        </details>
    @endforeach

    @isset($actions)
        <div class="ark-job-ui__row border-top" data-ro-job-actions="{{ $concernId }}">{{ $actions }}</div>
    @endisset
</section>
