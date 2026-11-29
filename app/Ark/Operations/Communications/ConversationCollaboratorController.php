<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationMentionService;
use App\Ark\Operations\Conversations\StaffNotifier;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Include or remove staff on a conversation. Managers only: operations staff or the owning collaborator.
 */
final class ConversationCollaboratorController
{
    public function store(
        Request $request,
        Conversation $conversation,
        ConversationCollaborationAccess $access,
        ConversationMentionService $mentions,
        StaffNotifier $notifier,
    ): RedirectResponse {
        abort_unless($access->canManageCollaborators($request->user(), $conversation), 403);

        $data = $request->validate(['user_id' => ['required', 'integer', 'exists:users,id']]);
        $staff = User::query()->findOrFail($data['user_id']);
        abort_unless($access->canCollaborate($staff), 422, 'That staff member cannot collaborate.');

        $wasInvolved = $access->isInvolved($staff, $conversation);
        $mentions->includeStaff($conversation, $staff, $request->user());

        if (! $wasInvolved && (int) $staff->id !== (int) $request->user()->id) {
            $notifier->notifyOnce(
                $staff,
                'staff_included',
                $request->user()->name.' included you in a conversation',
                null,
                $conversation,
                $conversation,
                'staff_included:'.$conversation->id.':'.$staff->id.':'.now()->timestamp,
            );
        }

        return $this->back($request, $conversation, 'Staff included.');
    }

    public function destroy(
        Request $request,
        Conversation $conversation,
        User $user,
        ConversationCollaborationAccess $access,
        ConversationMentionService $mentions,
    ): RedirectResponse {
        abort_unless($access->canManageCollaborators($request->user(), $conversation), 403);

        $mentions->revokeStaff($conversation, $user, $request->user());

        return $this->back($request, $conversation, 'Staff removed.');
    }

    private function back(Request $request, Conversation $conversation, string $status): RedirectResponse
    {
        $access = app(ConversationCollaborationAccess::class);
        $redirect = $request->input('redirect');

        if (is_string($redirect) && $redirect !== '' && str_starts_with($redirect, url('/'))) {
            return redirect()->to($redirect)->with('status', $status);
        }

        return redirect()->to($access->hasFullInbox($request->user())
            ? CommunicationsInbox::url(['conversation' => $conversation->id])
            : route('operations.communications.involved', ['conversation' => $conversation->id]))
            ->with('status', $status);
    }
}
