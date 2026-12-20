<?php

namespace App\Ark\Operations\Documents;

use App\Ark\Operations\Communications\CommunicationEventRecorder;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Communications\OperationalCommunicationType;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\Events\OperationalEventRecorder;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Presentation\CustomerEstimatePresentation;
use App\Ark\Operations\Presentation\PresentEstimateAction;
use App\Ark\Operations\Portal\CreateOrReuseEstimateAccessTokenAction;
use App\Ark\Operations\RepairOrders\MarkEstimateAwaitingCustomerApprovalAction;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Installation\Mail\CustomerOutboundMail;
use App\Models\User;
use Brick\Money\Money;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class EstimateDocumentEmailDelivery
{
    public function __construct(
        private readonly EstimateDocumentService $documents,
        private readonly EstimateTotalsCalculator $calculator,
        private readonly OperationalEventRecorder $events,
        private readonly ConversationRecorder $conversations,
        private readonly CommunicationEventRecorder $communicationEvents,
        private readonly CreateOrReuseEstimateAccessTokenAction $estimateTokens,
        private readonly MarkEstimateAwaitingCustomerApprovalAction $markAwaitingApproval,
        private readonly CustomerOutboundMail $mail,
        private readonly PresentEstimateAction $presentEstimate,
        private readonly CustomerEstimatePresentation $presentation,
    ) {}

    /**
     * @return array{
     *     message: ConversationMessage,
     *     awaiting_approval: array{
     *         moved: bool,
     *         from_status: string,
     *         to_status: string|null,
     *         reason: string,
     *         blocking_message: string|null,
     *         toast: string|null,
     *     },
     * }
     */
    public function send(
        RepairOrder $repairOrder,
        User $actor,
        string $recipientEmail,
        ?string $staffNote = null,
        bool $establishPresentation = true,
        ?int $presentedRevisionId = null,
    ): array {
        $repairOrder->loadMissing(['customer', 'vehicle']);

        if ($establishPresentation && ! $repairOrder->isTerminal()) {
            $this->presentEstimate->execute($repairOrder, $actor);
        }

        $revision = $presentedRevisionId !== null
            ? \App\Ark\Operations\Presentation\EstimatePresentationRevision::query()->find($presentedRevisionId)
            : $this->presentation->currentRevision($repairOrder->fresh());

        if ($presentedRevisionId !== null && $revision === null) {
            throw new RuntimeException('Scheduled delivery is missing the presented revision stored at schedule time.');
        }
        $document = filled($revision?->pdf_path)
            ? ($this->documents->attachablePdfForRepairOrder($repairOrder)
                ?? EstimateDocument::query()
                    ->where('repair_order_id', $repairOrder->id)
                    ->where('document_type', 'estimate')
                    ->first())
            : $this->viewablePdf($repairOrder, $actor);

        $settings = ShopSettings::current();
        $shopName = $settings->shop_name ?: config('app.name', 'ARK-SMS');
        $estimateTotalCents = (int) data_get($revision?->snapshot_json, 'totals.total_cents', 0);
        $pdfFilename = sprintf('estimate-ro-%d.pdf', $repairOrder->repair_order_id);
        $accessToken = $this->estimateTokens->execute($repairOrder, $actor);
        $portalUrl = route('portal.estimates.show', ['token' => $accessToken->plainToken]);

        if (! $this->mail->canSend()) {
            throw new RuntimeException("Email isn't configured yet.");
        }

        $this->sendCustomerEmail($repairOrder, $document, $recipientEmail, $pdfFilename, $revision?->pdf_path, (string) $accessToken->token->id, [
            'shop_name' => $shopName,
            'vehicle' => (string) ($repairOrder->vehicle?->display_name ?? 'vehicle'),
            'repair_order_number' => (string) $repairOrder->repair_order_id,
            'estimate_total' => '$'.Money::ofMinor($estimateTotalCents, 'USD')
                ->getAmount()
                ->toScale(2)
                ->__toString(),
            'portal_url' => $portalUrl,
            'staff_note' => filled($staffNote) ? trim($staffNote) : '',
        ]);

        $summary = 'Estimate emailed to '.$recipientEmail.' with portal review link.';

        if (filled($staffNote)) {
            $summary .= ' Note: '.trim($staffNote);
        }

        $message = $this->conversations->recordRepairOrderEmail(
            $repairOrder,
            $actor,
            $recipientEmail,
            $summary,            metadata: [
                'document_label' => 'Estimate',
                'estimate_document_id' => $document?->id,
            ],
        );

        $event = $this->communicationEvents->record(
            $repairOrder,
            OperationalCommunicationType::EstimateSent,
            OperationalCommunicationChannel::Email,
            OperationalCommunicationDirection::Outbound,
            $summary,
            actor: $actor,
            message: $message,
        );

        $this->events->record(
            OperationalEventName::EstimateEmailedToCustomer,
            $repairOrder,
            actor: $actor,
            payload: [
                'repair_order_id' => $repairOrder->id,
                'estimate_document_id' => $document?->id,
                'communication_event_id' => $event->id,
                'conversation_message_id' => $message->id,
                'recipient_email' => $recipientEmail,
            ],
        );

        $awaitingApproval = $this->markAwaitingApproval->execute($repairOrder->fresh(), $actor);

        return [
            'message' => $message,
            'awaiting_approval' => $awaitingApproval,
        ];
    }

    private function viewablePdf(RepairOrder $repairOrder, User $actor): ?EstimateDocument
    {
        $document = $this->documents->attachablePdfForRepairOrder($repairOrder);
        if ($document !== null) {
            return $document;
        }

        try {
            $document = $this->documents->resolveForRepairOrder($repairOrder, $actor);
        } catch (Throwable) {
            return null;
        }

        return $this->documents->hasViewablePdf($document) && ! $this->documents->finalPdfFailed($document)
            ? $document
            : null;
    }

    /**
     * @param  array<string, string>  $variables
     */
    private function sendCustomerEmail(
        RepairOrder $repairOrder,
        ?EstimateDocument $document,
        string $recipientEmail,
        string $pdfFilename,
        ?string $presentedPdfPath,
        string $tokenId,
        array $variables,
    ): void {
        $attachments = [];
        if (! filled($presentedPdfPath) && $repairOrder->isTerminal()) {
            $presentedPdfPath = $document?->pdf_path;
        }
        if (! filled($presentedPdfPath) && ! $repairOrder->isTerminal()) {
            throw new RuntimeException('Estimate email must attach the presented revision PDF.');
        }

        $pdfPath = $presentedPdfPath;
        $pdf = filled($pdfPath) ? Storage::disk('local')->get($pdfPath) : null;
        if (is_string($pdf) && $pdf !== '') {
            $attachments[] = [
                'filename' => $pdfFilename,
                'mime' => 'application/pdf',
                'content_base64' => base64_encode($pdf),
            ];
        }

        $result = $this->mail->send(
            operation: 'estimate.send',
            recipientEmail: $recipientEmail,
            variables: $variables,
            idempotencyKey: 'estimate-email:'.$tokenId,
            domainObjectType: 'repair_order',
            domainObjectId: (string) $repairOrder->id,
            attachments: $attachments,
            metadata: array_filter([
                'repair_order_id' => $repairOrder->id,
                'estimate_document_id' => $document?->id,
            ], fn (mixed $value): bool => $value !== null),
        );

        if (! $result->ok()) {
            throw new RuntimeException($result->operatorMessage());
        }
    }
}
