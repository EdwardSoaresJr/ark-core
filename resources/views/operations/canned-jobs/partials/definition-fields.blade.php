@php
    $lines = $payload['lines'] ?? [];
@endphp

<div class="row g-3">
    <div class="col-12">
        <label for="canned-job-title" class="form-label required">Title</label>
        <input id="canned-job-title" type="text" name="title" value="{{ $payload['title'] ?? '' }}" required maxlength="191" class="form-control">
    </div>
    <div class="col-12">
        <label for="canned-job-description" class="form-label">Description</label>
        <input id="canned-job-description" type="text" name="description" value="{{ $payload['description'] ?? '' }}" maxlength="1000" class="form-control">
    </div>
    <div class="col-12">
        <label for="canned-job-note" class="form-label">Internal Note</label>
        <textarea id="canned-job-note" name="internal_note" rows="2" maxlength="2000" class="form-control">{{ $payload['internal_note'] ?? '' }}</textarea>
    </div>
    <div class="col-12 col-md-6">
        <label for="canned-job-priority" class="form-label">Priority</label>
        @include('operations.repair-orders.partials.recommendation-priority-select', [
            'selectedPriority' => $payload['recommendation_posture'] ?? null,
            'informationOnly' => ($payload['recommendation_posture'] ?? null) === 'information_only',
            'inputId' => 'canned-job-priority',
            'selectClass' => 'form-select',
        ])
    </div>
    @if (($schemaReady ?? false) && ($showCategory ?? false))
        <div class="col-12 col-md-6">
            @include('operations.canned-jobs.partials.category-select', [
                'schemaReady' => true,
                'activeCategories' => $activeCategories ?? [],
                'selected' => $payload['category_id'] ?? null,
                'includeArchivedCurrent' => $includeArchivedCurrent ?? false,
                'currentCategory' => $currentCategory ?? null,
            ])
        </div>
    @endif
    <div class="col-12 col-md-6">
        <label for="canned-job-intent" class="form-label">Work Type</label>
        @include('operations.repair-orders.partials.recommendation-intent-select', [
            'selected' => $payload['recommendation_intent'] ?? 'maintenance',
            'inputId' => 'canned-job-intent',
            'selectClass' => 'form-select',
        ])
    </div>
</div>

<div
    class="mt-4"
    x-data="{
        lines: @js(array_values($lines)),
        canPrice: @js((bool) $canPrice),
        addLine() {
            this.lines.push({ type: 'labor', description: '', quantity: '1.00', unit_price: '', part_cost: '' });
        },
        removeLine(index) {
            if (this.lines.length <= 1) {
                return;
            }
            this.lines.splice(index, 1);
        },
    }"
>
    <div class="d-flex align-items-center justify-content-between mb-2">
        <div class="subheader mb-0">Lines</div>
        <button type="button" class="btn btn-sm" @click="addLine()">+ Line</button>
    </div>
    <template x-for="(line, index) in lines" :key="line.id ?? index">
        <div class="row g-2 align-items-end border rounded p-2 mx-0 mb-2">
            <template x-if="line.id">
                <input type="hidden" :name="`lines[${index}][id]`" :value="line.id">
            </template>
            <div class="col-6 col-md-2">
                <label class="form-label" :for="`canned-job-line-${index}-type`">Type</label>
                <select :id="`canned-job-line-${index}-type`" :name="`lines[${index}][type]`" x-model="line.type" class="form-select">
                    <option value="labor">Labor</option>
                    <option value="part">Part</option>
                    <option value="fee">Fee</option>
                    <option value="note">Note</option>
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label" :for="`canned-job-line-${index}-description`">Description</label>
                <input :id="`canned-job-line-${index}-description`" type="text" :name="`lines[${index}][description]`" x-model="line.description" required class="form-control">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" :for="`canned-job-line-${index}-quantity`">Qty / Hours</label>
                <input :id="`canned-job-line-${index}-quantity`" type="number" step="0.01" min="0" :name="`lines[${index}][quantity]`" x-model="line.quantity" class="form-control">
            </div>
            <template x-if="canPrice">
                <div class="col-6 col-md-2">
                    <label class="form-label" :for="`canned-job-line-${index}-price`">Rate / Sell / Fee $</label>
                    <input :id="`canned-job-line-${index}-price`" type="text" inputmode="decimal" :name="`lines[${index}][unit_price]`" x-model="line.unit_price" class="form-control">
                </div>
            </template>
            <template x-if="canPrice">
                <div class="col-6 col-md-1">
                    <label class="form-label" :for="`canned-job-line-${index}-cost`">Cost $</label>
                    <input :id="`canned-job-line-${index}-cost`" type="text" inputmode="decimal" :name="`lines[${index}][part_cost]`" x-model="line.part_cost" class="form-control">
                </div>
            </template>
            <div class="col-6 col-md-1 text-end">
                <button type="button" class="btn btn-icon" aria-label="Remove Line" @click="removeLine(index)" :disabled="lines.length <= 1">×</button>
            </div>
        </div>
    </template>
</div>
