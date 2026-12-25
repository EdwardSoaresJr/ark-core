@php
    /** @var string $title */
    /** @var string $note */
    /** @var array<int, array<string, mixed>> $rows */
    /** @var string $empty */
    /** @var bool $show_timestamp */
    $show_timestamp = $show_timestamp ?? false;
    $count = $count ?? null;
@endphp

<div class="card mb-3">
    <div class="card-header">
        <div>
            <h3 class="card-title">
                {{ $title }}
                @if ($count !== null && (int) $count > 0)
                    <span class="badge bg-secondary-lt ms-1">{{ $count }}</span>
                @endif
            </h3>
            @if (filled($note))
                <div class="card-subtitle">{{ $note }}</div>
            @endif
        </div>
    </div>

    @if ($rows === [])
        <div class="card-body text-secondary">{{ $empty }}</div>
    @else
        <ul class="list-group list-group-flush">
            @foreach ($rows as $row)
                @include('operations.communications.partials.queue-row', [
                    'row' => $row,
                    'show_timestamp' => $show_timestamp,
                ])
            @endforeach
        </ul>
    @endif
</div>
