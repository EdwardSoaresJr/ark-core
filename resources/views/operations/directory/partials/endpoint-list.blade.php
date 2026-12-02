@php /** @var \Illuminate\Support\Collection<int, \App\Ark\Operations\Directory\DirectoryEndpoint> $endpoints */ @endphp
@if ($endpoints->isEmpty())
    <div class="card-body text-secondary">No phone, email, address, or website on file.</div>
@else
    <div class="list-group list-group-flush">
        @foreach ($endpoints->sortBy(fn ($e) => $e->channel->value) as $endpoint)
            <div class="list-group-item">
                <div class="row align-items-center">
                    <div class="col">
                        @if ($endpoint->channel === \App\Ark\Operations\Directory\Enums\EndpointChannel::Phone)
                            <a href="{{ \App\Ark\Operations\PhoneNumber::telUri($endpoint->value) ?? '#' }}">{{ \App\Ark\Operations\PhoneNumber::display($endpoint->value) ?? $endpoint->value }}</a>
                        @elseif ($endpoint->channel === \App\Ark\Operations\Directory\Enums\EndpointChannel::Email)
                            <a href="mailto:{{ $endpoint->value }}">{{ $endpoint->value }}</a>
                        @else
                            {{ $endpoint->value }}
                        @endif
                        <div class="text-secondary small">
                            {{ ucfirst($endpoint->channel->value) }}@if (filled($endpoint->label)) · {{ $endpoint->label }}@endif
                        </div>
                    </div>
                    @if ($endpoint->is_primary)
                        <div class="col-auto"><span class="badge bg-blue-lt">Primary</span></div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
@endif
