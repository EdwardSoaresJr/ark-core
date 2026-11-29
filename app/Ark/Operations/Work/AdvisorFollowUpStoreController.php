<?php

namespace App\Ark\Operations\Work;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationCollaborationAudit;
use App\Ark\Operations\Conversations\StaffNotifier;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdvisorFollowUpStoreController
{
    use RedirectsAdvisorWorkActions;

    public function __invoke(
        Request $request,
        ConversationCollaborationAccess $access,
        ConversationCollaborationAudit $audit,
        StaffNotifier $notifier,
    ): RedirectResponse|JsonResponse {
        $data = $this->validated($request);

        $conversation = isset($data['conversation_id'])
            ? Conversation::query()->findOrFail($data['conversation_id'])
            : null;
        abort_if($conversation !== null && ! $access->canManageFollowUps($request->user(), $conversation), 403);

        $assignee = isset($data['assigned_to_user_id'])
            ? User::query()->findOrFail($data['assigned_to_user_id'])
            : null;
        abort_if($assignee !== null && ! $access->canCollaborate($assignee), 422, 'That staff member cannot take follow-ups.');

        if ($conversation !== null && ! $access->canAssignFollowUps($request->user(), $conversation)) {
            // Collaborators without assign rights can only keep the follow-up for themselves.
            abort_if($assignee !== null && (int) $assignee->id !== (int) $request->user()->id, 403);
            $assignee = $request->user();
            $data['assigned_to_user_id'] = $assignee->id;
        }

        $followUp = AdvisorFollowUp::query()->create([
            ...$data,
            'created_by_user_id' => $request->user()->id,
            // Conversation follow-ups come from datetime-local inputs: shop wall time.
            'due_at' => $conversation !== null ? ShopDisplayTimezone::parseLocal($data['due_at']) : $data['due_at'],
        ]);

        if ($conversation !== null) {
            $audit->record($conversation, 'follow_up_created', $request->user(), $followUp, array_filter([
                'assigned_to_user_id' => $assignee?->id,
                'due_at' => $followUp->due_at?->toIso8601String(),
            ]));
        }

        if ($assignee !== null && (int) $assignee->id !== (int) $request->user()->id) {
            $notifier->notifyOnce(
                $assignee,
                'follow_up_assigned',
                $request->user()->name.' assigned you a follow-up',
                $followUp->notes,
                $conversation,
                $followUp,
                'follow_up_assigned:'.$followUp->id.':'.$assignee->id,
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Follow-up added to Work.',
                'summary_label' => 'Added',
                'kind' => 'follow-up',
            ]);
        }

        if ($conversation !== null || $request->filled('redirect')) {
            return $this->redirectAfterWorkAction($request, 'Follow-up added.');
        }

        return redirect()
            ->route('operations.index')
            ->with('status', 'Follow-up added to Work.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'notes' => ['required', 'string', 'max:1000'],
            'due_at' => ['required', 'date'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'repair_order_shop_number' => ['nullable', 'integer', 'min:1'],
            'vehicle_id' => ['nullable', 'integer', 'exists:vehicles,id'],
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'conversation_id' => ['nullable', 'integer', 'exists:conversations,id'],
        ]);

        if (isset($data['repair_order_shop_number'])) {
            $repairOrder = RepairOrder::query()
                ->where('repair_order_id', $data['repair_order_shop_number'])
                ->firstOrFail();
            $data['repair_order_id'] = $repairOrder->id;
            unset($data['repair_order_shop_number']);
            $data['customer_id'] ??= $repairOrder->customer_id;
            $data['vehicle_id'] ??= $repairOrder->vehicle_id;
        } else {
            unset($data['repair_order_shop_number']);
        }

        return $data;
    }
}
