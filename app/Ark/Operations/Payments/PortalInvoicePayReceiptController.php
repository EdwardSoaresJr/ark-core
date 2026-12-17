<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Operations\Financial\CustomerPaymentReceipt;
use App\Ark\Operations\Financial\RepairOrderLedgerEntry;
use Brick\Money\Money;
use Illuminate\Contracts\View\View;

final class PortalInvoicePayReceiptController
{
    public function __invoke(
        string $token,
        ResolveCustomerPayTokenAction $resolve,
    ): View {
        $accessToken = $resolve->execute($token, touchUsage: false);
        abort_unless($accessToken !== null, 404);

        $repairOrder = $accessToken->repairOrder()->with(['customer', 'vehicle'])->firstOrFail();
        $receiptIds = RepairOrderLedgerEntry::query()
            ->where('repair_order_id', $repairOrder->id)
            ->whereNotNull('customer_payment_receipt_id')
            ->whereNull('voided_at')
            ->pluck('customer_payment_receipt_id');

        $receipt = CustomerPaymentReceipt::query()
            ->whereIn('id', $receiptIds)
            ->where('customer_id', $repairOrder->customer_id)
            ->whereNull('voided_at')
            ->latest('id')
            ->first();

        abort_unless($receipt !== null, 404);

        $invoiceBalance = $repairOrder->balanceDue()->balanceDueCents;
        $returnToPayment = $accessToken->isDepositRequest()
            ? (int) $accessToken->amount_cents > 0 && ! $repairOrder->isTerminal()
            : $invoiceBalance > 0;

        $capture = \App\Ark\Operations\Payments\Capture\PaymentCaptureAttempt::query()
            ->where('customer_payment_receipt_id', $receipt->id)
            ->orderByDesc('id')
            ->first();
        $processorLabel = null;
        $provider = strtolower((string) ($capture?->provider ?? ''));
        if (in_array($provider, ['forward', 'vizipay'], true)) {
            $processorLabel = 'ARK Pay · Card';
        } elseif ($provider === 'square') {
            $processorLabel = 'Square · Card';
        } else {
            $gateway = \App\Ark\Operations\Payments\PaymentGatewayAttempt::query()
                ->where('ledger_entry_id', $receipt->ledgerEntries()->orderBy('id')->value('id'))
                ->where('status', \App\Ark\Operations\Payments\PaymentGatewayAttemptStatus::Completed->value)
                ->orderByDesc('id')
                ->first();
            $processorLabel = $gateway?->gateway === \App\Ark\Operations\Payments\PaymentGateway::Square
                ? 'Square · Card'
                : \App\Ark\Operations\Financial\ManualPaymentMethods::label($receipt->payment_method);
        }

        return view('portal.payment-receipt', [
            'repairOrder' => $repairOrder,
            'receipt' => $receipt,
            'amount' => Money::ofMinor((int) $receipt->amount_cents, 'USD')->formatTo('en_US'),
            'token' => $token,
            'returnToPayment' => $returnToPayment,
            'processorLabel' => $processorLabel,
            'remainingBalance' => Money::ofMinor(max(0, $invoiceBalance), 'USD')->formatTo('en_US'),
            'creditDue' => $invoiceBalance < 0
                ? Money::ofMinor(abs($invoiceBalance), 'USD')->formatTo('en_US')
                : null,
        ]);
    }
}
