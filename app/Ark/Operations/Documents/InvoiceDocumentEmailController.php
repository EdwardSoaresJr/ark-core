<?php

namespace App\Ark\Operations\Documents;

use App\Ark\Operations\Directory\Routing\RoutingPurpose;
use App\Ark\Operations\Directory\Routing\RecipientRoutingResolver;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcurrency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class InvoiceDocumentEmailController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        InvoiceDocumentEmailDelivery $delivery,
        RepairOrderConcurrency $concurrency,
        RecipientRoutingResolver $recipients,
    ): RedirectResponse {
        $concurrency->guardWithoutHolding($request, $repairOrder);

        $data = $request->validate([
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);

        // Optional, explicit: only when the sender picked the suggested contact. Otherwise unchanged.
        $suggested = $recipients->requestedSuggestion($request, $repairOrder, RoutingPurpose::Invoice);
        $recipientEmail = $suggested?->email
            ?? strtolower(trim($data['email'] ?? $repairOrder->customer->email ?? ''));

        if ($recipientEmail === '') {
            throw ValidationException::withMessages([
                'email' => 'Add a customer email on file or enter one to send the invoice.',
            ])->redirectTo($this->redirectBack($request, $repairOrder));
        }

        try {
            $delivery->send(
                $repairOrder,
                $request->user(),
                $recipientEmail,
                $data['message'] ?? null,
            );
        } catch (EstimatePdfUnavailableException) {
            return redirect()
                ->to($this->redirectBack($request, $repairOrder))
                ->with('status', 'Invoice email failed. The PDF could not be generated - check Chromium runtime support.');
        } catch (\RuntimeException $exception) {
            throw ValidationException::withMessages([
                'email' => $exception->getMessage(),
            ])->redirectTo($this->redirectBack($request, $repairOrder));
        }

        return redirect()
            ->to($this->redirectBack($request, $repairOrder))
            ->with('status', 'Invoice emailed to '.($suggested?->emailPreview() ?? $recipientEmail).'.');
    }

    private function redirectBack(Request $request, RepairOrder $repairOrder): string
    {
        $intended = $request->headers->get('referer');

        if (is_string($intended) && $intended !== '') {
            return $intended;
        }

        return route('operations.repair-orders.show', $repairOrder);
    }
}
