<?php

namespace App\Ark\Operations\Work;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AdvisorTaskSnoozeController
{
    use RedirectsAdvisorWorkActions;

    public function __invoke(Request $request, AdvisorTask $task): RedirectResponse
    {
        $data = $request->validate([
            'until' => ['required', 'in:1h,tomorrow,clear'],
        ]);

        if ($task->completed_at !== null) {
            return $this->redirectAfterWorkAction($request, 'Completed tasks stay completed.');
        }

        $task->forceFill([
            'snoozed_until' => $this->snoozeUntil($data['until']),
        ])->save();

        return $this->redirectAfterWorkAction(
            $request,
            $data['until'] === 'clear' ? 'Task returned to Open.' : 'Task snoozed. Opening a task does not contact the customer.',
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
