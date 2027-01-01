<?php

namespace App\Ark\Operations\Work;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdvisorTaskAssignController
{
    use RedirectsAdvisorWorkActions;

    public function __invoke(Request $request, AdvisorTask $task): RedirectResponse
    {
        $request->merge([
            'assigned_user_id' => $request->filled('assigned_user_id') ? $request->input('assigned_user_id') : null,
        ]);

        $data = $request->validate([
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $task->forceFill([
            'assigned_user_id' => $data['assigned_user_id'] ?? null,
        ])->save();

        $assignee = isset($data['assigned_user_id'])
            ? User::query()->find($data['assigned_user_id'])
            : null;

        return $this->redirectAfterWorkAction(
            $request,
            $assignee !== null ? 'Task assigned to '.$assignee->name.'.' : 'Task assignment cleared.',
        );
    }
}
