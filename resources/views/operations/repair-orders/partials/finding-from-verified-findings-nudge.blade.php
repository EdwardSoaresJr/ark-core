@php
    use App\Ark\Operations\Inspections\InspectionCaptureLinks;

    $canRecordFinding = InspectionCaptureLinks::canRecord(auth()->user(), $repairOrder);
@endphp

@if ($canRecordFinding)
    <p class="small text-secondary mt-2 mb-0">
        Faster with evidence?
        <a href="{{ InspectionCaptureLinks::captureUrl($repairOrder, $concern->id) }}">Open Inspection</a>
        - photo and measurement beat prose alone.
    </p>
@endif
