@php
    use App\Ark\Operations\Communications\CommunicationsNeedsYou;
    use App\Ark\Operations\PhoneNumber;
@endphp
<x-operations.app :title="$organization->name.' correspondence'" ui="tabler">
    <x-tabler.page
        layout="fluid"
        :title="$organization->name.' correspondence'"
        :breadcrumbs="[['label' => 'Contacts', 'url' => route('operations.directory.index')], ['label' => $organization->name, 'url' => route('operations.directory.organizations.show', $organization)]]"
        actions-label="Correspondence commands"
    >
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        @if ($repairOrder)
            <div class="alert alert-info d-flex align-items-center justify-content-between" data-org-ro-context>
                <span>Repair order {{ $repairOrder->repair_order_id }}: threads linked to it are marked and listed first.</span>
                <a href="{{ route('operations.directory.organizations.correspondence', ['organization' => $organization, 'repair_order' => $repairOrder->id] + ($only ? [] : ['only' => 1])) }}">{{ $only ? 'Show all threads' : 'Only this repair order' }}</a>
            </div>
        @endif

        @include('operations.directory.partials.log-activity-form', ['logOrganizationId' => $organization->id])

        <div class="card" data-org-correspondence>
            <div class="card-header">
                <div>
                    <h3 class="card-title">Linked threads</h3>
                    <p class="card-subtitle">Each thread stays its own conversation. This list only gathers the ones linked to {{ $organization->name }} or its contacts.</p>
                </div>
                <div class="card-actions">
                    <form method="post" action="{{ route('operations.directory.contact-links.claim-history', ['type' => 'organization', 'id' => $organization->id]) }}">
                        @csrf
                        <button class="btn btn-sm">Link past threads from its phone/email</button>
                    </form>
                </div>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($threads as $row)
                    @php($conversation = $row['conversation'])
                    <a href="{{ CommunicationsNeedsYou::url(['conversation' => $conversation->id]) }}" class="list-group-item list-group-item-action" data-org-thread="{{ $conversation->id }}">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <div class="min-w-0">
                                <div class="fw-medium text-truncate">
                                    {{ $conversation->customer?->name ?? ($conversation->contact_surface->value === 'phone' ? (PhoneNumber::display((string) $conversation->contact_address) ?? $conversation->contact_address) : $conversation->contact_address) }}
                                </div>
                                <div class="small text-secondary">
                                    {{ $conversation->contact_surface->label() }}
                                    @if ($row['via']) · via {{ $row['via'] }} @endif
                                </div>
                            </div>
                            <div class="text-end small text-secondary flex-shrink-0">
                                @if ($repairOrder && ($row['linked_to_repair_order'] ?? false)) <span class="badge bg-blue-lt" data-org-thread-ro-linked>RO {{ $repairOrder->repair_order_id }}</span><br> @endif
                                {{ $conversation->status->label() }}<br>{{ $conversation->updated_at?->diffForHumans() }}
                            </div>
                        </div>
                    </a>
                    @if ($repairOrder && auth()->user()->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value))
                        <div class="list-group-item py-1 small" data-org-thread-ro-actions="{{ $conversation->id }}">
                            @if ($row['linked_to_repair_order'] ?? false)
                                <form method="post" action="{{ route('operations.directory.contact-links.repair-order.destroy', [$conversation, $repairOrder]) }}" class="d-inline">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-link btn-sm p-0">Unlink from RO {{ $repairOrder->repair_order_id }}</button>
                                </form>
                            @else
                                <form method="post" action="{{ route('operations.directory.contact-links.repair-order.store', $conversation) }}" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="repair_order_id" value="{{ $repairOrder->id }}">
                                    <button class="btn btn-link btn-sm p-0">Link to RO {{ $repairOrder->repair_order_id }}</button>
                                </form>
                            @endif
                        </div>
                    @endif
                @empty
                    <div class="list-group-item text-secondary">No threads are linked to this organization yet.</div>
                @endforelse
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
