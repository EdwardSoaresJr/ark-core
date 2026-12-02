@php
    use App\Ark\Operations\Communications\CommunicationsNeedsYou;
    use App\Ark\Operations\PhoneNumber;
@endphp
<x-operations.app :title="$person->name().' correspondence'" ui="tabler">
    <x-tabler.page
        layout="fluid"
        :title="$person->name().' correspondence'"
        :breadcrumbs="[['label' => 'Contacts', 'url' => route('operations.directory.index')], ['label' => $person->name(), 'url' => route('operations.directory.people.show', $person)]]"
        actions-label="Correspondence commands"
    >
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        @include('operations.directory.partials.log-activity-form', ['logPersonId' => $person->id])

        <div class="card" data-person-correspondence>
            <div class="card-header">
                <div>
                    <h3 class="card-title">Linked threads</h3>
                    <p class="card-subtitle">Each thread stays its own conversation. This list only gathers the ones linked to {{ $person->name() }}.</p>
                </div>
                <div class="card-actions">
                    <form method="post" action="{{ route('operations.directory.contact-links.claim-history', ['type' => 'person', 'id' => $person->id]) }}">
                        @csrf
                        <button class="btn btn-sm">Link past threads from their phone/email</button>
                    </form>
                </div>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($threads as $row)
                    @php($conversation = $row['conversation'])
                    <a href="{{ CommunicationsNeedsYou::url(['conversation' => $conversation->id]) }}" class="list-group-item list-group-item-action" data-person-thread="{{ $conversation->id }}">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <div class="min-w-0">
                                <div class="fw-medium text-truncate">
                                    {{ $conversation->contact_surface->value === 'phone' ? (PhoneNumber::display((string) $conversation->contact_address) ?? $conversation->contact_address) : $conversation->contact_address }}
                                </div>
                                <div class="small text-secondary">{{ $conversation->contact_surface->label() }}</div>
                            </div>
                            <div class="text-end small text-secondary flex-shrink-0">
                                {{ $conversation->status->label() }}<br>{{ $conversation->updated_at?->diffForHumans() }}
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="list-group-item text-secondary">No threads are linked to this person yet.</div>
                @endforelse
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
