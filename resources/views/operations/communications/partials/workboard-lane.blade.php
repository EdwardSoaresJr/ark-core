@php
    /** @var string $id */
    /** @var string $label */
    /** @var string|null $description */
    /** @var int $count */
    /** @var string $tone */
    /** @var list<array<string, mixed>> $rows */
    /** @var string $cardPartial */
    /** @var string $emptyLabel */
@endphp

<section id="{{ $id }}" class="card mb-3">
    <x-operations.queue-band-header
        variant="lane"
        :id="$id.'-header'"
        :label="$label"
        :description="$description"
        :count="$count"
    />

    <div class="list-group list-group-flush">
        @forelse ($rows as $row)
            @include($cardPartial, ['row' => $row])
        @empty
            <p class="list-group-item text-secondary small mb-0">{{ $emptyLabel }}</p>
        @endforelse
    </div>
</section>
