<?php

namespace App\Ark\Operations\Work;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AdvisorFollowUpSnoozeController
{
    use RedirectsAdvisorWorkActions;

    public function __invoke(Request $request, AdvisorFollowUp $followUp, ConversationCollaborationAccess $access): RedirectResponse
    {
        abort_unless($access->canActOnFollowUp($request->user(), $followUp), 403);

        $data = $request->validate([
            'until' => ['required', 'in:1h,tomorrow,clear'],
        ]);

        if (! $followUp->isPending()) {
            return $this->redirectAfterFollowUpAction($request, $followUp, 'Completed follow-ups stay completed.', $access);
        }

        $followUp->forceFill([
            'snoozed_until' => $this->snoozeUntil($data['until']),
        ])->save();

        return $this->redirectAfterFollowUpAction(
            $request,
            $followUp,
            $data['until'] === 'clear' ? 'Follow-up returned to Open.' : 'Follow-up snoozed. Opening a follow-up does not contact the customer.',
            $access,
        );
    }

    private function snoozeUntil(string $until): ?Carbon
    {
        if ($until === 'clear') {
            return null;
        }

        if ($until === '1h') {
            return now()->addHour();
        }

        return now()
            ->timezone(config('app.display_timezone'))
            ->addDay()
            ->startOfDay()
            ->addHours(8)
            ->utc();
    }
}
