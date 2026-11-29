<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ConversationMentionableStaffController
{
    public function __invoke(
        Request $request,
        Conversation $conversation,
        ConversationCollaborationAccess $access,
    ): JsonResponse {
        abort_unless($access->canRecordInternalNote($request->user(), $conversation), 403);

        return response()->json([
            'staff' => $access->mentionableStaff($request->user(), $conversation)->all(),
        ]);
    }
}
