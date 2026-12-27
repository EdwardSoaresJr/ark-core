@php
    use App\Ark\Operations\RepairOrders\RecommendationPresentation;
    use App\Ark\Operations\RepairOrders\RecommendationPriority;

    $fieldName = $fieldName ?? 'recommendation_posture';
    $selectedPriority = $selectedPriority ?? null;
    $informationOnly = (bool) ($informationOnly ?? false);
    $selected = $informationOnly
        ? RecommendationPresentation::INFORMATION_ONLY
        : ($selectedPriority instanceof RecommendationPriority ? $selectedPriority->value : (is_string($selectedPriority) ? $selectedPriority : ''));
    $inputId = $inputId ?? $fieldName;
    $selectClass = $selectClass ?? 'form-select';
    $allowEmpty = $allowEmpty ?? true;
@endphp

<select id="{{ $inputId }}" name="{{ $fieldName }}" class="{{ $selectClass }}">
    @if ($allowEmpty)
        <option value="" @selected($selected === '' || $selected === null)>No Priority</option>
    @endif
    @foreach (RecommendationPriority::cases() as $priority)
        <option value="{{ $priority->value }}" @selected($selected === $priority->value)>{{ $priority->staffLabel() }}</option>
    @endforeach
    <option value="information_only" @selected($selected === 'information_only')>Information Only</option>
</select>
