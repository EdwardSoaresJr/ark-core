@php
    $canPresent = auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value) ?? false;
    $reviewRequired = $presentationReviewRequired ?? false;
    $explanation = $presentationReviewExplanation ?? null;
    $revision = $presentationRevision ?? null;
    $eligibleIds = $presentationEligibleConcernIds ?? [];
    $eligibleConcerns = $repairOrder->concerns->filter(
        fn ($concern): bool => in_array((int) $concern->id, $eligibleIds, true),
    );
@endphp

@if ($canPresent && ($reviewRequired || $revision === null) && $repairOrder->lines->isNotEmpty() && ! ($isTerminal ?? false))
    <div class="alert alert-warning" role="status" data-estimate-presentation-recovery>
        <p class="fw-bold mb-1">Customer visibility needs review</p>
        <p class="mb-2">{{ $explanation ?? 'Recommended work is not yet presented to the customer. Review the eligible scope and present it before sharing a customer link.' }}</p>
        @if ($eligibleConcerns->isNotEmpty())
            <ul class="small mb-2">
                @foreach ($eligibleConcerns as $concern)
                    <li>{{ $concern->summary }} · {{ $concern->disposition?->value }}</li>
                @endforeach
            </ul>
        @endif
        <form method="post" action="{{ route('operations.repair-orders.estimate-presentation.store', $repairOrder) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-sm btn-primary">{{ $revision === null ? 'Request Approval' : 'Re-present estimate' }}</button>
        </form>
        <form method="post" action="{{ route('operations.repair-orders.customer-access.revoke', $repairOrder) }}" class="d-inline ms-2">
            @csrf
            <button type="submit" class="btn btn-sm">Revoke customer access</button>
        </form>
        <p class="small text-secondary mt-2 mb-0">{{ $revision === null ? 'Request Approval presents the eligible scope.' : 'Re-presenting confirms the current eligible scope.' }} It does not send a text or email.</p>
    </div>
@elseif ($canPresent && $revision !== null && ! ($isTerminal ?? false))
    <div class="alert alert-light border" role="status" data-estimate-presentation-current>
        <p class="mb-2">Presented revision {{ $revision->revision_number }} is the customer-facing commercial version.</p>
        <form method="post" action="{{ route('operations.repair-orders.estimate-presentation.store', $repairOrder) }}" class="d-inline">
            @csrf
            <button type="submit" class="btn btn-sm">Re-present estimate</button>
        </form>
        <form method="post" action="{{ route('operations.repair-orders.customer-access.revoke', $repairOrder) }}" class="d-inline ms-2">
            @csrf
            <button type="submit" class="btn btn-sm">Revoke customer access</button>
        </form>
    </div>
@endif
