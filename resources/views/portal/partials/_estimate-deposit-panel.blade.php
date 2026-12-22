@props([
    'token',
    'portalAuthorization',
    'square',
    'staffPreview' => false,
    'eligibility' => [],
    'class' => '',
])

@php
    $eligibility = is_array($eligibility) ? $eligibility : [];
    $chargeLabel = $eligibility['charge_label'] ?? ($portalAuthorization['deposit_amount'] ?? null);
    $actionLabel = $eligibility['action_label'] ?? ('Pay '.$chargeLabel);
    $voluntary = (bool) ($eligibility['voluntary'] ?? false);
@endphp

<section
    id="portal-estimate-deposit"
    class="portal-estimate-pay {{ $class }}"
    x-data="arkPortalEstimatePaymentGate()"
>
    <div class="portal-estimate-pay__header">
        <p class="portal-estimate-pay__eyebrow">{{ $voluntary ? 'Advance payment' : 'Payment' }}</p>
        <h2 class="portal-estimate-pay__title">{{ $voluntary ? 'Pay toward approved repairs' : 'Pay requested deposit' }}</h2>
        @if (filled($chargeLabel))
            <p class="portal-estimate-pay__body">{{ $voluntary ? 'Amount available' : 'Deposit due' }} {{ $chargeLabel }}</p>
        @endif
    </div>

    <div class="portal-estimate-pay__body-wrap">
        @if ($staffPreview)
            <p class="portal-estimate-pay__note">
                Card payment is disabled in staff preview. Open the shared customer estimate link to collect payment.
            </p>
        @else
            <button
                type="button"
                class="portal-estimate-pay__cta"
                x-show="! open"
                @click="openPayment()"
            >
                {{ $actionLabel }}
            </button>

            <div
                x-show="open"
                x-cloak
                x-data="arkPortalEstimateDeposit({
                    initiateUrl: @js(parse_url(route('portal.estimates.deposits.store', ['token' => $token]), PHP_URL_PATH)),
                    completeUrlTemplate: @js(parse_url(route('portal.estimates.deposits.complete', ['token' => $token, 'attempt' => '__ATTEMPT__']), PHP_URL_PATH)),
                    approvalId: @js($portalAuthorization['approval_id']),
                    square: @js($square),
                    deferStart: true,
                })"
                @portal-estimate-pay-open.window="start ? start() : boot()"
            >
                <div x-ref="cardMount" class="portal-estimate-pay__card"></div>

                <button
                    type="button"
                    class="portal-estimate-pay__submit"
                    :disabled="busy || ! attempt"
                    @click="submitPayment()"
                >
                    <span x-show="! busy">{{ $actionLabel }} {{ $chargeLabel }}</span>
                    <span x-show="busy" x-cloak>Processing…</span>
                </button>

                <p x-show="message" x-text="message" x-cloak class="portal-estimate-pay__success" aria-live="polite"></p>
                <p x-show="error" x-text="error" x-cloak class="portal-estimate-pay__error" aria-live="assertive"></p>
            </div>
        @endif
    </div>
</section>
