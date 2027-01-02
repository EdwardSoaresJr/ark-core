{{-- Builder deep link keeps Add job and Canned jobs. The live job cards below are the jobs. --}}
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2" data-ro-builder-job-actions>
    <h2 class="h3 mb-0">Jobs</h2>
    @unless ($isTerminal)
        <div class="btn-list">
            <button
                type="button"
                class="btn btn-sm"
                data-ro-builder-canned
                data-workspace-modal-trigger="saved-work"
                @click="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'add' } }))"
            >Canned jobs</button>
            <button
                type="button"
                class="btn btn-sm btn-primary"
                data-ro-builder-add-job
                data-workspace-modal-trigger="add-work"
                @click="window.dispatchEvent(new CustomEvent('ark-ro-builder-open', { detail: { panel: 'add' } }))"
            >Add job</button>
        </div>
    @endunless
</div>
