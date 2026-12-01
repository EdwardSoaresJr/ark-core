<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Conversations\ConversationTimeline;
use App\Ark\Operations\Conversations\CustomerCallContextResolver;
use App\Ark\Operations\Financial\EstimateTotalsCalculator;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Timeline\UnifiedOperationalTimeline;
use Illuminate\Http\Request;

final class RepairOrderWorkspaceTabPresenter
{
    /** @var list<string> */
    public const TABS = ['comms', 'portal', 'auth', 'parts', 'history', 'inspect', 'recommendations', 'financial'];

    public function __construct(
        private readonly EstimateTotalsCalculator $calculator,
        private readonly ConversationTimeline $conversationTimeline,
        private readonly CustomerCallContextResolver $callContextResolver,
        private readonly UnifiedOperationalTimeline $unifiedTimeline,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Request $request, RepairOrder $repairOrder, string $tab, string $workspaceMode): array
    {
        abort_unless(in_array($tab, self::TABS, true), 404);

        $totals = $this->calculator->totalsFor($repairOrder);
        $settings = ShopSettings::current();
        $isTerminal = $repairOrder->isTerminal();

        $shared = [
            'repairOrder' => $repairOrder,
            'totals' => $totals,
            'estimateVersion' => app(RepairOrderConcurrency::class)->openedVersion($repairOrder),
            'isTerminal' => $isTerminal,
            'workspaceMode' => $workspaceMode,
            'taxLabel' => $settings->taxLabel(),
        ];

        return match ($tab) {
            'comms' => [
                ...$shared,
                ...$this->commsData($repairOrder),
                'railMode' => $workspaceMode === 'builder' ? 'builder' : 'review',
            ],
            'portal' => $shared,
            'auth' => $shared,
            'parts' => [
                ...$shared,
                ...RepairOrderPosture::for($repairOrder),
                'railMode' => $workspaceMode === 'builder' ? 'builder' : 'review',
            ],
            'history' => [
                ...$shared,
                ...$this->historyData($repairOrder),
            ],
            'inspect' => [
                ...$shared,
                ...$this->inspectData($request, $repairOrder),
            ],
            'recommendations' => [
                ...$shared,
                ...$this->recommendationsData($repairOrder),
            ],
            'financial' => [
                ...$shared,
                'financial' => app(\App\Ark\Operations\Financial\RepairOrderFinancialPresenter::class)
                    ->for($repairOrder, $totals),
            ],
            default => $shared,
        };
    }

    public function loadRepairOrderForTab(RepairOrder $repairOrder, string $tab): RepairOrder
    {
        $relations = match ($tab) {
            'comms' => [
                'customer',
                'operationalCommitments.owner',
            ],
            'portal' => [
                'customer',
                'vehicle',
                'lines',
            ],
            'auth' => [
                'approvalEvents.revocation.recordedBy',
            ],
            'parts' => [
                'concerns.lines',
            ],
            'history' => [
                'vehicle.repairOrders' => fn ($repairOrders) => $repairOrders
                    ->with(['concerns.lines', 'lines'])
                    ->whereKeyNot($repairOrder->id)
                    ->latest()
                    ->limit(8),
            ],
            'recommendations' => [
                'customer',
                'vehicle',
            ],
            default => [],
        };

        if ($relations !== []) {
            $repairOrder->load($relations);
        }

        return $repairOrder;
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectData(Request $request, RepairOrder $repairOrder): array
    {
        return [
            ...\App\Ark\Operations\Inspections\InspectionWorkspaceTabBadgeProjection::for($repairOrder, $request->user()),
            'inspectionControl' => app(\App\Ark\Operations\Inspections\InspectionControlCenterProjection::class)
                ->for($repairOrder, $request->user()),
            'canRecordFindings' => \App\Ark\Operations\Inspections\InspectionCaptureLinks::canRecord($request->user(), $repairOrder),
            'identity' => OperationalIdentityPresenter::forRepairOrder($repairOrder, includeStaffPosture: true),
            'recommendationAwareness' => \App\Ark\Operations\Recommendations\RecommendationAwarenessProjection::forRepairOrder($repairOrder),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recommendationsData(RepairOrder $repairOrder): array
    {
        $repairOrder->loadMissing(['customer', 'vehicle']);

        return [
            'recommendationsWorkspace' => \App\Ark\Operations\Recommendations\RepairOrderRecommendationsWorkspaceProjection::for($repairOrder),
            'canManageRecommendations' => auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value) ?? false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function commsData(RepairOrder $repairOrder): array
    {
        $repairOrder->loadMissing(['customer']);

        $linkedMessages = $this->conversationTimeline->forRepairOrder($repairOrder, 1);
        $timelineEvents = $this->unifiedTimeline->forRepairOrderRelationship($repairOrder, 50);
        $viewer = auth()->user();
        $access = app(\App\Ark\Operations\Conversations\ConversationCollaborationAccess::class);
        $teamConversation = $viewer !== null
            ? $access->viewableConversationsForRepairOrder($viewer, $repairOrder)->first()
            : null;

        // Prefer an existing customer phone thread for @mentions without creating one on tab open.
        if ($teamConversation === null && $repairOrder->customer !== null) {
            $phone = \App\Ark\Operations\PhoneNumber::normalize((string) ($repairOrder->customer->phone ?? ''));
            if ($phone !== null && $phone !== '') {
                $existing = \App\Ark\Operations\Conversations\Conversation::query()
                    ->where('contact_surface', \App\Ark\Operations\Conversations\ConversationContactSurface::Phone)
                    ->where('contact_address', $phone)
                    ->first();
                if ($existing !== null && $viewer !== null && $access->canViewConversation($viewer, $existing)) {
                    $teamConversation = $existing;
                }
            }
        }

        $canPostInternal = $viewer !== null
            && $repairOrder->customer !== null
            && $access->canCollaborate($viewer)
            && (
                $access->hasFullInbox($viewer)
                || (int) $repairOrder->assigned_technician_id === (int) $viewer->id
                || (
                    $teamConversation !== null
                    && $access->canRecordInternalNote($viewer, $teamConversation)
                )
            );

        return [
            'timelineEvents' => $timelineEvents,
            'hasConversationHistory' => $linkedMessages->isNotEmpty()
                || $timelineEvents->contains(fn ($event): bool => $event->hubFilter() === 'text'),
            'customerCallContext' => $repairOrder->customer
                ? $this->callContextResolver->resolveForCustomer($repairOrder->customer)
                : null,
            'teamConversation' => $teamConversation,
            'canPostInternalNote' => $canPostInternal,
            'commsMode' => in_array(request()->string('comms_mode')->toString(), ['customer', 'team', 'all'], true)
                ? request()->string('comms_mode')->toString()
                : 'customer',
            'focusMessageId' => max(0, request()->integer('message')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function historyData(RepairOrder $repairOrder): array
    {
        $repairOrder->loadMissing(['customer', 'vehicle']);

        return [
            'customerCallContext' => $repairOrder->customer
                ? $this->callContextResolver->resolveForCustomer($repairOrder->customer)
                : null,
        ];
    }
}
