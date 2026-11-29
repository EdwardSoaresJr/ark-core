<?php

namespace App\Ark\Operations\Work;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RedirectsAdvisorWorkActions
{
    /**
     * Like redirectAfterWorkAction, but a user who just lost access to the conversation (their pending
     * follow-up was the only involvement) lands on the Involved Inbox instead of a 403.
     */
    protected function redirectAfterFollowUpAction(Request $request, AdvisorFollowUp $followUp, string $status, ConversationCollaborationAccess $access): RedirectResponse
    {
        $conversation = $followUp->conversation;

        if ($conversation !== null && ! $access->canViewConversation($request->user(), $conversation)) {
            return redirect()->route('operations.communications.involved')->with('status', $status);
        }

        return $this->redirectAfterWorkAction($request, $status);
    }

    protected function redirectAfterWorkAction(Request $request, string $status): RedirectResponse
    {
        $redirect = $request->input('redirect');

        if (is_string($redirect) && $redirect !== '' && str_starts_with($redirect, url('/'))) {
            return redirect()->to($redirect)->with('status', $status);
        }

        $referer = $request->headers->get('referer');

        if (is_string($referer) && $referer !== '' && str_starts_with($referer, url('/'))) {
            return redirect()->to($referer)->with('status', $status);
        }

        return redirect()
            ->route('operations.index')
            ->with('status', $status);
    }
}
