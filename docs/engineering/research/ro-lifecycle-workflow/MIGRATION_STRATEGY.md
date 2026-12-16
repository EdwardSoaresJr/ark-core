# Migration strategy

Do not run this against live environments in this assignment. Live status distributions were not queried.

## Principles

- Preserve historical slugs, variants, timestamps, approval events, invoices, payments, portal codes, and tokens.
- New projections may map old slugs; old event payloads keep original `from_status` / `to_status`.
- Ambiguous legacy states are not guessed into a false primary meaning.
- Application rollback must still read old slugs.
- Tenant-local migration; partial failure must be retryable.
- Hosted rolling upgrade: old code must tolerate new columns if added; new code must tolerate unmigrated rows.

## Inventory of persisted RO statuses

System slugs listed in the inventory. Custom shop statuses live in `ro_statuses` with `is_system=false`. Variants on Closed. Legacy `awaiting_approval` already normalizes to `waiting_approval`.

Unknown slug currently displays/falls back as Draft via `RepairOrderStatus::fromSlug`. Migration must not rely on that fallback.

## Mapping

| Legacy | Primary | Optional label | Derived blockers | Ambiguity |
| --- | --- | --- | --- | --- |
| `draft` | Estimates | none | unreleased | Empty vs started internal draft. Keep internal draft flag. |
| `estimate` | Estimates | Building Estimate | unreleased unless already presented | Presentation did not exist; see backfill |
| `waiting_approval` | Estimates if no approved work; else WIP | Waiting Approval | awaiting authorization | Could be first estimate or post-revocation retreat. If any Approved concern exists, primary WIP. |
| `approved` | WIP | Ready for Work if not started | unassigned / parts | |
| `waiting_parts` | WIP | Waiting Parts | parts if still unresolved | If parts now resolved, do not keep blocker; label may remain until cleared |
| `ready_for_work` | WIP | Ready for Work | | Hidden today |
| `in_progress` | WIP | Repairing optional | | |
| `quality_check` | WIP | Quality Control | QC pending if shop enables QC | |
| `completed` | Completed | | unpaid / unreleased vehicle | |
| `invoiced` | Completed | | unpaid | Document state, not primary |
| `ready_pickup` | Completed | Ready for Pickup | unpaid / unreleased | |
| `closed` | Closed | variant paid/on_account/lost | AR if on account | |
| custom non-terminal | map by shop lane: Estimates / WIP / Completed, else WIP | custom label slug preserved | | Owner must confirm mapping for custom slugs that do not match default lanes. Current close and some reports already drop custom slugs. |
| custom terminal | **do not auto-map to Closed** | keep slug readable | | Ambiguous financial close. Require owner mapping before treating as Closed. Scoreboard already hides custom terminals from open; pulse still counts them. |

## Presentation backfill

If a concern is already Recommended/Approved/Declined/Deferred and a customer token or hub code exists, treat those concerns as presented. Otherwise customers mid-authorization would lose access. Unpresented Draft stays hidden. Owner may choose a stricter lockout; default is no surprise lockout.

## Concern and Repair Action compatibility

Keep current concern dispositions and production statuses. Do not invent a new authorization enum. Historical `ConcernDispositionChanged` events keep `new_disposition`. Portal/staff Record-approval rows that never wrote that event stay historical; new code must not rewrite them. Repair Action status remains stored and becomes a projection. Flag-recognition rows keep their original technician attribution.

## Open vs closed ROs

Open: write primary projection fields if added; keep `status` slug during compatibility window.  
Closed: do not rewrite status; projection reads Closed.  
Invoices/payments: untouched.

## Compatibility window

1. Add nullable primary/label/presentation columns.
2. Dual-read: new UI uses projection; old menus still understand slugs.
3. Dual-write: lifecycle authority writes both legacy slug and primary until reports are migrated.
4. Reports switch to primary + events.
5. Stop writing obsolete slugs for new moves; historical rows unchanged.

## Rolling SaaS upgrade

Stancl pin moves only after Core merge and a pin PR. Tenants migrate independently. A shop on old Core must keep working against old columns. New columns nullable.

## Application rollback

Rollback application to previous Core must ignore unknown columns and continue using `status` slugs. Do not drop legacy slugs in the first release.

## Partial recovery

Migration job records per-tenant progress. Failed tenant retries from last RO id. Never rewrite closed financial documents to “fix” a partial run.

## Custom status mapping workshop

Before implementation, export distinct `repair_orders.status` values per tenant (read-only diagnostic, not in this assignment). Owner maps each custom slug to primary + label. Catalog settings cannot archive a status today, so migration must not assume archived custom slugs already exist as a first-class state.

## What not to do

- Delete Draft rows.
- Rewrite ApprovalEvent history.
- Reissue tokens and invalidate customer links without cause.
- Treat Ready Pickup as Closed in stored history.
- Execute migrate on production from this packet.
