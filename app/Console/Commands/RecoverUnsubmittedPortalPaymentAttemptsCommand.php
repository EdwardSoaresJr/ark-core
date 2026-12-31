<?php

namespace App\Console\Commands;

use App\Ark\Operations\Payments\PaymentGatewayAttempt;
use App\Ark\Operations\Payments\PaymentGatewayAttemptStatus;
use App\Ark\Operations\Payments\PortalPaymentAttemptClassifier;
use App\Ark\Operations\Payments\RecoverUnsubmittedPortalPaymentAttemptAction;
use App\Models\User;
use Illuminate\Console\Command;
use RuntimeException;

class RecoverUnsubmittedPortalPaymentAttemptsCommand extends Command
{
    protected $signature = 'payments:recover-unsubmitted-portal-attempts
        {--execute : Release one classified unsubmitted reservation}
        {--attempt= : Attempt id required for execution}
        {--repair-order= : Limit dry-run classification to one repair order id}
        {--actor= : Operator user id required for execution}
        {--evidence= : Recorded positive evidence of non-submission}
        {--reason= : Recovery reason required for execution}
        {--confirm-unsubmitted : Ignored. Confirmation alone cannot release an attempt}';

    protected $description = 'Dry-run classification of unresolved portal payment reservations. Release only one attempt with --execute --attempt.';

    public function handle(
        PortalPaymentAttemptClassifier $classifier,
        RecoverUnsubmittedPortalPaymentAttemptAction $recover,
    ): int {
        $execute = (bool) $this->option('execute');
        $attemptOption = $this->option('attempt');
        $actorOption = $this->option('actor');
        $evidence = trim((string) $this->option('evidence'));
        $reason = trim((string) $this->option('reason'));

        if ($execute) {
            if (! $this->isExactPositiveInteger($attemptOption)) {
                $this->error('Execution requires a valid --attempt identifier. Bulk recovery is not allowed.');

                return self::FAILURE;
            }

            if (! $this->isExactPositiveInteger($actorOption)) {
                $this->error('Execution requires a valid --actor identifier.');

                return self::FAILURE;
            }

            if ($evidence === '' || $reason === '') {
                $this->error('Execution requires --evidence and --reason.');

                return self::FAILURE;
            }
        }

        $query = PaymentGatewayAttempt::query()
            ->where('status', PaymentGatewayAttemptStatus::Pending)
            ->orderBy('id');

        if ($this->isExactPositiveInteger($attemptOption)) {
            $query->whereKey((int) $attemptOption);
        }

        if ($this->option('repair-order')) {
            if (! $this->isExactPositiveInteger($this->option('repair-order'))) {
                $this->error('The --repair-order identifier is invalid.');

                return self::FAILURE;
            }

            $query->where('repair_order_id', (int) $this->option('repair-order'));
        }

        $actor = null;
        if ($execute) {
            $actor = User::query()->find((int) $actorOption);
            if (! $actor instanceof User) {
                $this->error('Execution requires an identifiable operator.');

                return self::FAILURE;
            }
        }

        $rows = [];

        foreach ($query->cursor() as $attempt) {
            if (! $classifier->isPortalSurface($attempt)) {
                continue;
            }

            try {
                $result = $recover->execute($attempt, $execute, false, $actor, $reason !== '' ? $reason : 'Released unsubmitted portal reservation after explicit recovery.', $evidence);
            } catch (RuntimeException $exception) {
                $this->error($exception->getMessage());

                return self::FAILURE;
            }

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
            $this->info('Dry run only. Re-run with --execute --attempt=<id> --actor=<id> --evidence=<text> --reason=<text> after confirming unsubmitted reservations.');
        }

        return self::SUCCESS;
    }

    private function isExactPositiveInteger(mixed $value): bool
    {
        return is_string($value) || is_int($value)
            ? (bool) preg_match('/^[1-9][0-9]*$/', (string) $value)
            : false;
    }
}
