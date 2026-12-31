<?php

namespace App\Console\Commands;

use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\PortalPaymentAttemptClassifier;
use App\Ark\Operations\Payments\RecoverUnsubmittedPortalPaymentAttemptAction;
use Illuminate\Console\Command;

class RecoverUnsubmittedPortalPaymentAttemptsCommand extends Command
{
    protected $signature = 'payments:recover-unsubmitted-portal-attempts
        {--execute : Release one classified unsubmitted reservation}
        {--attempt= : Attempt id required for execution}
        {--repair-order= : Limit dry-run classification to one repair order id}
        {--confirm-unsubmitted : Positive confirmation that a legacy attempt was never submitted}';

    protected $description = 'Dry-run classification of unresolved portal payment reservations. Release only one attempt with --execute --attempt.';

    public function handle(
        PortalPaymentAttemptClassifier $classifier,
        RecoverUnsubmittedPortalPaymentAttemptAction $recover,
    ): int {
        $execute = (bool) $this->option('execute');
        $attemptId = $this->option('attempt');

        if ($execute && (! is_numeric($attemptId) || (int) $attemptId < 1)) {
            $this->error('Execution requires a valid --attempt identifier. Bulk recovery is not allowed.');

            return self::FAILURE;
        }

        $query = PaymentGatewayAttempt::query()
            ->where('status', PaymentGatewayAttemptStatus::Pending)
            ->orderBy('id');

        if (is_numeric($attemptId) && (int) $attemptId > 0) {
            $query->whereKey((int) $attemptId);
        }

        if ($this->option('repair-order')) {
            $query->where('repair_order_id', (int) $this->option('repair-order'));
        }

        $rows = [];
        $confirm = (bool) $this->option('confirm-unsubmitted');

        foreach ($query->cursor() as $attempt) {
            if (! $classifier->isPortalSurface($attempt)) {
                continue;
            }

            $result = $recover->execute($attempt, $execute, $confirm, null);
            $rows[] = [
                $result['attempt_id'],
                $result['repair_order_id'],
                $result['amount_cents'],
                optional($attempt->initiated_at)?->toDateTimeString() ?? '',
                $result['classification'],
                $result['released'] ? 'released' : 'held',
                $result['reason'],
            ];
        }

        $this->table(
            ['attempt', 'repair_order', 'amount_cents', 'initiated_at', 'classification', 'result', 'reason'],
            $rows,
        );

        if (! $execute) {
            $this->info('Dry run only. Re-run with --execute --attempt=<id> after confirming unsubmitted reservations.');
        }

        return self::SUCCESS;
    }
}
