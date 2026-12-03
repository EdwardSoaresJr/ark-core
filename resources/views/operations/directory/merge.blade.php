@php
    $isPerson = $subject === 'person';
    $label = fn ($record) => $isPerson ? $record->name() : $record->displayName();
    $showRoute = $isPerson ? 'operations.directory.people.show' : 'operations.directory.organizations.show';
    $impactLabels = [
        'memberships' => 'organization memberships',
        'customer_contact_assignments' => 'customer contact roles',
        'repair_order_participants' => 'repair order participants',
        'repair_orders' => 'repair order warranty fields',
        'endpoints' => 'phone / email / address entries',
    ];
@endphp

<x-operations.app title="Confirm merge" ui="tabler">
    <x-tabler.page
        layout="focused"
        title="Confirm merge"
        :breadcrumbs="[['label' => 'Contacts', 'url' => route('operations.directory.index')]]"
    >
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6">
                <div class="card border-danger h-100">
                    <div class="card-body">
                        <div class="text-secondary small">Merge away (archived afterwards)</div>
                        <h3 class="card-title mb-0"><a href="{{ route($showRoute, $source) }}">{{ $label($source) }}</a></h3>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="card border-success h-100">
                    <div class="card-body">
                        <div class="text-secondary small">Keep</div>
                        <h3 class="card-title mb-0"><a href="{{ route($showRoute, $target) }}">{{ $label($target) }}</a></h3>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><h3 class="card-title">What moves to the kept record</h3></div>
            <div class="list-group list-group-flush">
                @foreach ($impact as $key => $count)
                    <div class="list-group-item d-flex justify-content-between">
                        <span>{{ ucfirst($impactLabels[$key] ?? $key) }}</span>
                        <span class="text-secondary">{{ $count }}</span>
                    </div>
                @endforeach
            </div>
            <div class="card-footer text-secondary small">
                Identical phone, email, address, or website entries are collapsed. Anything different is kept as its own entry. The merge is recorded in the merge history.
            </div>
        </div>

        <form method="POST" action="{{ route('operations.directory.merge.store') }}">
            @csrf
            <input type="hidden" name="subject" value="{{ $subject }}">
            <input type="hidden" name="source_id" value="{{ $source->id }}">
            <input type="hidden" name="target_id" value="{{ $target->id }}">
            <input type="hidden" name="confirm_source_id" value="{{ $source->id }}">
            <input type="hidden" name="confirm_target_id" value="{{ $target->id }}">
            <label class="form-check mb-3">
                <input type="checkbox" class="form-check-input" name="confirmed" value="1" required>
                <span class="form-check-label">I confirm that &ldquo;{{ $label($source) }}&rdquo; and &ldquo;{{ $label($target) }}&rdquo; are the same {{ $isPerson ? 'person' : 'organization' }}.</span>
            </label>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-danger"><x-tabler.icon name="git-merge" /> Merge records</button>
                <a href="{{ route($showRoute, $source) }}" class="btn">Cancel</a>
            </div>
        </form>
    </x-tabler.page>
</x-operations.app>
