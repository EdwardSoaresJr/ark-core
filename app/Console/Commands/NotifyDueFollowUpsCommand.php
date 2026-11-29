<?php

namespace App\Console\Commands;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\StaffNotifier;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Work\AdvisorFollowUp;
use Illuminate\Console\Command;

class NotifyDueFollowUpsCommand extends Command
{
    protected $signature = 'follow-ups:notify-due';

    protected $description = 'In-app reminder to assignees of pending follow-ups due within the hour or overdue, once per follow-up per day';

    public function handle(StaffNotifier $notifier, ConversationCollaborationAccess $access): int
    {
        $today = ShopDisplayTimezone::now()->format('Y-m-d');
        $sent = 0;

        AdvisorFollowUp::query()
            ->with(['assignee', 'conversation'])
            ->where('status', 'pending')
            ->whereNull('completed_at')
            ->whereNotNull('assigned_to_user_id')
            ->whereNotNull('due_at')
            ->where('due_at', '<=', now()->addHour())
            ->orderBy('id')
            ->each(function (AdvisorFollowUp $followUp) use ($notifier, $access, $today, &$sent): void {
                $assignee = $followUp->assignee;

                if ($assignee === null || ! $access->canCollaborate($assignee)) {
                    return;
                }

                $overdue = $followUp->due_at->isPast();
                $created = $notifier->notifyOnce(
                    $assignee,
                    'follow_up_due',
                    $overdue ? 'Follow-up overdue' : 'Follow-up due within the hour',
                    $followUp->notes,
                    $followUp->conversation,
                    $followUp,
                    'follow_up_due:'.$followUp->id.':'.$today,
                );

                $sent += $created === null ? 0 : 1;
            });

        if ($sent > 0) {
            $this->info("Sent {$sent} follow-up reminder(s).");
        }

        return self::SUCCESS;
    }
}
