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

A missing provider payment ID alone does not prove the transaction was never submitted.

## Recovery

```
php artisan payments:recover-unsubmitted-portal-attempts
php artisan payments:recover-unsubmitted-portal-attempts --execute --attempt=<id>
```

The command is dry-run by default. It reports attempt id, repair order, amount, initiation time, classification, and reason. It does not print customer or card data. Execution requires `--execute`. Uncertain attempts with a provider payment or checkout identifier stay held.

Staff with closeout permission can release a classified unsubmitted reservation from the repair-order payment workspace after confirming the customer never submitted. Uncertain attempts cannot be overridden from that form.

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

Stancl covers SDK initialization failure and tokenization failure in `tests/Unit/PortalPaymentJavascriptClientFailureTest.php`.
