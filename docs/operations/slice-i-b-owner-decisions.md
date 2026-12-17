# Slice I-B owner decisions

**Status:** Binding. Owner acceptance recorded 17 December 2026.
**Canonical baseline at acceptance:** `3359a555f096b1a683963e5a82d5a77a8e08f7df`
**Slice I-A:** merged through #386 and #390.
**Payment remediation #395 last reviewed HEAD:** `6975306ee58d72f59e160341da16f0402c63df74`
**Implementation:** conditionally authorized. I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main.

These decisions close the I-B architecture discussion. They are future implementation requirements. They are not implemented behavior.

An open PR, staging branch, or local test result is insufficient. The integration must preserve canonical I0 invoice readiness and I-A presentation authority.

Related contracts:

- [Implementation contract](slice-i-b-implementation-contract.md)
- [Test and dependency matrix](slice-i-b-test-and-dependency-matrix.md)
- [Staff interface design](slice-i-b-staff-interface.md)
- [Ready Pickup `closed_at` reader audit](slice-i-b-closed-at-readers.md)
- [Historical impact inventory contract](slice-i-b-historical-impact-inventory.md)
- Architecture register: [OWNER_DECISIONS.md](../engineering/research/ro-lifecycle-workflow/OWNER_DECISIONS.md)

## Hard implementation dependency

I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main.

A staging deployment, open payment pull request, local integration branch, or successful sandbox demonstration does not satisfy this dependency.

The accepted canonical payment integration must preserve:

- I0 `BillableWorkReadiness`
- I-A presentation and authorization integrity
- Collection reservation authority
- Processor outcome classification
- Historical processor and merchant identity
- Ledger and refund integrity
- Reconciliation of confirmed external charges
- Repair-order financial locking
- Idempotent settlement

The reviewed #395 invoice writer omitted the canonical I0 readiness call on `GenerateInvoiceSnapshotAction`. Payment integration must restore that call. The I-B workstream does not modify #395 and does not cherry-pick incomplete payment remediation.

I-B does not create another ledger, balance calculator, reservation authority, authorization authority, or competing financial lock.

While waiting, documentation, source-grounded test contracts, implementation sequencing, and non-mutating UI design may proceed.

## IB-01 Visit and opportunity classifications

Accepted classifications:

- Completed No Charge
- Closed No Sale
- Independent Lost opportunities

These are closeout and reporting classifications. They are not additional primary lifecycle states.

Preserve three independent facts:

1. Whether service was performed
2. How the repair order was financially resolved
3. Which recommendations were authorized, declined, deferred, or remain unanswered

A lost repair opportunity does not make an otherwise completed paid visit a lost sale.

| Example | Required outcome |
| --- | --- |
| Paid diagnostics with declined repairs | Paid close. Diagnostic revenue recognized. Declined repair opportunity retained. |
| Paid diagnostics with deferred repairs | Paid close. Deferred opportunity retained. |
| Complimentary assessment performed | Completed No Charge |
| Customer cancels before service | Closed No Sale |
| Warranty or comeback work performed at no charge | Completed No Charge. Existing billing posture retained. |
| Completed paid repair with unanswered recommendations | Paid close. Recommendations remain Recommended. |

Never fabricate a customer decision to facilitate closeout. Preserve I-A presentation revisions, authorization history, and commercial fingerprints.

## IB-02 Complimentary assessments

A complimentary assessment may close without an invoice when no approved invoiceable work exists.

Require durable evidence that the assessment or service was performed. Reuse existing repair-order, inspection, concern, production, technician, lifecycle, and audit records wherever sufficient.

Do not invent approved repair work to satisfy invoice eligibility. Do not create unnecessary duplicate service records.

Completed No Charge must remain distinguishable from Closed No Sale.

## IB-03 Authorized zero-dollar repairs

When authorized invoiceable work was performed at zero customer charge, issue a $0 invoice through the existing invoice authority.

Financially, the invoice is settled because no balance is owed. Operationally, classify the visit as Completed No Charge.

Do not fabricate payment transactions, cash collections, processor captures, customer deposits, or payment receipts implying money changed hands.

Audit payment posture, `paid_at`, receipt presentation, posted sales, vehicle counts, ARO, gross profit, and warranty reporting.

Preserve legitimate direct costs incurred on no-charge work. The advisor must be able to distinguish a zero-dollar settled invoice from an invoice that was actually paid.

## IB-04 Invoice issuance configuration

Support automatic and manual invoice issuance.

Automatic issuance is the default for existing shops and newly installed shops. When an eligible repair order transitions to Ready Pickup, issue the invoice through `GenerateInvoiceSnapshotAction`.

Manual issuance: an authorized advisor explicitly issues the invoice after the applicable completion requirements are satisfied. Ready Pickup does not automatically issue an invoice in this mode.

Shop-level setting, consistent with existing settings architecture:

| Field | Values | Default |
| --- | --- | --- |
| `shop_settings.invoice_issue_mode` | `ready_pickup`, `manual` | `ready_pickup` |

Existing shops retain automatic issuance after migration. New shops default to automatic issuance.

Staff setting label: **Invoice issuance**. Choices:

- Automatically issue invoices when vehicles are ready for pickup.
- Issue invoices manually.

Both modes use the same invoice authority, I0 readiness, authorization rules, reservation protections, and financial controls. Do not implement separate invoice calculators or writers.

Automatic issuance and the associated Ready Pickup transition succeed atomically. If required invoice issuance fails:

- Do not change lifecycle status
- Do not stamp `closed_at`
- Do not leave a partial invoice
- Show an actionable failure reason

A legitimate no-invoice complimentary assessment must not be forced into an invalid invoice operation.

Document generation failure may remain separately retryable after successful invoice issuance. Do not misrepresent document availability.

## IB-05 Ready Pickup integrity

Ready Pickup is not financial closeout. It must not stamp `closed_at`.

Preserve the distinction between work completed, vehicle ready for pickup, invoice issued, payment received, sale posted, and repair order closed.

Audit all current readers of `closed_at` and any operational reporting that treats Ready Pickup as Closed. See [slice-i-b-closed-at-readers.md](slice-i-b-closed-at-readers.md).

Do not introduce the future four-state lifecycle redesign in I-B.

## IB-06 On-account sales recognition

Recognize sales and establish accounts receivable atomically.

A completed $1,000 invoice placed on account contributes to recognized operational sales, applicable gross profit, ARO, and posted repair-order reporting even when no cash has been collected.

Use the existing sales posting and receivables authorities.

- `posted_at` represents sales recognition
- `posted_to_receivables_at` represents establishment of the collectible receivable

On-account close establishes both within the same transaction. Do not require a zero remaining balance for valid on-account sales recognition. Do not weaken other posting readiness requirements.

Subsequent collection increases recorded cash collection, reduces the outstanding receivable, preserves the original sales recognition date, and never recognizes the same revenue twice.

Test partial deposits, partial payments, taxes, discounts, shop fees, refunds, write-offs, and subsequent AR collections.

Recognized revenue excludes sales tax where existing reporting defines pre-tax sales. Preserve accurate direct costs and gross profit.

Audit all affected reporting consumers. Do not introduce a separate accounting ledger.

## IB-07 Paid closeout

Paid close requires:

- Valid issued invoice
- Zero remaining balance
- Applicable authorization and completion requirements
- Required unfinished-work acknowledgment
- No unresolved collection reservation
- Successful sales posting
- Required permissions

Closeout and posting succeed atomically. If posting is blocked or fails, normal Paid close fails without leaving a closed, paid, unposted repair order.

Preserve the explicit posting recovery path for historical repair orders that are already closed and paid but unposted. Do not silently rewrite historical records.

## IB-08 Lost and unpaid invoices

An issued unpaid invoice cannot be abandoned through Lost or Closed No Sale.

Require financial resolution through an existing authorized mechanism, such as collection, valid on-account close, or an explicitly authorized and audited waiver or write-off.

Do not automatically waive balances. Do not introduce invoice voiding or destructive invoice cancellation as part of I-B. Do not hide receivables from financial reporting by changing a lifecycle label.

A Lost opportunity remains independently reportable without erasing a legitimate sale.

## IB-09 Unfinished authorized work

Paid and On Account close require the same unfinished-work acknowledgment.

The acknowledgment identifies the unfinished authorized work and records the responsible actor, reason, and time.

Do not mark unfinished work completed merely because an advisor acknowledges it. Do not bypass existing authorization, financial readiness, or customer billing protections.

Acknowledgment is an operational exception. It is not permission to bill unauthorized or unperformed work.

## IB-10 Additional Recommended work

Additional Recommended work must not block completion of previously authorized work solely because the new recommendation remains unanswered.

Preserve existing valid authorization. New scope remains subject to its own presentation and approval requirements.

Do not silently include new Recommended work in approved totals, final invoices, customer payment requests, or authorized production scope.

Do not automatically mark additional recommendations Declined or Deferred when the repair order closes. Preserve the existing recommendation history for follow-up and reporting.

## IB-11 Terminal permissions and custom statuses

Every terminal transition requires:

- `repair_orders.closeout`
- Applicable catalog transition permissions
- Applicable financial closeout authority
- Applicable collection reservation checks

Enforce these requirements server-side across desktop, mobile, Today, queue actions, review requests, and direct HTTP requests. Lifecycle or operations access alone is insufficient.

Remove compatibility fallbacks that silently restore a removed close transition.

Custom terminal labels must not bypass financial integrity. Custom non-terminal transitions must respect the configured catalog and applicable closeout requirements.

Closed remains terminal. Reopen is deferred to the separately approved later slice. Correct misleading UI copy that instructs users to reopen a repair order when no supported reopen action exists.

## Additional binding implementation requirements

### Retreat and lifecycle authority

Remove direct `waiting_approval` status writes from the retreat path. Use `RepairOrderLifecycleTransition` and the accepted authorization and financial authorities.

Preserve existing approved work and I-A presentation history. Retreat must not bypass collection reservations, invoice restrictions, or terminal integrity.

Do not implement the broader I-C permission and lifecycle redesign.

### Refund and void integrity

Reuse the accepted payment and ledger authorities.

Refunds are limited to the remaining refundable amount actually collected, accounting for prior refunds and processor settlement.

Serialize relevant closeout, refund, void, and collection operations using the accepted repair-order financial lock.

Do not treat a processor-settled capture as a voidable cash entry. Do not introduce a post-close reopen path. Preserve existing legitimate post-close financial correction and credit-due workflows. Do not automatically refund over-collections.

Coordinate confirmed external charge reconciliation with the accepted payment implementation.

### Staff experience

Use existing Tabler components and established ARK interaction patterns.

Closeout actions communicate actual shop operations:

- Complete Service
- Ready for Pickup
- Issue Invoice
- Close Paid
- Close On Account
- Completed No Charge
- Close No Sale
- Mark Lost

Show actions appropriate to the current repair order. When an action is blocked, provide an actionable reason. Do not claim an invoice, payment, posting, or closeout succeeded before its authoritative operation succeeds.

Staff-facing copy uses professional shop terminology. No developer instructions, internal class names, or em dashes.

### Historical data protection

Do not automatically reinterpret historical Lost `diagnostic_only` records. Do not automatically backdate sales recognition. Do not bulk-post historical on-account repair orders. Do not fabricate historical invoice, payment, authorization, or completion evidence.

Prepare a separate read-only impact inventory. Historical recovery requires separate owner authorization. See [slice-i-b-historical-impact-inventory.md](slice-i-b-historical-impact-inventory.md).

## Out of scope

Do not begin I-C, the four-state lifecycle redesign, Shop Board redesign, issue #388, or reopen implementation.

Do not merge an implementation pull request without separate owner authorization.

Do not deploy, advance hosted dependency pins, run live migrations, perform live payments, or mutate historical production records.
