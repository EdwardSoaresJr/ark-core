@props([
    'rows' => [],
])

@if ($rows === [])
    <p class="card-body text-secondary mb-0">No recent communications in the queue window.</p>
@else
    <ul class="list-group list-group-flush">
        @foreach ($rows as $row)
            @include('operations.communications.partials.queue-row', [
                'row' => $row,
                'show_timestamp' => true,
            ])
        @endforeach
    </ul>
@endif
