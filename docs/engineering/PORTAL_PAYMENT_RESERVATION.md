# Portal payment reservation

Opening an estimate, approving work, following an approval redirect, rendering a deposit or invoice payment panel, refreshing the portal, initializing a payment SDK, entering card details, navigating away, or previewing as staff must not create a financial reservation.

A pending payment attempt is created only after the customer explicitly submits payment, the client has prepared a token, and the server revalidates approval, estimate version, collectible amount, deposit policy, existing payments, invoice status, token ownership, and concurrent collection.

## Lifecycle

- Unsubmitted checkout: no reservation.
- Explicit submission: atomic reservation under the repair-order lock.
- Successful payment: ledger settlement exactly once.
- Definitive decline or cancellation: release the reservation.
- Provider timeout or uncertain outcome: keep duplicate-collection protection until reconciliation.
- Confirmed abandoned unsubmitted legacy attempt: auditable recovery.

A missing provider payment ID alone does not prove the transaction was never submitted. New attempts record `submission_state=initiated` at reservation and `submitted_at` before the provider request. Timeout or an unresolved provider outcome stays held. Legacy rows without recorded submission evidence stay held. Staff confirmation alone does not release them.

`portalChargeCents()` keeps the recorded authorized deposit cap. `portalCollectibleCents()` is the amount a portal checkout may collect now, limited by the current approved total and remaining balance. A later price drop does not rewrite the recorded cap. A zero or withdrawn current approval cannot be collected.

## Recovery

```
php artisan payments:recover-unsubmitted-portal-attempts
php artisan payments:recover-unsubmitted-portal-attempts --execute --attempt=<id> --actor=<user-id> --evidence=<text> --reason=<text>
```

The command is dry-run by default. It reports attempt id, repair order, amount, initiation time, classification, and reason. It does not print customer or card data. Execution requires one exact positive attempt id, an identifiable operator, recorded evidence, and a reason. Fractional, exponent, missing, and invalid identifiers are rejected before any write. Bulk recovery is not allowed. Uncertain, submitted, timed-out, and ambiguous attempts stay held. Recovery records actor, timestamp, reason, evidence, previous state, and resulting state.

Staff with closeout permission can release a reservation only when `submission_state=initiated` and the attempt was never submitted. Uncertain attempts cannot be overridden from that form.

Do not run recovery against production without separate authorization.

## Regression coverage

`tests/Feature/Operations/Payments/PortalPaymentReservationLifecycleTest.php` and `tests/Feature/Operations/Payments/PortalPaymentReservationRegressionTest.php` cover:

- repeated refreshes, multiple tabs and devices, and staff preview
- explicit submission, double complete, partial deposits, and estimate revisions
- concurrent counter collection while a portal reservation is open
- successful capture, decline, cancellation, and timeout after submission
- delayed and duplicate capture webhooks
- provider success before ledger persistence, then retry
- legacy recovery, ambiguous provider holds, and token isolation
- timeout without a provider id, recovery during an active submission, and a zero approved amount after revision
- unauthorized and cross-repair-order recovery, External Card replay, and recovery without a valid target

Stancl covers SDK initialization failure, tokenization failure, rejected initiation after a previous attempt, and double-click during slow completion in `tests/Unit/PortalPaymentJavascriptClientFailureTest.php`.
