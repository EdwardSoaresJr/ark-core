<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\ConversationRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StoreConversationInternalNoteController
{
    public function __invoke(
        Request $request,
        Conversation $conversation,
        ConversationRecorder $recorder,
        ConversationCollaborationAccess $access,
    ): RedirectResponse {
        abort_unless($access->canRecordInternalNote($request->user(), $conversation), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'section' => ['nullable', Rule::in(['attention', 'inbox', 'involved'])],
            'mentioned_user_ids' => ['nullable', 'array', 'max:20'],
            'mentioned_user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $recorder->recordInternalNote(
            $conversation,
            $request->user(),
            $data['body'],
            $data['mentioned_user_ids'] ?? [],
        );

        $section = $data['section'] ?? 'inbox';

        if ($section === 'involved') {
            return redirect()
                ->route('operations.communications.involved', ['conversation' => $conversation->id])
                ->with('status', 'Internal note added.');
        }

        return CommunicationsWorkspaceRedirect::forConversation($conversation, $section, 'Internal note added.');
    }
}
