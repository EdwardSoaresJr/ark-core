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
| Posted | Paid close `postWhenReady`; explicit post route requires `repair_orders.closeout` | Unchanged rules |
| Closed | Variants paid / on_account / lost | Primary Closed |

Ready Pickup invoice auto-issue catches `RuntimeException` and logs (`RepairOrderLifecycleTransition.php:399-408`). The status still moves. That can leave Ready Pickup without an invoice. Close then blocks on missing invoice for non-lost variants.

## Close rules today

`RepairOrderCloseoutAuthority`:

- Standard close only from ReadyPickup, Invoiced, or Completed.
- Issued invoice required.
- Balance > 0 blocks Paid; On account allowed.
- Zero balance blocks On account.
- Lost bypasses these rules (`closeVariantBypassesRules`).

Paid close posts if invoice issued, balance zero, not lost, I0 finalization ready. On-account close posts AR in the same transaction.

Zero-dollar / no-work: Lost reasons include diagnostic_only, duplicate_cleanup, no_response. A $0 approved visit can close Paid if invoice exists and balance is zero. No-work should not post as sales if Lost. Owner decision D-10.

## Warranty, fleet, customer-pay

Concern billing class / warranty fields exist on `RepairOrderConcern`. Mixed warranty and customer-pay on one RO is a billing split, not a second lifecycle. Waiting Warranty Approval is an optional label. Close On account covers fleet AR. Customer-pay portion still needs collection tracking via balance projection.

## Deposits, partial payments, refunds, voids

Deposits can be collected from the portal after authorization. Partial payments leave balance due. Refunds and voids are ledger operations. None of these should be implied by a board move. Closed On account remains collectible. Lost is not collectible (`allowsAccountsReceivableCollection`).

## Corrections after close

Terminal ROs cannot be edited (`ensureOpenForEditing`). There is no reopen. Invoice correction after close needs either reopen with audit or a credit/new RO. Do not rewrite historical invoices to make workflow look clean. Owner decision D-14.

## Comebacks

New RO linked to prior vehicle/customer. Do not reopen the closed financial document by default.

## Custom terminal statuses

`canTransitionSlug` routes close rules only when `toSlug === closed`. Custom terminal statuses skip `RepairOrderCloseoutAuthority`. `move()` still treats them as terminal for document freeze. This is a confirmed integrity defect. Later implementation must either forbid custom terminals or run closeout authority for any terminal slug.

## Lost close from Waiting Approval

Default graph allows waiting_approval → closed for admin/advisor. Lost from Estimates is how shops close no-work / declined-all without fabricating invoice payment. Keep an explicit close reason. Do not auto-close on decline-all without staff confirmation.

## I0 and hosted rollout

Any lifecycle implementation that changes portal presentation must include I0 gates on every customer surface, including `/r/{code}`. Hosted shops still on `800d0e79` must receive I0 before or with release-visibility work.
