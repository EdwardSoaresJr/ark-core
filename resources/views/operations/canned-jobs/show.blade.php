<x-operations.app :title="$template->title" ui="tabler">
    <x-tabler.page layout="fluid" :title="$template->title" pretitle="Canned Jobs">
        <p class="text-secondary mb-3" data-canned-job-show-guidance>Saved canned job definition.</p>
        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>
        @endif

        @unless ($canManage)
            <div class="alert alert-info" role="status">This definition is read-only. Editing it requires Manage canned jobs.</div>
        @endunless

        <div class="card mb-3">
            <div class="card-body">
                <p class="mb-2">Category: {{ $template->categoryLabel() }}</p>
                @if ($template->description)
                    <p>{{ $template->description }}</p>
                @endif
                @if ($template->internal_note)
                    <p class="text-secondary">{{ $template->internal_note }}</p>
                @endif
                <ul class="mb-0">
                    @foreach ($template->lines as $line)
                        <li>
                            {{ $line->type->label() }} — {{ $line->description }}
                            · {{ $line->quantity }}
                            @if ($canPrice || $line->unit_price_cents !== null)
                                · {{ $line->unit_price_cents === null ? 'price blank' : '$'.number_format($line->unit_price_cents / 100, 2) }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="card-footer d-flex flex-wrap gap-2">
                <a href="{{ route('operations.canned-jobs.index') }}" class="btn">Back to Catalog</a>
                @if ($canCreate)
                    <form method="POST" action="{{ route('operations.canned-jobs.duplicate', $template) }}" class="d-flex flex-wrap gap-2 align-items-end">
                        @csrf
                        @if ($schemaReady)
                            <div>
                                @include('operations.canned-jobs.partials.category-select', [
                                    'schemaReady' => true,
                                    'activeCategories' => $activeCategories,
                                    'selected' => $duplicateCategoryId,
                                    'inputId' => 'canned-job-duplicate-category',
                                ])
                            </div>
                        @endif
                        <button type="submit" class="btn">{{ $canManage ? 'Duplicate' : 'Review Duplicate' }}</button>
                    </form>
                @endif
                @if ($canManage && ! $template->isRetired())
                    <form method="POST" action="{{ route('operations.canned-jobs.retire', $template) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn btn-outline-warning">Retire</button>
                    </form>
                @endif
                @if ($canManage && $template->isRetired())
                    <form method="POST" action="{{ route('operations.canned-jobs.restore', $template) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn">Restore</button>
                    </form>
                @endif
            </div>
        </div>

        @if ($canManage && ! $template->isRetired())
            <form method="POST" action="{{ route('operations.canned-jobs.update', $template) }}" class="card">
                @csrf
                @method('PUT')
                <input type="hidden" name="updated_at" value="{{ $template->updated_at?->toJSON() }}">
                <input type="hidden" name="lock_version" value="{{ $template->lock_version ?? 1 }}">
                <div class="card-header"><h3 class="card-title">Edit Canned Job</h3></div>
                <div class="card-body">
                    @include('operations.canned-jobs.partials.definition-fields', [
                        'canPrice' => $canPrice,
                        'schemaReady' => $schemaReady,
                        'showCategory' => true,
                        'activeCategories' => $activeCategories,
                        'includeArchivedCurrent' => true,
                        'currentCategory' => $template->category,
                        'payload' => [
                            'title' => $template->title,
                            'category_id' => $template->category_id,
                            'description' => $template->description,
                            'internal_note' => $template->internal_note,
                            'recommendation_posture' => $template->isInformationOnly() ? 'information_only' : $template->recommendationPriority()?->value,
                            'recommendation_intent' => $template->recommendationIntent()?->value,
                            'lines' => $template->lines->map(fn ($line) => [
                                'id' => $line->id,
                                'type' => $line->type->value,
                                'description' => $line->description,
                                'quantity' => $line->quantity,
                                'unit_price' => $line->unit_price_cents !== null ? number_format($line->unit_price_cents / 100, 2, '.', '') : '',
                                'part_cost' => $line->part_cost_cents !== null ? number_format($line->part_cost_cents / 100, 2, '.', '') : '',
                            ])->all(),
                        ],
                    ])
                </div>
                <div class="card-footer text-end">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        @endif
    </x-tabler.page>
</x-operations.app>
