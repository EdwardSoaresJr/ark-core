# Slice I-B historical impact inventory

**Status:** Read-only contract. Not executed against production. Recovery requires separate owner authorization.
**Canonical baseline:** `3359a555f096b1a683963e5a82d5a77a8e08f7df`

I-B implementation must not reinterpret, backdate, bulk-post, or fabricate historical records. This inventory is prepared after implementation verification and before any recovery proposal.

Do not run this inventory against a live shop unless the owner authorizes that exact read. Local or disposable copies are the preparation path.

## Required categories

For each category return counts, affected repair-order identifiers, monetary exposure, available evidence, and a proposed recovery category. Recovery categories are proposals only.

| Category | Selection | Money | Evidence to retain |
| --- | --- | --- | --- |
| Closed Paid, unposted | `status = closed`, `close_variant_key = paid`, `posted_at` null | Frozen invoice total, remaining balance | Invoice, ledger, close event |
| On-account without `posted_at` | `close_variant_key = on_account`, `posted_at` null | Frozen invoice total, remaining balance, AR posted timestamp | Invoice, `posted_to_receivables_at`, ledger |
| Ready Pickup with `closed_at` | `status = ready_pickup`, `closed_at` not null | Invoice and balance if present | Lifecycle events, invoice issue time |
| Custom terminal without valid close variant | Catalog terminal slug other than Closed, or Closed with missing or unknown variant | Invoice and balance if present | Catalog definition, status, variant |
| Lost with issued unpaid invoice | `close_variant_key = lost`, issued invoice, remaining balance greater than zero | Remaining balance | Invoice, lost reason, ledger |
| Historical no-charge visits classified Lost | Lost, especially `diagnostic_only`, with performed assessment or no-charge evidence | Usually zero customer charge | Inspection, concern production, lifecycle, lost reason |
| Inconsistent zero-dollar payment posture | Issued invoice total zero, `payment_status` Paid, no payment or deposit rows | Zero invoice total. Do not treat as cash collected | Invoice snapshot, ledger, `paid_at` |
| Historical reporting exposure | Rows in the categories above that current reports omit or misclassify | Posted sales omitted, AR hidden, Ready Pickup counted closed, Lost unpaid invoices | Current report queries versus inventory rows |

## Proposed recovery categories

These are labels for a later owner decision. I-B does not apply them.

| Recovery category | Meaning |
| --- | --- |
| Leave stored | Historical fact remains. Reports may footnote exposure. |
| Explicit post recovery | Staff uses the existing post path for a closed paid unposted repair order |
| Future sales recognition recovery | Separate authorization required before writing `posted_at` on historical on-account rows |
| Future close-date recovery | Separate authorization required before clearing Ready Pickup `closed_at` |
| Future Lost invoice recovery | Separate authorization required before changing Lost unpaid invoices |
| Future no-charge reclassification | Separate authorization required before rewriting Lost `diagnostic_only` |
| Insufficient evidence | Do not invent invoice, payment, authorization, or completion facts |

## Output contract

The inventory report includes:

- Shop or tenant identity
- Query time
- Canonical Core SHA
- Counts by category
- Repair-order identifiers
- Invoice totals and remaining balances
- Whether `posted_at`, `posted_to_receivables_at`, invoice, ledger, inspection, and presentation evidence exist
- Proposed recovery category
- Confirmation that no row was mutated

## Out of scope

Live production mutation, hosted migration, bulk posting, Lost reinterpretation, and reopen.
