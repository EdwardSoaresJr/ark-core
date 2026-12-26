@php
    use App\Ark\Operations\Payments\CardPresentCaptureProjection;

    $requestedCents = (int) ($financial['depositRequestedCents'] ?? 0);
    $waived = (bool) ($financial['depositWaived'] ?? false);
    $capture = app(CardPresentCaptureProjection::class);
    $portalPayEnabled = $capture->portalPayEnabled();
    $canCopy = $requestedCents > 0 && ! $waived && $portalPayEnabled;
@endphp

@if ($requestedCents > 0 && ! $waived)
    <div
        class="d-flex flex-column gap-2"
        data-deposit-link-actions
        x-data="arkDepositLinkActions({
            copyUrl: @js(route('operations.repair-orders.deposit-portal-link', $repairOrder)),
            canCopy: @js($canCopy),
            linkBlockReason: @js(! $portalPayEnabled ? 'Customer portal payments are not enabled.' : null),
        })"
    >
        <button
            type="button"
            class="btn btn-outline-primary btn-sm"
            data-ops-deposit-manage-open="deposit-manage-template-{{ $repairOrder->repair_order_id }}"
        >
            Update Deposit
        </button>

        @if ($canCopy)
            <button type="button" class="btn btn-outline-primary btn-sm" :disabled="copying" @click="copyLink()">
                <span x-show="! copying && ! copied">Copy Payment Link</span>
                <span x-show="copying" x-cloak>Copying…</span>
                <span x-show="copied" x-cloak>Copied</span>
            </button>
            <p class="small text-secondary mb-0">Copy the payment link here. Customer delivery stays in the shop Communications workspace.</p>
        @else
            <div class="small text-secondary" data-deposit-link-unavailable>
                Payment link unavailable.
                Customer portal payments are not enabled.
            </div>
        @endif

        <div x-show="message" x-cloak class="alert mb-0 py-2" :class="failed ? 'alert-danger' : 'alert-success'" :role="failed ? 'alert' : 'status'">
            <div class="small" x-text="message"></div>
        </div>
    </div>
@endif
