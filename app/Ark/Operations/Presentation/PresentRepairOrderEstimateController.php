<?php

namespace App\Ark\Operations\Presentation;

use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class PresentRepairOrderEstimateController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        PresentEstimateAction $present,
    ): JsonResponse|RedirectResponse {
        abort_unless($request->user() !== null, 403);

        try {
            $revision = $present->execute($repairOrder, $request->user());
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors($exception->errors());
        } catch (RuntimeException $exception) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }

            return back()->withErrors(['presentation' => $exception->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'presented' => true,
                'presentation_revision_id' => $revision->id,
                'fingerprint' => $revision->fingerprint,
                'sent' => false,
            ]);
        }

        return back()->with('status', 'Customer approval scope is ready. No message was sent.');
    }
}
