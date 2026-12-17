<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Models\User;
use Illuminate\Support\Str;
use RuntimeException;

final class CreateOrReuseEstimateAccessTokenAction
{
    public function __construct(
        private readonly BillableWorkReadiness $billableWorkReadiness,
        private readonly CustomerEstimatePresentation $presentation,
    ) {}

    public function execute(
        RepairOrder $repairOrder,
        ?User $actor = null,
        ?int $expiresInDays = null,
        bool $forStaffPreview = false,
    ): EstimateAccessTokenResult {
        if ($forStaffPreview) {
            $plainToken = Str::random(64);

            $previewToken = EstimateAccessToken::query()->create([
                'repair_order_id' => $repairOrder->id,
                'token_hash' => EstimateAccessToken::hashPlainToken($plainToken),
                'expires_at' => now()->addHour(),
                'created_by_user_id' => $actor?->id,
            ]);

            return new EstimateAccessTokenResult($previewToken, $plainToken, reused: false);
        }

        $repairOrder->refresh();
        $this->billableWorkReadiness->assertRepairOrderReadyForCustomerEstimate($repairOrder);

        if (! $this->presentation->customerMayReviewEstimate($repairOrder)) {
            throw new RuntimeException('Present the estimate before creating a customer link.');
        }

        if ($actor === null && $this->customerAccessWasRevokedWithoutReplacement($repairOrder)) {
            throw new RuntimeException('Customer access was revoked. A staff member must share a replacement link.');
        }

        $hadActiveCustomerTokens = $this->hasActiveCustomerTokens($repairOrder);

        $plainToken = Str::random(64);

        $token = EstimateAccessToken::query()->create([
            'repair_order_id' => $repairOrder->id,
            'token_hash' => EstimateAccessToken::hashPlainToken($plainToken),
            'expires_at' => $expiresInDays !== null ? now()->addDays($expiresInDays) : null,
            'created_by_user_id' => $actor?->id,
        ]);

        return new EstimateAccessTokenResult($token, $plainToken, reused: $hadActiveCustomerTokens);
    }

    private function customerAccessWasRevokedWithoutReplacement(RepairOrder $repairOrder): bool
    {
        $hasRevoked = EstimateAccessToken::query()
            ->where('repair_order_id', $repairOrder->id)
            ->whereNotNull('revoked_at')
            ->exists();

        return $hasRevoked && ! $this->hasActiveCustomerTokens($repairOrder);
    }

    private function hasActiveCustomerTokens(RepairOrder $repairOrder): bool
    {
        return EstimateAccessToken::query()
            ->where('repair_order_id', $repairOrder->id)
            ->whereNull('revoked_at')
            ->where(function ($query): void {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            })
            ->exists();
    }
}
