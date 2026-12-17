# Financial integrity

I0 protections on Core main are binding. Hosted pin `800d0e79` does not include them. Lifecycle work must not ship to hosted shops ahead of I0, and must not weaken I0 on main.

## Protections a status change must never bypass

- Pricing readiness (`BillableWorkReadiness`)
- Unknown-cost acknowledgement
- Authorization requirements (`WorkCompletionAuthorization`, concern Approved, approval events)
- Approved-scope restrictions
- Frozen contractual snapshots (issued/presented documents)
- Tax authority on the RO
- Invoice integrity (issued invoice not silently rewritten)
- Payment ledger integrity (no invented payment on close)
- Closeout authority

## Completed vs invoiced vs paid vs released vs closed

| Event | Current implementation | Proposed |
| --- | --- | --- |
| Work completed | RO `completed` or concern production completed | Primary Completed after authorized work done |
| Invoice issued | Ready Pickup auto-attempt; explicit generate | Explicit financial action; auto-issue optional shop policy |
| Payment | Ledger | Unchanged |
| Vehicle released | Not a first-class lifecycle field found; Ready Pickup is the proxy | Record release event; shop may require it before Closed |
| Posted | Paid close `postWhenReady`; explicit post route requires `repair_orders.closeout`. Payment does not post. | Unchanged rules. Paid close must not silently leave unposted sales. |
| Closed | Variants paid / on_account / lost | Primary Closed |

Ready Pickup is non-terminal, so the move is not transactional (`RepairOrderLifecycleTransition.php:367-369`). Status and `closed_at` are written before invoice issue (`:317-323`). Auto-issue catches `RuntimeException` and logs (`:399-408`). I0 readiness throws `ValidationException` (`BillableWorkReadiness.php:144-150`), which that catch does not swallow. Ordinary failure leaves Ready Pickup without an invoice; I0 failure can fail the request after the pickup write. Close then blocks on missing invoice for non-lost variants.

Paid close calls `postWhenReady` (`:333-335`). If posting is blocked, close still commits. `RecordLedgerEntryAction::recordPayment` does not post. Explicit post after close is allowed and is the current recovery for an unposted Paid close (`RepairOrderPostController`; no `ensureOpenForEditing`).

On-account close posts AR inside the close transaction (`:337-346`). Lost close does not post sales and is not AR-collectible (`RepairOrder.php:833-834`). Lost can still leave an issued unpaid invoice on the RO.

Lifecycle select menus compute close blocking without the close variant when the select cache is present (`RepairOrderLifecycleTransition.php:68-69`, `RepairOrderLifecycleSelectCache.php:73-79`). Server PATCH uses the real variant. On-account close with a remaining balance can appear blocked in the UI and still succeed if submitted from the RO close form.

## Close rules today

`RepairOrderCloseoutAuthority`:

- Standard close only from ReadyPickup, Invoiced, or Completed.
- Issued invoice required.
- Balance > 0 blocks Paid; On account allowed.
- Zero balance blocks On account.
- Lost bypasses these rules (`closeVariantBypassesRules`).

Paid close posts if invoice issued, balance zero, not lost, I0 finalization ready. On-account close posts AR in the same transaction.

Zero-dollar / no-work today: Lost reasons include `diagnostic_only`, `duplicate_cleanup`, and `no_response` (`RepairOrderLostReason`). A $0 approved visit can close Paid if a final invoice exists and balance is zero. Final invoice generation currently requires Completed, Invoiced, or Ready Pickup **and** approved invoiceable work (`RepairOrderFinalInvoiceEligibility`, `GenerateInvoiceSnapshotAction::hasApprovedInvoiceableWork`). Lost bypasses those closeout invoice rules. Courtesy, trade, and goodwill currently remain in posted invoice sales; the waiver is excluded separately (`RepairOrderCollectionDisposition::excludesFromPostedSales`, `OperationalReportTotals`).

Owner-accepted D-10 split, 17 December 2026. Do not automatically classify every complimentary assessment as Lost. Do not add primary states or Kanban columns. Do not fabricate authorization, revenue, payment, invoice activity, or performed work. Binding I-B contract: [docs/operations/slice-i-b-implementation-contract.md](../../../operations/slice-i-b-implementation-contract.md).

| Scenario | Accepted outcome | Durable financial record |
| --- | --- | --- |
| Complimentary assessment performed, no repair required | Completed, No Charge | $0 invoice if approved invoiceable performed work exists; otherwise a performed-service close record. Not Lost. No invented Approved repair. |
| Complimentary assessment performed, repairs recommended but declined | Completed, No Charge for the performed assessment | Same $0 / performed-service rule. Declined recommendations stay follow-up. No sales post for unperformed repairs. |
| Customer cancels before arrival | Closed, No Sale, with reason | No invoice. Lost opportunity if a sales opportunity existed. |
| Customer declines all work, no services performed | Closed, No Sale / Lost opportunity | No invoice for unperformed work. Staff close. Do not auto-close. |
| Authorized $0 inspection or service, performed | Completed No Charge after a $0 invoice | Financially settled because no balance is owed. Not cash paid. Not Lost. |
| Warranty or comeback, no customer charge | Completed No Charge. Existing billing posture retained | Do not invent customer payment. Courtesy/goodwill waiver remains a separate collection disposition. Current posted-sales treatment of courtesy/goodwill stays until a later reporting slice changes it. |

I-A does not change closeout. Historical Lost `diagnostic_only` rows stay stored.

Unanswered recommendations are not a closeout financial gate. Paid/on-account close may proceed when performed and invoiced work is authorized and closeout rules pass. Fabricating Declined or Deferred to unlock close is forbidden. Unauthorized work actually performed or invoiced remains blocked.

Warranty coverage hardcoded to zero and unused invoice void are ledger/warranty gaps. They are confirmed, and they are not required to ship the status project. Do not fold that redesign into lifecycle slices.

## Warranty, fleet, customer-pay

Concern billing class / warranty fields exist on `RepairOrderConcern`. Mixed warranty and customer-pay on one RO is a billing split, not a second lifecycle. Waiting Warranty Approval is an optional label. Close On account covers fleet AR. Customer-pay portion still needs collection tracking via balance projection.

## Deposits, partial payments, refunds, voids

Deposits can be collected from the portal after authorization. Partial payments leave balance due. Refunds and voids are ledger operations. None of these should be implied by a board move. Closed On account remains collectible. Lost is not collectible (`allowsAccountsReceivableCollection`).

Invoice refunds require an issued invoice and a positive amount. They are not capped to money collected. Pre-invoice deposit refunds are capped to unapplied deposits (`RecordLedgerEntryAction.php:111-147`). `InvoiceStatus::Voided` is read by balance and report code; no Core writer of that status was found.

On-account close enforces unauthorized-work hard blocks and skips the paid-close unfinished-work acknowledgment (`RepairOrderOperationalOutstandingWork.php:45-47`). Unanswered recommendations are not that unfinished-work acknowledgment and must not be converted to Declined or Deferred to close. Added lines on an Approved concern do not block finish under the current temporary policy (`WorkCompletionAuthorization.php:657-669`). That added unapproved scope is an integrity concern and can be fixed on the current lifecycle. Warranty coverage in financial position is hardcoded to zero (`FinancialPositionCalculator.php:24`).

Worksheet Approved can succeed with unresolved I0 pricing. Portal and staff Record-approval cannot. Desktop-created lines with null readiness columns do not fail `BillableWorkReadiness` until those columns are written. Package, fee, and sublet lines on an Approved concern enter approved invoice dollars without labor/part coverage. Repair Action `complete` does not consult approved-scope coverage.

## Corrections after close

Terminal ROs cannot be edited (`ensureOpenForEditing`). There is no reopen. Waive copy tells staff to reopen closeout (`WaiveRepairOrderBalanceAction.php:36-38`). Invoice correction after close needs either reopen with audit or a credit/new RO. Do not rewrite historical invoices to make workflow look clean. Owner decision D-14. Explicit post after a Paid close that left `posted_at` null must remain possible.

## Comebacks

New RO linked to prior vehicle/customer. Do not reopen the closed financial document by default.

## Custom terminal statuses

`canTransitionSlug` routes close rules only when `toSlug === closed`. Custom terminal statuses skip `RepairOrderCloseoutAuthority`. `move()` still treats them as terminal for document freeze. This is a confirmed integrity defect. Later implementation must either forbid custom terminals or run closeout authority for any terminal slug.

## Lost close from Waiting Approval

Default graph allows waiting_approval → closed for admin/advisor. Current Core uses Lost from Estimates to close some no-work / declined-all visits without fabricating invoice payment. Keep an explicit close reason. Do not auto-close on decline-all without staff confirmation. Owner-accepted D-10 distinguishes Closed No Sale from Lost opportunity. The earlier recommended wording is superseded. A performed complimentary assessment is not that Lost path.

## Integrity remediation before four-state migration

These financial and closeout defects can be corrected on the current lifecycle: custom terminal closeout, closeout permission on PATCH, retreat writer, Estimate→WIP authorization safety, Ready Pickup invoice errors and `closed_at`, variant-aware menus, paid close/posting consistency, oversized refunds, Lost unpaid invoice handling, added unapproved scope on Approved concerns, and reporting `closed_at` semantics. See [IMPLEMENTATION_SLICES.md](IMPLEMENTATION_SLICES.md) Slice I-B. The first integrity PR is customer confidentiality, complete commercial presentation persistence, authorization revision integrity, doorway I0, and revoke, not this closeout group. I-A authorization snapshots reuse `EstimateTotalsCalculator`, the RO `tax_profile` stamp, and existing approved-scope commercial fields. They do not introduce a competing estimate calculator. Completed production is not paid, posted, or Closed. D-10 closeout naming is a later financial slice, not I-A.

Payment, authorization, clock, and production remain distinct. Unanswered recommendations are not a substitute integrity gate.

## I0 and hosted rollout

Any work that changes portal presentation must include I0 gates on every customer surface, including `/r/{code}`. Integrity Slice I also needs I0 on hub and posting paths. Hosted shops still on `800d0e79` must receive I0 before or with those customer-surface or posting gates. Four-state migration is not the prerequisite.
