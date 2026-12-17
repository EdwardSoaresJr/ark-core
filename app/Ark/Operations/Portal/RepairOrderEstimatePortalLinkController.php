<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Presentation\PresentEstimateAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RepairOrderEstimatePortalLinkController
{
    public function __invoke(
        RepairOrder $repairOrder,
        CreateOrReuseEstimateAccessTokenAction $tokens,
        PresentEstimateAction $present,
    ): JsonResponse {
        $repairOrder->loadMissing('customer');

        abort_unless($repairOrder->customer !== null, 422, 'Repair order does not have a customer.');
        abort_unless($repairOrder->lines()->exists(), 422, 'Add estimate lines before sharing a portal link.');
        abort_unless(
            ! $repairOrder->outgoingEstimateIsDraftOnly(),
            422,
            RepairOrder::ESTIMATE_SEND_DRAFT_ONLY_MESSAGE,
        );

        try {
            $present->execute($repairOrder, request()->user());
        } catch (ValidationException $exception) {
            abort(422, $exception->errors()['estimate'][0] ?? $exception->getMessage());
        } catch (RuntimeException $exception) {
            abort(422, $exception->getMessage());
        }

        $accessToken = $tokens->execute($repairOrder, request()->user());
        $url = route('portal.estimates.show', ['token' => $accessToken->plainToken]);

        return response()->json([
            'url' => $url,
            'token_reused' => $accessToken->reused,
        ]);
    }
}
