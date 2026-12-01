<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * RO-scoped mentionable staff for Team composer before a conversation exists.
 * Reuses ConversationCollaborationAccess; does not create conversations.
 */
final class RepairOrderMentionableStaffController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        ConversationCollaborationAccess $access,
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor !== null, 403);
        abort_unless(
            $actor->can(ArkCapability::RepairOrdersView->value)
                || $actor->can(ArkCapability::RepairOrdersManage->value),
            403,
        );
        abort_unless($access->canCollaborate($actor), 403);
        abort_unless($repairOrder->customer_id !== null, 422);

        return response()->json([
            'staff' => $access->mentionableStaffForRepairOrder($actor, $repairOrder)->all(),
        ]);
    }
}
