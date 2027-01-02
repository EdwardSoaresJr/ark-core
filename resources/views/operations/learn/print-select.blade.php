@php
    use App\Support\Branding\Branding;

    $learnName = Branding::learnName();
@endphp

<x-operations.app :title="'Print '.$learnName" ui="tabler">
    <x-tabler.page
        layout="fluid"
        :title="'Print '.$learnName"
        :pretitle="$learnName"
        actions-label="Print Actions"
    >
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.learn.index')" icon="arrow-left" label="Back to Guides" />
        </x-slot:actions>

        <p class="text-secondary mb-3" data-learn-print-guidance>Select the guides you want on paper. Whole sections or individual topics - your choice.</p>

        <div
            x-data="arkLearnPrintSelect()"
            data-print-url="{{ route('operations.learn.print') }}"
        >
            <div class="d-flex justify-content-end mb-3">
                <button
                    type="button"
                    class="btn btn-primary"
                    :disabled="selectedCount === 0"
                    @click="openPrintPreview()"
                >
                    Preview &amp; Print
                    <span x-show="selectedCount > 0" x-cloak>(<span x-text="selectedCount"></span>)</span>
                </button>
            </div>

            @forelse ($visibleSections as $visibleSection)
                @php
                    $roleArticles = $articlesByRole[$visibleSection->key] ?? [];
                @endphp
                @if ($roleArticles !== [])
                    <section class="card mb-3" data-section="{{ $visibleSection->key }}">
                        <div class="card-header">
                            <label class="form-check mb-0">
                                <input
                                    type="checkbox"
                                    class="form-check-input"
                                    data-section-toggle="{{ $visibleSection->key }}"
                                    @change="toggleSection('{{ $visibleSection->key }}', $event.target.checked)"
                                >
                                <span class="form-check-label fw-semibold">{{ $visibleSection->label }}</span>
                                <span class="text-secondary ms-2">Select Entire Section</span>
                            </label>
                        </div>
                        <div class="list-group list-group-flush">
                            @foreach ($roleArticles as $navArticle)
                                @php
                                    $pick = $visibleSection->key.':'.$navArticle['slug'];
                                @endphp
                                <label class="list-group-item">
                                    <span class="form-check mb-0">
                                        <input
                                            type="checkbox"
                                            class="form-check-input"
                                            name="pick[]"
                                            value="{{ $pick }}"
                                            data-section="{{ $visibleSection->key }}"
                                            x-model="selected"
                                            @change="syncSectionToggle('{{ $visibleSection->key }}')"
                                        >
                                        <span class="form-check-label">
                                            <span class="d-block">{{ $navArticle['title'] }}</span>
                                            <span class="d-block small text-secondary">{{ $navArticle['summary'] }}</span>
                                        </span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </section>
                @endif
            @empty
                <div class="card">
                    <div class="card-body text-secondary">No training guides are assigned to your account yet.</div>
                </div>
            @endforelse
        </div>
    </x-tabler.page>
</x-operations.app>
