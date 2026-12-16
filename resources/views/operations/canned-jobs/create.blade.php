<x-operations.app title="New canned job" ui="tabler">
    <x-tabler.page layout="fluid" title="New canned job" pretitle="Canned Jobs" subtitle="Review the complete definition before the first save.">
        @if (! $canPrice)
            <div class="alert alert-info" role="status">Catalog prices stay blank until someone with catalog pricing authority sets them.</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('operations.canned-jobs.store') }}" class="card">
            @csrf
            <div class="card-body">
                @include('operations.canned-jobs.partials.definition-fields', [
                    'canPrice' => $canPrice,
                    'schemaReady' => $schemaReady,
                    'showCategory' => true,
                    'activeCategories' => $activeCategories,
                    'payload' => old() ?: ($draft ?? [
                        'title' => '',
                        'description' => '',
                        'internal_note' => '',
                        'recommendation_posture' => '',
                        'recommendation_intent' => 'maintenance',
                        'lines' => [['type' => 'labor', 'description' => '', 'quantity' => '1.00', 'unit_price' => '', 'part_cost' => '']],
                    ]),
                ])
            </div>
            <div class="card-footer text-end">
                <button type="submit" class="btn btn-primary">
                    {{ $requiresReview ? 'Review canned job' : 'Save canned job' }}
                </button>
            </div>
        </form>
    </x-tabler.page>
</x-operations.app>
