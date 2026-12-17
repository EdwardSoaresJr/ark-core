<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Financial\BalanceDueCalculator;
use App\Ark\Operations\Financial\FinancialPositionProjection;
use App\Ark\Operations\Payments\CardPresentCaptureProjection;
use App\Ark\Operations\Payments\CreateCustomerPayTokenAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Contracts\View\View;

class RepairOrderPortalPaymentPreviewController
{
    public function __invoke(
        RepairOrder $repairOrder,
        BalanceDueCalculator $balanceDue,
        CardPresentCaptureProjection $capture,
        CreateCustomerPayTokenAction $payTokens,
        PortalVehicleRecordsLink $vehicleRecordsLink,
    ): View {
        $repairOrder->loadMissing(['customer', 'vehicle']);

        $position = FinancialPositionProjection::for($repairOrder);
        $invoice = $balanceDue->issuedInvoice($repairOrder);

        abort_unless($position->hasIssuedFinalInvoice() && $invoice !== null, 404);
        if ($position->customerOwesTodayCents > 0) {
            abort_unless($capture->portalPayEnabled(), 503);
        }

        $token = $payTokens->execute($repairOrder, $invoice, forStaffPreview: true);
        if ($position->customerOwesTodayCents < 1) {
            return view('portal.invoice-pay', [
                'payMode' => 'paid',
                'repairOrder' => $repairOrder,
                'invoice' => $invoice,
                'balanceDue' => '$0.00',
                'balanceDueCents' => 0,
                'balanceDueDecimal' => '0.00',
                'pageTitle' => 'Invoice paid',
                'amountLabel' => 'Remaining balance',
                'payButtonLabel' => 'Paid',
                'token' => $token->plainToken,
                'square' => $capture->publicConfig(),
                'vehicleRecordsLink' => $vehicleRecordsLink->forVehicle(null, $repairOrder->vehicle),
                'staffPreview' => true,
                'paidConfirmation' => true,
                'receiptUrl' => route('portal.invoice-pay.receipt', ['token' => $token->plainToken]),
            ]);
        }

        return view('portal.invoice-pay', [
            'payMode' => 'invoice',
            'repairOrder' => $repairOrder,
            'invoice' => $invoice,
            'balanceDue' => $position->projectedBalanceLabel(),
            'balanceDueCents' => $position->customerOwesTodayCents,
            'balanceDueDecimal' => number_format($position->customerOwesTodayCents / 100, 2, '.', ''),
            'pageTitle' => 'Pay your invoice',
            'amountLabel' => 'Balance due',
            'payButtonLabel' => 'Pay '.$position->projectedBalanceLabel(),
            'token' => $token->plainToken,
            'square' => $capture->publicConfig(),
            'vehicleRecordsLink' => $vehicleRecordsLink->forVehicle(null, $repairOrder->vehicle),
            'staffPreview' => true,
        ]);
    }
}
