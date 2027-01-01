<?php

namespace App\Ark\Operations\Work;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdvisorFollowUpAssignController
{
    use RedirectsAdvisorWorkActions;

    public function __invoke(Request $request, AdvisorFollowUp $followUp, ConversationCollaborationAccess $access): RedirectResponse
    {
        abort_unless($access->canActOnFollowUp($request->user(), $followUp), 403);

        $request->merge([
            'assigned_to_user_id' => $request->filled('assigned_to_user_id') ? $request->input('assigned_to_user_id') : null,
        ]);

        $data = $request->validate([
            'assigned_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $followUp->forceFill([
            'assigned_to_user_id' => $data['assigned_to_user_id'] ?? null,
        ])->save();

        $assignee = isset($data['assigned_to_user_id'])
            ? User::query()->find($data['assigned_to_user_id'])
            : null;

        return $this->redirectAfterFollowUpAction(
            $request,
            $followUp,
            $assignee !== null ? 'Follow-up assigned to '.$assignee->name.'.' : 'Follow-up assignment cleared.',
            $access,
        );
    }
}
