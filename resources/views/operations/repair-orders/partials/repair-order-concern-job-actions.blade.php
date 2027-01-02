{{-- Job shortcuts. CSS hides each one while the open Parts & labor section offers the same action. --}}
@unless ($isTerminal ?? false)
    <button
        type="button"
        class="btn btn-sm"
        aria-label="Add Canned Job"
        title="Add Canned Job"
        data-ro-job-add="saved-work"
        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'saved-work', context: { concernId: {{ $concern->id }} }, invokeEl: $event.currentTarget } }))"
    >+ Canned Job</button>
    <button
        type="button"
        class="btn btn-sm"
        aria-label="Add Labor"
        title="Add Labor"
        data-ro-job-add="labor"
        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'labor', context: { lineType: 'labor', concernId: {{ $concern->id }} }, invokeEl: $event.currentTarget } }))"
    >+ Labor</button>
    <button
        type="button"
        class="btn btn-sm"
        aria-label="Add Part"
        title="Add Part"
        data-ro-job-add="part"
        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'part', context: { lineType: 'part', concernId: {{ $concern->id }} }, invokeEl: $event.currentTarget } }))"
    >+ Part</button>
    <button
        type="button"
        class="btn btn-sm"
        aria-label="Add Sublet"
        title="Add Sublet"
        data-ro-job-add="sublet"
        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'sublet', context: { lineType: 'sublet', concernId: {{ $concern->id }} }, invokeEl: $event.currentTarget } }))"
    >+ Sublet</button>
    <button
        type="button"
        class="btn btn-sm"
        aria-label="Add Note"
        title="Add Note"
        data-ro-job-add="note"
        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'note', context: { lineType: 'note', concernId: {{ $concern->id }} }, invokeEl: $event.currentTarget } }))"
    >+ Note</button>
    <button
        type="button"
        class="btn btn-sm"
        aria-label="Add Photo"
        title="Add Photo"
        data-ro-job-add="evidence"
        @click="window.dispatchEvent(new CustomEvent('ark-workspace-modal-open', { detail: { task: 'evidence', context: { concernId: {{ $concern->id }} }, invokeEl: $event.currentTarget } }))"
    >+ Photo</button>
@endunless
