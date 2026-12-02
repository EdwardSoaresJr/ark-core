<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Http;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Directory\Correspondence\DirectoryContactLinker;
use App\Ark\Operations\Directory\DirectoryOrganization;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One organization's correspondence across every linked thread. A list of threads, not one merged thread.
 * With ?repair_order=ID the threads explicitly linked to that repair order come first and are marked;
 * ?only=1 narrows the list to them. Nothing here links a thread to a repair order on its own.
 */
final class DirectoryOrganizationCorrespondenceController
{
    public function __invoke(Request $request, DirectoryOrganization $organization, DirectoryContactLinker $linker, ConversationCollaborationAccess $access): View
    {
        $user = $request->user();

        $threads = $linker->correspondenceFor($organization)
            ->filter(fn (array $row): bool => $access->canViewConversation($user, $row['conversation']))
            ->values();

        $repairOrder = null;
        $linkedIds = [];
        $canSeeRepairOrders = $user->can(ArkCapability::RepairOrdersView->value) || $user->can(ArkCapability::RepairOrdersManage->value);

        if ($canSeeRepairOrders && $request->filled('repair_order')) {
            $repairOrder = RepairOrder::query()->find((int) $request->query('repair_order'));
        }

        if ($repairOrder instanceof RepairOrder) {
            $linkedIds = ConversationLink::query()
                ->where('linkable_type', $repairOrder->getMorphClass())
                ->where('linkable_id', $repairOrder->id)
                ->whereIn('conversation_id', $threads->pluck('conversation.id')->all())
                ->pluck('conversation_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $threads = $threads
                ->map(fn (array $row): array => $row + ['linked_to_repair_order' => in_array((int) $row['conversation']->id, $linkedIds, true)])
                ->when($request->boolean('only'), fn ($rows) => $rows->filter(fn (array $row): bool => $row['linked_to_repair_order']))
                ->sortByDesc(fn (array $row): int => $row['linked_to_repair_order'] ? 1 : 0)
                ->values();
        }

        return view('operations.directory.organizations.correspondence', [
            'organization' => $organization,
            'threads' => $threads,
            'repairOrder' => $repairOrder,
            'only' => $repairOrder instanceof RepairOrder && $request->boolean('only'),
            'loggableRepairOrders' => $this->loggableRepairOrders($request, $organization, $repairOrder),
        ]);
    }

    /**
     * Repair orders staff can log an activity against from this page: the one in context, else the
     * organization's most recent open warranty repair orders.
     *
     * @return \Illuminate\Support\Collection<int, RepairOrder>
     */
    private function loggableRepairOrders(Request $request, DirectoryOrganization $organization, ?RepairOrder $context): \Illuminate\Support\Collection
    {
        if (! $request->user()->can(ArkCapability::RepairOrdersManage->value)) {
            return collect();
        }

        if ($context instanceof RepairOrder) {
            return $context->isTerminal() ? collect() : collect([$context]);
        }

        return RepairOrder::query()
            ->where('warranty_organization_id', $organization->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->reject(fn (RepairOrder $repairOrder): bool => $repairOrder->isTerminal())
            ->values();
    }
}
