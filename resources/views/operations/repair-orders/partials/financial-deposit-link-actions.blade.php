@php
    use App\Ark\Operations\Messaging\RepairOrderConversationSendProjection;
    use App\Ark\Operations\Payments\CardPresentCaptureProjection;

    $requestedCents = (int) ($financial['depositRequestedCents'] ?? 0);
    $waived = (bool) ($financial['depositWaived'] ?? false);
    $capture = app(CardPresentCaptureProjection::class);
    $sendProjection = app(RepairOrderConversationSendProjection::class)->forRepairOrder($repairOrder, auth()->user());
    $depositSend = $sendProjection['deposit'] ?? [];
    $portalPayEnabled = $capture->portalPayEnabled();
    $linkBlockReason = $depositSend['send_block_reason'] ?? null;
    $canCopy = $requestedCents > 0 && ! $waived && $portalPayEnabled && $linkBlockReason === null;
    $canEmail = $canCopy && ($depositSend['can_email'] ?? false);
    $canSms = $canCopy && ($depositSend['can_sms'] ?? false);
    $requestedDecimal = $requestedCents > 0 ? number_format($requestedCents / 100, 2, '.', '') : '';
@endphp

@if ($requestedCents > 0 && ! $waived)
    <div
        class="d-flex flex-column gap-2"
        data-deposit-link-actions
        x-data="arkDepositLinkActions({
            copyUrl: @js(route('operations.repair-orders.deposit-portal-link', $repairOrder)),
            sendUrl: @js(route('operations.repair-orders.conversation-actions.send-deposit', $repairOrder)),
            amount: @js($requestedDecimal),
            csrf: @js(csrf_token()),
            canCopy: @js($canCopy),
            canEmail: @js($canEmail),
            canSms: @js($canSms),
            emailBlockReason: @js($depositSend['email_block_reason'] ?? null),
            smsBlockReason: @js($depositSend['sms_block_reason'] ?? null),
            linkBlockReason: @js($linkBlockReason ?? (! $portalPayEnabled ? 'Customer portal payments are not enabled.' : null)),
        })"
    >
        <button
            type="button"
            class="btn btn-outline-primary btn-sm"
            data-ops-deposit-manage-open="deposit-manage-template-{{ $repairOrder->repair_order_id }}"
        >
            Update deposit
        </button>

        @if ($canCopy)
            <button type="button" class="btn btn-outline-primary btn-sm" :disabled="copying" @click="copyLink()">
                <span x-show="! copying && ! copied">Copy payment link</span>
                <span x-show="copying" x-cloak>Copying…</span>
                <span x-show="copied" x-cloak>Copied</span>
            </button>
        @endif

        @if ($canEmail || $canSms)
            <div class="border rounded p-2">
                <div class="small fw-semibold mb-1">Send payment link</div>
                <p class="small text-secondary mb-2">Sending notifies the customer. It does not collect payment.</p>
                <div class="d-flex flex-column gap-1">
                    @if ($canEmail)
                        <button type="button" class="btn btn-sm btn-primary" :disabled="sending" @click="sendLink('email')">
                            Email payment link
                        </button>
                    @endif
                    @if ($canSms)
                        <button type="button" class="btn btn-sm btn-primary" :disabled="sending" @click="sendLink('sms')">
                            Text payment link
                        </button>
                    @endif
                </div>
            </div>
        @elseif (filled($linkBlockReason) || filled($depositSend['email_block_reason'] ?? null) || filled($depositSend['sms_block_reason'] ?? null))
            <div class="small text-secondary" data-deposit-link-unavailable>
                Payment link unavailable.
                {{ $linkBlockReason ?? ($depositSend['email_block_reason'] ?? $depositSend['sms_block_reason']) }}
            </div>
        @endif

        <div x-show="message" x-cloak class="alert mb-0 py-2" :class="failed ? 'alert-danger' : 'alert-success'" :role="failed ? 'alert' : 'status'">
            <div class="small" x-text="message"></div>
        </div>
    </div>
@endif
