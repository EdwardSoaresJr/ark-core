@php
    /** @var string $subject */
    /** @var int $sourceId */
    /** @var \Illuminate\Support\Collection $targets */
@endphp
<div class="card mb-3">
    <div class="card-header"><h3 class="card-title">Merge into another record</h3></div>
    <div class="card-body">
        <p class="text-secondary small mb-3">
            Pick the record to keep. You review what moves before anything changes. The record you merge away is archived, not deleted.
        </p>
        <form method="GET" action="{{ route('operations.directory.merge.review') }}" class="row g-2 align-items-end">
            <input type="hidden" name="subject" value="{{ $subject }}">
            <input type="hidden" name="source" value="{{ $sourceId }}">
            <div class="col">
                <label class="form-label" for="merge-target-{{ $subject }}">Keep this record</label>
                <select id="merge-target-{{ $subject }}" name="target" class="form-select" required>
                    <option value="">Choose&hellip;</option>
                    @foreach ($targets as $target)
                        <option value="{{ $target->id }}">{{ $subject === 'person' ? $target->name() : $target->displayName() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn"><x-tabler.icon name="git-merge" /> Review merge</button>
            </div>
        </form>
    </div>
</div>
