# Slice I-B staff interface design

**Status:** Non-mutating design. Not implemented. I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main.
**Owner decisions:** [slice-i-b-owner-decisions.md](slice-i-b-owner-decisions.md)
**Accessibility target:** WCAG 2.2 AA. This design is not an accessibility claim.

Use existing Tabler operations chrome, the current repair-order workspace, financial rail, and lifecycle select contract. Do not introduce a four-state redesign or Shop Board redesign.

Staff copy uses shop language. No class names, developer instructions, or em dashes.

## Facts the advisor must be able to see separately

| Fact | Staff meaning |
| --- | --- |
| Work completed | Authorized service is finished |
| Ready for Pickup | Vehicle can be handed off. This is not closeout. |
| Invoice issued | Final invoice exists |
| Payment received | Money was collected |
| Sale posted | Sale is in posted sales |
| Repair order closed | Visit is terminal |

Ready for Pickup must not display as Closed. A zero-dollar settled invoice must not display as cash paid.

## Action set

Show only actions that apply to the current repair order. When an action is blocked, keep it visible if the current menu already shows blocked lifecycle choices, and show the blocking reason.

| Action | When it applies | Success claim only after |
| --- | --- | --- |
| Complete Service | Authorized work can be marked complete | Lifecycle move succeeds |
| Ready for Pickup | Completed eligible repair order | Transition succeeds. If automatic invoice issuance is required, invoice issue also succeeded. |
| Issue Invoice | Manual mode, or automatic mode recovery after a failed or skipped issue, when invoice eligibility is met | `GenerateInvoiceSnapshotAction` succeeds |
| Close Paid | Issued invoice, zero remaining balance, closeout permission | Close and sales posting both succeed |
| Close On Account | Issued invoice, remaining balance, closeout permission | Close, AR posting, and sales recognition all succeed |
| Completed No Charge | Performed assessment or authorized no-charge work | Close succeeds. $0 invoice exists when authorized invoiceable work was performed. |
| Close No Sale | No performed billable service, no unpaid issued invoice | Close succeeds |
| Mark Lost | Lost opportunity close that does not abandon an unpaid issued invoice | Close succeeds |

Current labels `Closed - Paid`, `Closed - On account`, `Closed - Lost`, `Generate Final Invoice`, and `Post to sales` are replaced by the accepted shop actions when I-B implements the staff surface.

## Invoice issuance setting

Shop settings, Workflow, same Tabler select-group pattern as inspection policy.

**Invoice issuance**

- Automatically issue invoices when vehicles are ready for pickup.
- Issue invoices manually.

Save uses `settings.manage`. Changing the setting does not rewrite invoices already issued.

## Payment posture copy

| Condition | Label | Hint |
| --- | --- | --- |
| No invoice | Current pre-invoice posture | Keep current deposit guidance |
| Invoice issued, balance due | Invoice issued | Collect payment or place on account at close |
| Cash collected, balance zero | Paid | Money collected. Ready to close. |
| Zero-dollar invoice, no collection | Settled. No balance due. | No payment was collected. |
| Courtesy, trade, or goodwill waiver | Current waiver posture | Invoice stays in posted sales. Waiver is separate. |
| Posted | Posted | Included in posted sales |
| On account closed, unpaid | On account | Sale recognized. Balance remains in Accounts Receivable. |

Do not print a payment receipt for a zero-dollar settlement. Do not show `paid_at` as a collection date when no money was collected.

## Blocked actions

Examples of actionable reasons, using existing closeout and readiness messages where they already exist:

- Issue the final invoice before closing this repair order.
- Collect the remaining balance, place the invoice on account, or record an authorized waiver before closing.
- A card payment is still in progress. Finish or cancel that payment before closing this repair order.
- Unfinished authorized work remains. Record why you are proceeding.
- Approved work is not ready to invoice. Resolve selling price, fitment, or unknown cost first.
- This repair order is closed.

Do not offer Mark Lost or Close No Sale when an unpaid issued invoice remains.

## Failure recovery

- Automatic invoice failure leaves the repair order in its previous status. The advisor sees the invoice failure reason and can retry Issue Invoice or correct the blocking work.
- Paid close posting failure leaves the repair order open. The advisor sees the posting reason.
- On-account close failure leaves the repair order open. The advisor sees the AR or sales posting reason.
- PDF failure after invoice issue offers retry. The invoice itself remains issued.

## Settings and closeout permissions

Close, invoice issue, and post remain closeout actions. Lifecycle permission alone must not present those actions as available. Hidden controls are not authorization.

## Out of scope for this design

I-C permission redesign, four-state lifecycle, Shop Board redesign, issue #388, and reopen.
