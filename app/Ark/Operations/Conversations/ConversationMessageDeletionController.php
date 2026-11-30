<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\CommunicationsWorkspaceRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ConversationMessageDeletionController
{
    public function __construct(
        private readonly ConversationMessageDeletion $deletion,
    ) {}

    public function destroy(Request $request, Conversation $conversation, int $message): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 403);

        $model = ConversationMessage::query()
            ->withDeleted()
            ->where('conversation_id', $conversation->id)
            ->whereKey($message)
            ->firstOrFail();

        $this->deletion->softDelete(
            $model,
            $actor,
            $request->string('reason')->toString() ?: null,
        );

        return CommunicationsWorkspaceRedirect::forConversation(
            $conversation,
            'inbox',
            'Message deleted from ordinary view.',
        );
    }

    public function restore(Request $request, Conversation $conversation, int $message): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 403);

        $model = ConversationMessage::query()
            ->withDeleted()
            ->where('conversation_id', $conversation->id)
            ->whereKey($message)
            ->firstOrFail();

        $this->deletion->restore($model, $actor);

        return CommunicationsWorkspaceRedirect::forConversation(
            $conversation,
            'inbox',
            'Message restored.',
        );
    }
}
