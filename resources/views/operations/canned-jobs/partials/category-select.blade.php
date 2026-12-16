@php
    $selected = $selected ?? null;
    $includeArchivedCurrent = $includeArchivedCurrent ?? false;
    $currentCategory = $currentCategory ?? null;
    $inputId = $inputId ?? 'canned-job-category';
    $allowEmpty = $allowEmpty ?? true;
@endphp

@if ($schemaReady ?? false)
    <label for="{{ $inputId }}" class="form-label">Category</label>
    <select id="{{ $inputId }}" name="category_id" class="form-select">
        @if ($allowEmpty)
            <option value="" @selected($selected === null || $selected === '')>Uncategorized</option>
        @endif
        @foreach ($activeCategories as $category)
            <option value="{{ $category->id }}" @selected((string) $selected === (string) $category->id)>{{ $category->name }}</option>
        @endforeach
        @if ($includeArchivedCurrent && $currentCategory && $currentCategory->isArchived())
            <option value="{{ $currentCategory->id }}" @selected((string) $selected === (string) $currentCategory->id)>{{ $currentCategory->name }} (Archived)</option>
        @endif
    </select>
@endif
