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
        {--execute : Release classified unsubmitted reservations}
        {--attempt= : Limit recovery to one attempt id}
        {--repair-order= : Limit recovery to one repair order id}';

    protected $description = 'Dry-run classification of unresolved portal payment reservations. Release only with --execute.';

    public function handle(
        PortalPaymentAttemptClassifier $classifier,
        RecoverUnsubmittedPortalPaymentAttemptAction $recover,
    ): int {
        $query = PaymentGatewayAttempt::query()
            ->where('status', PaymentGatewayAttemptStatus::Pending)
            ->orderBy('id');

        if ($this->option('attempt')) {
            $query->whereKey((int) $this->option('attempt'));
        }

        if ($this->option('repair-order')) {
            $query->where('repair_order_id', (int) $this->option('repair-order'));
        }

        $execute = (bool) $this->option('execute');
        $rows = [];

        foreach ($query->cursor() as $attempt) {
            if (! $classifier->isPortalSurface($attempt)) {
                continue;
            }

            $result = $recover->execute($attempt, $execute);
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
            $this->info('Dry run only. Re-run with --execute after confirming unsubmitted reservations.');
        }

        return self::SUCCESS;
    }
}
