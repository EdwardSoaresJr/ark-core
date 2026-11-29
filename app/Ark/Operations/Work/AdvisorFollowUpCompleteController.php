<?php

namespace App\Ark\Operations\Work;

use App\Ark\Operations\Conversations\ConversationCollaborationAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdvisorFollowUpCompleteController
{
    use RedirectsAdvisorWorkActions;

    public function __invoke(Request $request, AdvisorFollowUp $followUp): RedirectResponse
    {
        if ($followUp->isPending()) {
            $followUp->markCompleted($request->user());

            if ($followUp->conversation !== null) {
                app(ConversationCollaborationAudit::class)->record($followUp->conversation, 'follow_up_completed', $request->user(), $followUp);
            }
        }

        return $this->redirectAfterWorkAction($request, 'Follow-up marked complete.');
    }
}
