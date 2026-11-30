<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationLinker;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Post a staff-only internal note from the Repair Order Communications Team mode.
 * Reuses ConversationRecorder + mentions; never sends customer SMS/email.
 */
final class StoreRepairOrderInternalNoteController
{
    public function __construct(
        private readonly ConversationResolver $conversations,
        private readonly ConversationLinker $linker,
        private readonly ConversationRecorder $recorder,
        private readonly ConversationCollaborationAccess $access,
        private readonly RepairOrderCommunicationsDeepLink $deepLinks,
    ) {}

    public function __invoke(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 403);
        abort_unless(
            $actor->can(ArkCapability::RepairOrdersView->value)
                || $actor->can(ArkCapability::RepairOrdersManage->value),
            403,
        );

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'mentioned_user_ids' => ['nullable', 'array', 'max:20'],
            'mentioned_user_ids.*' => ['integer', 'exists:users,id'],
            'conversation_id' => ['nullable', 'integer', 'exists:conversations,id'],
        ]);

        $conversation = $this->resolveConversation($request, $repairOrder, (int) ($data['conversation_id'] ?? 0));
        // Link RO context before collaboration auth so assigned technicians qualify on the first Team post.
        $this->linker->linkRepairOrderContext($conversation, $repairOrder);
        abort_unless($this->access->canRecordInternalNote($actor, $conversation), 403);

        $message = $this->recorder->recordInternalNote(
            $conversation,
            $actor,
            $data['body'],
            $data['mentioned_user_ids'] ?? [],
            $repairOrder->id,
        );

        return redirect()->to(
            $this->deepLinks->url($repairOrder, $message->id, 'team'),
        )->with('status', 'Internal note posted.');
    }

    private function resolveConversation(Request $request, RepairOrder $repairOrder, int $conversationId): Conversation
    {
        if ($conversationId > 0) {
            $conversation = Conversation::query()->findOrFail($conversationId);
            $allowed = $this->access
                ->viewableConversationsForRepairOrder($request->user(), $repairOrder)
                ->contains(fn (Conversation $row): bool => (int) $row->id === (int) $conversation->id);

            abort_unless($allowed, 403);

            return $conversation;
        }

        $existing = $this->access->viewableConversationsForRepairOrder($request->user(), $repairOrder)->first();
        if ($existing !== null) {
            return $existing;
        }

        $repairOrder->loadMissing('customer');
        abort_unless($repairOrder->customer !== null, 422, 'Customer is required before posting an internal note.');

        return $this->conversations->forCustomer($repairOrder->customer);
    }
}
