@php
    $approvalEvents = $repairOrder->approvalEvents ?? collect();
@endphp
<div class="card" data-ro-authorization-history>
    <div class="card-header py-2">
        <h3 class="card-title">Authorization history</h3>
    </div>
    <div class="list-group list-group-flush">
        @forelse ($approvalEvents as $approvalEvent)
            @php
                $revocation = $approvalEvent->revocation;
                $approvalHeadline = App\Ark\Operations\Approvals\ApprovalEventStaffPresentation::headline($approvalEvent);
                $recordedAmountCents = App\Ark\Operations\Approvals\ApprovalEventStaffPresentation::recordedAmountCents($approvalEvent);
            @endphp
            <div class="list-group-item">
                <div class="d-flex align-items-start justify-content-between gap-3">
                    <div class="min-w-0">
                        <div class="fw-semibold">{{ $approvalHeadline }}</div>
                        <div class="small text-secondary">
                            {{ $approvalEvent->approved_by ?: 'Customer' }}
                            · {{ $approvalEvent->approved_at?->timezone(config('app.display_timezone'))->format('M j, Y g:i A') ?? 'time not recorded' }}
                        </div>
                    </div>
                    @if ($revocation)
                        <span class="badge bg-yellow-lt">Revoked</span>
                    @elseif ($recordedAmountCents > 0 && auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::FinancialView->value))
                        <span class="fw-semibold ark-money">{{ $totals->format($recordedAmountCents) }}</span>
                    @endif
                </div>
            </div>
        @empty
            <div class="list-group-item small text-secondary">
                No customer approval has been recorded yet.
            </div>
        @endforelse
    </div>
    <div class="card-footer">
        <a href="#auth" class="btn btn-sm" data-ro-view-authorization>View authorization</a>
    </div>
</div>
