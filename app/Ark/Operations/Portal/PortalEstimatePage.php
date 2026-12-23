<?php

namespace App\Ark\Operations\Portal;

use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Documents\EstimateDocument;
use App\Ark\Operations\Documents\EstimateDocumentService;
use App\Ark\Operations\Evidence\EvidenceProjection;
use App\Ark\Operations\Evidence\RecordEvidenceCustomerPresentedAction;
use App\Ark\Operations\Financial\RepairOrderDepositPolicy;
use App\Ark\Operations\Payments\CardPresentCaptureProjection;
use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\RepairOrders\BillableWorkReadiness;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

final class PortalEstimatePage
{
    public function __construct(
        private readonly RecordPortalEstimateViewAction $recordView,
        private readonly PortalEstimateSnapshot $snapshot,
        private readonly PortalEstimateAuthorization $authorization,
        private readonly EstimateDocumentService $documents,
        private readonly CardPresentCaptureProjection $capture,
        private readonly PortalVehicleRecordsLink $vehicleRecordsLink,
        private readonly PortalEstimatePreparedOn $preparedOn,
        private readonly PortalEstimateDepositProjection $depositProjection,
        private readonly EvidenceProjection $evidenceProjection,
        private readonly RecordEvidenceCustomerPresentedAction $recordEvidencePresented,
        private readonly BillableWorkReadiness $billableWorkReadiness,
        private readonly CustomerEstimatePresentation $presentation,
    ) {}

    public function shouldRecordCustomerView(Request $request): bool
    {
        if (! PortalCustomerViewGate::shouldRecordCustomerView($request)) {
            return false;
        }

        $user = $request->user();

        if ($user === null) {
            return true;
        }

        return ! $user->can(ArkCapability::RepairOrdersManage->value);
    }

    /**
     * A staff preview passes no access token, only the repair order: nothing is created, recorded, or
     * submittable, and evidence and the PDF open through staff routes.
     */
    public function render(
        ?EstimateAccessToken $accessToken,
        ?string $plainToken,
        bool $recordCustomerView,
        bool $staffPreview = false,
        ?RepairOrder $previewRepairOrder = null,
    ): View {
        if ($accessToken === null && ! ($staffPreview && ! $recordCustomerView && $previewRepairOrder !== null)) {
            throw new \InvalidArgumentException('Only a staff preview renders the estimate without an access token.');
        }

        if ($recordCustomerView && $accessToken->last_viewed_at === null) {
            $repairOrderForView = $accessToken->repairOrder()->firstOrFail();
            $this->recordView->execute($repairOrderForView, $accessToken);
        }

        if ($recordCustomerView) {
            $accessToken->forceFill(['last_viewed_at' => now()])->save();
            $accessToken = $accessToken->fresh();
        }

        $repairOrder = ($accessToken !== null ? $accessToken->repairOrder() : RepairOrder::query()->whereKey($previewRepairOrder->getKey()))
            ->with(['customer', 'vehicle', 'concerns', 'approvalEvents'])
            ->firstOrFail();

        /** @var Customer|null $portalCustomer */
        $portalCustomer = Auth::guard('portal')->user();

        $depositState = $this->depositProjection->forAccessToken(
            $repairOrder,
            $accessToken,
            session('portal_authorization'),
        );
        $portalAuthorization = $depositState['portalAuthorization'];
        $authorizationFromSession = $depositState['authorizationFromSession'];
        $depositCollected = $depositState['depositCollected'];
        $payingRemaining = $depositState['payingRemaining'];
        $collectionSummary = $depositState['collectionSummary'];
        $paymentNotice = $depositState['paymentNotice'];
        $paymentEligibility = $depositState['paymentEligibility'] ?? null;

        $snapshot = $this->presentation->customerSnapshot($repairOrder, $staffPreview);
        $document = EstimateDocument::query()
            ->where('repair_order_id', $repairOrder->id)
            ->where('document_type', 'estimate')
            ->first();

        $customerCanAuthorize = $this->presentation->canCustomerAuthorize($repairOrder);
        $pendingConcerns = $staffPreview
            ? ($customerCanAuthorize ? $this->authorization->pendingRecommendedConcerns($repairOrder) : collect())
            : $this->presentation->pendingPresentedConcerns($repairOrder);
        $canAuthorize = $customerCanAuthorize && (! $staffPreview || $this->authorization->canAuthorize($repairOrder));
        $revision = $this->presentation->currentRevision($repairOrder);

        // Existing tokens must not expose newly unresolved billable work as a legitimate quote.
        $customerFacingBlocked = false;
        $customerFacingBlockReasons = [];
        if (! $staffPreview && $accessToken !== null) {
            try {
                $this->billableWorkReadiness->assertRepairOrderReadyForCustomerEstimate($repairOrder);
            } catch (ValidationException $e) {
                $customerFacingBlocked = true;
                $customerFacingBlockReasons = array_values($e->errors()['unresolved_work'] ?? [$e->getMessage()]);
                $canAuthorize = false;
            }
        }

        $customerEvidence = $this->evidenceProjection
            ->forRepairOrder($repairOrder, customerFacing: true)
            ->map(function (array $row) use ($plainToken, $repairOrder): array {
                $row['url'] = $plainToken !== null
                    ? route('portal.estimates.evidence.show', ['token' => $plainToken, 'evidence' => $row['id']])
                    : route('operations.repair-orders.evidence.show', ['repairOrder' => $repairOrder, 'evidence' => $row['id']]);

                return $row;
            });
        $evidenceByConcern = [];
        $generalEvidence = $customerEvidence->filter(
            fn (array $row): bool => ($row['attachable_kind'] ?? null) === 'repair_order'
                || ($row['filter'] ?? '') === 'general',
        )->values();
        foreach ($customerEvidence as $row) {
            if (($row['attachable_kind'] ?? null) === 'concern' && isset($row['attachable_id'])) {
                $evidenceByConcern[(int) $row['attachable_id']][] = $row;
            }
        }

        if ($recordCustomerView && $customerEvidence->isNotEmpty()) {
            $presented = \App\Ark\Operations\Evidence\Evidence::query()
                ->whereIn('id', $customerEvidence->pluck('id')->all())
                ->get();
            $this->recordEvidencePresented->handle($repairOrder, $presented);
        }

        $customer = $repairOrder->customer;
        $snapshotCustomer = is_array($snapshot['customer'] ?? null) ? $snapshot['customer'] : [];
        $customerFirstName = $customer?->isBusiness()
            ? trim((string) ($snapshotCustomer['business_name'] ?? $snapshotCustomer['name'] ?? $customer->business_name ?? ''))
            : trim((string) ($snapshotCustomer['first_name'] ?? $customer?->first_name ?? ''));

        return view('portal.estimate', [
            'repairOrder' => $repairOrder,
            'snapshot' => $snapshot,
            'customerEvidence' => $customerEvidence,
            'evidenceByConcern' => $evidenceByConcern,
            'generalEvidence' => $generalEvidence,
            'evidenceToken' => $plainToken,
            'preparedOn' => $this->preparedOn->label($repairOrder),
            'token' => $plainToken,
            // Live estimate PDFs must not present incomplete work as an established quote.
            // Issued/frozen invoice PDFs are served via vehicle records, not this live estimate link.
            'estimatePdfAvailable' => ! $customerFacingBlocked
                && $this->presentation->customerMayReceiveEstimatePdf($repairOrder),
            'authorizationMode' => $canAuthorize
                ? $this->authorization->authorizationMode($repairOrder)
                : \App\Ark\Operations\Portal\PortalEstimateAuthorizationMode::None,
            'canAuthorize' => $canAuthorize,
            'presentationRevisionId' => $revision?->id,
            'presentationFingerprint' => $revision?->fingerprint,
            'customerFacingBlocked' => $customerFacingBlocked,
            'customerFacingBlockReasons' => $customerFacingBlockReasons,
            'pendingConcerns' => $pendingConcerns,
            'authorizationForm' => $canAuthorize
                ? PortalEstimateAuthorizationFormProjection::fromSnapshotAndPendingConcerns($snapshot, $pendingConcerns)
                : null,
            'presentedConcerns' => $this->authorization->presentedConcerns($repairOrder),
            'latestRecordedApproval' => $this->authorization->latestRecordedApproval($repairOrder),
            'presentedWorkIsFullyApproved' => $this->authorization->presentedWorkIsFullyApproved($repairOrder),
            'approvedWorkAwaitingApproval' => $this->authorization->approvedWorkAwaitingApproval($repairOrder),
            'approvedWorkRemovedSinceApproval' => $this->authorization->approvedWorkRemovedSinceApproval($repairOrder),
            'portalAuthorization' => $portalAuthorization,
            'authorizationFromSession' => $authorizationFromSession,
            'depositEnabled' => $this->capture->portalPayEnabled()
                && app(RepairOrderDepositPolicy::class)->projectedRequiredDepositCents($repairOrder) > 0,
            'depositCollected' => $depositCollected,
            'payingRemaining' => $payingRemaining,
            'collectionSummary' => $collectionSummary,
            'paymentNotice' => $paymentNotice,
            'paymentEligibility' => $paymentEligibility,
            'square' => $this->portalEstimatePublicConfig($this->capture->publicConfig(), $plainToken),
            'customerName' => $customer?->name ?? 'Customer',
            'customerFirstName' => $customerFirstName !== '' ? $customerFirstName : null,
            'shopDisplayName' => ShopSettings::current()->displayName(),
            'shopHeadline' => null,
            'customerStatusLabel' => $this->presentation->customerStatusLabel($repairOrder),
            'presentationAwaitsShopUpdate' => ! $staffPreview && $this->presentation->presentedScopeAwaitsShopUpdate($repairOrder),
            'signatureRequired' => ShopSettings::current()->portalSignatureRequired(),
            'authorizationLanguage' => ShopSettings::current()->authorizationLanguage(),
            'staffPreview' => $staffPreview,
            'vehicleRecordsLink' => $this->vehicleRecordsLink->forVehicle($portalCustomer, $repairOrder->vehicle),
        ]);
    }

    /**
     * Hosted Elements sessions for customers must not call staff /app routes.
     * When Platform advertises an Elements session URL, scope it to this estimate token.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function portalEstimatePublicConfig(array $config, ?string $plainToken): array
    {
        if (! is_string($plainToken) || $plainToken === '') {
            return $config;
        }

        if (filled($config['elementsSessionUrl'] ?? null) || filled($config['elementsSdkUrl'] ?? null)) {
            $config['elementsSessionUrl'] = '/portal/estimates/'.$plainToken.'/elements-session';
        }

        return $config;
    }
}
