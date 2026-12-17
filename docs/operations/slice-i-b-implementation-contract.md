# Slice I-B implementation contract

**Status:** Binding contract. Not implemented. I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main. An open PR, staging branch, or local test result is insufficient. The integration must preserve canonical I0 invoice readiness and I-A presentation authority.
**Owner decisions:** [slice-i-b-owner-decisions.md](slice-i-b-owner-decisions.md)
**Canonical baseline at acceptance:** `3359a555f096b1a683963e5a82d5a77a8e08f7df`

This contract is source-grounded against canonical main at acceptance. After the payment authority lands on `main`, reconcile this contract with the actual integrated authorities before writing overlapping lifecycle or financial writers.

## Authorities I-B must reuse

| Concern | Authority |
| --- | --- |
| Customer presentation and authorization history | I-A `CustomerEstimatePresentation` and presentation revisions |
| Invoice issuance | `GenerateInvoiceSnapshotAction` |
| Invoice and posting readiness | `BillableWorkReadiness` |
| Invoice status eligibility | `RepairOrderFinalInvoiceEligibility` |
| Approved invoiceable work | `EstimateTotalsCalculator::hasApprovedInvoiceableWork` |
| Closeout money rules | `RepairOrderCloseoutAuthority` |
| Lifecycle moves | `RepairOrderLifecycleTransition` |
| Sales recognition | `RepairOrderPosting` and `repair_orders.posted_at` |
| Accounts receivable | `PostRepairOrderToReceivablesAction` and `posted_to_receivables_at` |
| Remaining balance | `BalanceDueCalculator` |
| Ledger | `RecordLedgerEntryAction`, `VoidLedgerEntryAction` |
| Unfinished authorized work | `RepairOrderOperationalOutstandingWork`, `RepairOrderOperationalCloseoutAcknowledgment` |
| Authorization of performed work | `WorkCompletionAuthorization` |
| Collection reservation, after payment integration | Accepted `RepairOrderCollectionReservation` on canonical main |
| Shop settings | `ShopSettings`, `settings.manage`, existing Tabler settings patterns |

Do not add a second ledger, balance calculator, reservation authority, authorization authority, or competing financial lock.

## Current source facts that I-B must correct

Verified on canonical main `3359a555`:

- Ready Pickup writes `closed_at` because `RepairOrderOperationalDates::receivesCloseDate` includes Ready Pickup.
- Ready Pickup auto-issues an invoice outside a transaction. `issueFinalInvoiceIfEligible` catches only `RuntimeException`. `BillableWorkReadiness` throws `ValidationException`.
- Paid close calls `RepairOrderPosting::postWhenReady`, which can leave `posted_at` null.
- On-account close posts receivables and does not write `posted_at`.
- `RepairOrderPosting` refuses a positive remaining balance, so an unpaid on-account invoice cannot enter posted sales.
- Lost bypasses standard close rules and can close an unpaid issued invoice. Lost is not AR-collectible.
- On-account close skips unfinished-work acknowledgment.
- Desktop lifecycle PATCH requires manage or lifecycle, not closeout. Today close-lost requires operations access. Review-request `close_paid` uses the lifecycle move.
- Catalog fallbacks can restore a removed close transition.
- Custom terminals skip `RepairOrderCloseoutAuthority`.
- Retreat writes `waiting_approval` directly.
- Invoice refunds are not capped to collected money. Deposit refunds before invoice are capped.
- Zero remaining balance is treated as paid. `RepairOrderFinancialPresenter` labels that posture `Paid / ready to close` even when no money was collected.
- `WaiveRepairOrderBalanceAction` tells staff to reopen financial closeout after close. No reopen action exists.
- Reviewed #395 `GenerateInvoiceSnapshotAction` omitted `BillableWorkReadiness::assertRepairOrderReadyForFinalInvoice`. Canonical payment integration must restore it.

## Visit, financial resolution, and opportunity

Primary lifecycle states stay on the current catalog. I-B does not add primary states.

| Classification | Service performed | Invoice | Financial resolution | Opportunity |
| --- | --- | --- | --- | --- |
| Paid close | Authorized billed work completed | Issued invoice, remaining balance zero | Sale recognized when posting succeeds | Unanswered, declined, or deferred recommendations keep their stored disposition |
| On-account close | Authorized billed work completed | Issued invoice, remaining balance positive | Sale recognized and receivable established in one transaction | Same |
| Completed No Charge | Assessment or authorized no-charge work performed | No invoice when no approved invoiceable work exists. $0 invoice when authorized invoiceable work was performed at zero charge | No fabricated payment. Zero remaining balance is settlement, not cash collection | Recommendations keep their stored disposition |
| Closed No Sale | No performed billable service | No invoice | No sale | Lost opportunity if a sales opportunity existed |
| Mark Lost | Independent of visit completion | Refused while an issued unpaid invoice remains | Cannot hide a receivable by a lifecycle label | Lost opportunity remains reportable |

Complimentary assessment evidence uses existing records: inspection completion, concern or repair-order lifecycle, technician activity, production status, and audit events. Do not invent Approved repair lines.

Authorized $0 invoice:

- Issue through `GenerateInvoiceSnapshotAction`
- `BalanceDueCalculator` already treats remaining balance zero as settled
- Do not write a payment, deposit, capture, or receipt that implies money changed hands
- Staff posture must distinguish settled with no balance from cash collected
- `paid_at` fallback to `now()` when no payment exists must not be presented as a cash collection
- Direct costs on no-charge work remain in cost and gross-profit matching when the sale is recognized at $0 pre-tax sales

## Invoice issuance configuration

Place the setting with other shop workflow settings, following `inspection_lifecycle_policy`:

| Concern | Contract |
| --- | --- |
| Column | `shop_settings.invoice_issue_mode` |
| Type | string, 32 characters |
| Values | `ready_pickup`, `manual` |
| Migration default | `ready_pickup` for existing shops |
| Fresh install default | `ready_pickup` |
| Persistence | `ShopSettings` attribute list, casts or string storage, install defaults |
| Permission | `settings.manage` |
| UI | Shop settings, Workflow, Tabler `form-selectgroup` matching inspection policy |
| Staff label | Invoice issuance |

`ready_pickup` keeps current automatic issuance intent and makes it atomic and visible. `manual` leaves Ready Pickup without an automatic invoice. Both modes call the same `GenerateInvoiceSnapshotAction`.

Ready Pickup:

1. Require the same closeout, authorization, I0, and reservation checks that apply to invoice issue.
2. If automatic issuance is required and fails, roll back status and any invoice write. Do not stamp `closed_at`.
3. If the visit is a legitimate no-invoice complimentary assessment, do not force invoice issuance.
4. PDF failure after a successful invoice remains retryable. The staff surface must not claim a PDF is available when generation failed.

## Closeout transaction contract

All terminal transitions use closeout authority, including custom terminals.

Paid close, one transaction:

1. Permission, catalog transition, closeout authority, reservation check
2. Issued invoice and zero remaining balance
3. Authorization and unfinished-work acknowledgment
4. Status Closed, variant Paid, `closed_at` if not already set
5. Successful `RepairOrderPosting` sales recognition
6. If any required step fails, no terminal write remains

On-account close, one transaction:

1. Same permission, catalog, closeout, reservation, authorization, and unfinished-work acknowledgment
2. Issued invoice and remaining balance
3. `PostRepairOrderToReceivablesAction`
4. Sales recognition that writes `posted_at` without requiring a zero balance
5. If AR posting or sales recognition fails, no terminal write remains

Lost or Closed No Sale:

- Refuse while an issued invoice has a remaining balance
- Do not auto-waive
- Do not void the invoice in I-B

Explicit post after a historical closed paid unposted repair order remains available through the existing post authority. I-B does not rewrite those historical rows during migration.

## Reporting contract

Posted sales continue to use `OperationalReportDateScope::salesPostedBetween` and frozen invoice amounts.

After I-B:

- Paid and On Account recognized sales appear when `posted_at` is set
- Lost stays out of posted sales
- ARO uses posted pre-tax sales and posted repair-order count
- Gross profit uses posted pre-tax sales minus matched direct cost
- Cash collection stays dated by ledger `recorded_at`
- Later AR collection is cash and receivable reduction, not a second sales recognition
- Payment reconciliation must classify later collection on a previously posted on-account repair order as cleared from AR, not as a new sale
- Recognized revenue excludes tax where current reporting defines pre-tax sales

Audit every consumer of posted sales, posted count, ARO, gross profit, payment reconciliation, unpaid pickup, AR outstanding, closure lists, and end-of-day projections. Do not correct only the primary sales dashboard.

## Permissions contract

Every terminal transition, including Today close-lost, review-request paid close, queue actions, mobile lifecycle, and direct HTTP:

- `repair_orders.closeout`
- Catalog transition permission
- Closeout authority
- Collection reservation check after payment integration

Remove `actorCanClosePaidCompat` and `actorCanCloseBypassVariant` as silent restorers of a removed close transition.

Invoice issue and post remain `repair_orders.closeout`.

## Retreat contract

`RetreatRepairOrderAfterAuthorizationRevocationAction` must stop writing `waiting_approval` directly. Retreat uses `RepairOrderLifecycleTransition`. It preserves approved work and I-A presentation history. It must not bypass reservation, invoice, or terminal integrity.

## Refund and void contract

After payment integration:

- Invoice refunds cannot exceed remaining refundable collected money after prior refunds and processor settlement
- Processor-settled captures are not voidable cash entries
- Close, refund, void, and collection serialize on the accepted repair-order financial lock
- Over-collection is not auto-refunded
- Credit-due and legitimate post-close correction workflows remain
- Confirmed external charge reconciliation stays with the accepted payment implementation

## Migration contract

I-B may add `invoice_issue_mode` with default `ready_pickup`.

I-B must not:

- Rewrite historical Lost `diagnostic_only` rows
- Backdate `posted_at` on historical on-account repair orders
- Bulk-post historical repair orders
- Fabricate invoice, payment, authorization, or completion evidence
- Clear historical Ready Pickup `closed_at` values without a separately authorized recovery

Historical recovery is a later owner-authorized action after the read-only inventory.

## Implementation sequence after payment integration

1. Refresh canonical main and document accepted payment provenance
2. Reconcile this contract with the integrated payment authorities
3. Establish baseline regression evidence
4. Terminal permissions and variant-aware closeout authority
5. Ready Pickup integrity and invoice issuance configuration
6. Atomic Paid and On Account closeout
7. No-charge, no-sale, and independent opportunity classifications
8. Refund cap and retreat integrity
9. Custom-terminal protections and staff interface consistency
10. Reporting verification and historical impact inventory
11. Independent acceptance

Keep changes reviewable and organized by authority.

## Release boundary

Implementation pull requests stay unmerged without separate owner authorization. No hosted pin advance, live migration, live payment, or production historical mutation is authorized by this contract.
