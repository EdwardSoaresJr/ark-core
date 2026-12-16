# Migration strategy

Do not run this against live environments in this assignment. Live status distributions were not queried.

Integrity remediation in Slice I does not require this migration. Four-state projection and presentation backfill do.

## Principles

- Preserve historical slugs, variants, timestamps, approval events, invoices, payments, portal codes, and tokens.
- New projections may map old slugs; old event payloads keep original `from_status` / `to_status`.
- Ambiguous legacy states are not guessed into a false primary meaning.
- Application rollback must still read old slugs.
- Tenant-local migration; partial failure must be retryable.
- Hosted rolling upgrade: old code must tolerate new columns if added; new code must tolerate unmigrated rows.
- Token or hub existence is not proof that every Recommended concern was intentionally presented.
- Newly added work is never classified as previously presented.
- Previously valid approvals and contractual documents stay intact.

## Inventory of persisted RO statuses

System slugs listed in the inventory. Custom shop statuses live in `ro_statuses` with `is_system=false`. Variants on Closed. Legacy `awaiting_approval` already normalizes to `waiting_approval`.

Unknown slug currently displays/falls back as Draft via `RepairOrderStatus::fromSlug`. Migration must not rely on that fallback.

## Mapping

| Legacy | Primary | Optional label | Derived blockers | Ambiguity |
| --- | --- | --- | --- | --- |
| `draft` | Estimates | none | unreleased | Empty vs started internal draft. Keep internal draft flag. |
| `estimate` | Estimates | Building Estimate | unreleased unless classified presented | Presentation did not exist as a first-class record |
| `waiting_approval` | Estimates unless production already started | Waiting Approval | awaiting authorization | Could be first estimate or post-revocation retreat. If production already started, keep WIP. Do not treat Waiting Approval as presentation proof. |
| `approved` | Estimates until Start Work or production start; WIP only if production already started | Ready for Work | unassigned / parts / authorized-not-started | Current authorization advance writes Approved then Ready for Work. Mapping must not invent Repairing. Shop auto-advance, once configured, is a forward setting, not a reason to rewrite historical `approved` rows into Repairing. |
| `waiting_parts` | WIP if Start Work or production already occurred; else Estimates with a parts blocker | Waiting Parts | parts if still unresolved | If parts now resolved, do not keep blocker; label may remain until cleared. Do not invent Repairing from a parts slug. |
| `ready_for_work` | Estimates until Start Work or production start | Ready for Work | authorized, not necessarily started | Hidden today. Current authorization advance writes this slug. Mapping must not invent Repairing. |
| `in_progress` | WIP | Repairing optional | | Production fact, not merely authorization |
| `quality_check` | WIP | Quality Control | QC pending if shop enables QC | |
| `completed` | Completed | | unpaid / unreleased vehicle | Unanswered recommendations stay follow-up, not forced Declined |
| `invoiced` | Completed | | unpaid | Document state, not primary |
| `ready_pickup` | Completed | Ready for Pickup | unpaid / unreleased | `closed_at` on Ready Pickup is not Closed |
| `closed` | Closed | variant paid/on_account/lost | AR if on account | Unanswered recommendations remain follow-up opportunities |
| custom non-terminal | map by shop lane: Estimates / WIP / Completed, else WIP | custom label slug preserved | | Owner must confirm mapping for custom slugs that do not match default lanes. Current close and some reports already drop custom slugs. |
| custom terminal | **do not auto-map to Closed** | keep slug readable | | Ambiguous financial close. Require owner mapping before treating as Closed. Scoreboard already hides custom terminals from open; pulse still counts them. |

## Presentation classification

Classify each concern on an open RO. Do not infer a class from “a token exists.”

| Class | Evidence | Customer visibility after cutover | Recovery |
| --- | --- | --- | --- |
| Verified previously presented | Presentation/send/view record that names this concern or the estimate revision that contained it, or staff present action once that action exists | Remains visible and authorizable if still Recommended | Keep links. Do not re-hide mid-review. |
| Previously authorized | `ApprovalEvent` / concern Approved, including later declined or deferred after a recorded decision | Remains visible as authorized or decided history | Preserve amounts and events. Do not rewrite. |
| Incidental link | Token, hub code, short link, login Review estimate, print QR, or vehicle PDF minted without a presentation record | Unpresented Recommended stays hidden | Existing URL may still open, but snapshot filters to presented/authorized/decided-presented work only. Staff can present to restore the in-flight review. |
| Ambiguous legacy exposure | Recommended work currently visible on a living token/hub, with send or view evidence that does **not** identify concern scope | Hold as ambiguous | Default recovery: keep currently visible Recommended work available until the customer decides or staff re-presents, and log the ambiguity. Do not hide a customer who is mid-authorization solely because scope evidence is incomplete. Do not treat the whole RO’s later Recommended additions as presented. |
| New after link | Concern created or moved to Recommended after the token/hub was minted, with no presentation row | Hidden until presented | Same living token remains valid for already classified work. |

Draft stays hidden in every class. Approved, and previously presented Declined/Deferred, stay visible.

## Staged release migration

1. Slice I: I0 on every doorway; stop incidental Review-estimate minting where it bypasses I0; add revoke; do not yet hide currently visible Recommended work.
2. Add presentation columns, nullable. Dual-read: missing presentation on an open RO uses the classification table, not “token exists.”
3. Classify open ROs. Write presentation rows only for verified presented and previously authorized work. Ambiguous legacy exposure gets a recovery flag, not a silent present-all.
4. Turn on the unpresented filter for new Recommended work immediately. Customers reviewing a classified estimate keep that revision.
5. Staff re-present ambiguous ROs if the shop wants a clean presentation record.
6. Slice L primary-state mapping is independent of presentation classification. Do not wait for four-state UI to hide newly added Recommended work.

## In-flight customer recovery

If a customer is reviewing an estimate during cutover:

1. Keep the current token/hub URL valid.
2. Show every concern classified verified-presented or previously authorized.
3. For ambiguous legacy exposure, keep currently visible Recommended concerns available for that open session/window and show staff a recover/re-present banner.
4. Hide any concern classified new-after-link until presentation.
5. If I0 fails, hide prices and authorize, do not 422 the whole portal page.
6. If the shop revokes a leaked URL, mint a replacement only through presentation.

Do not mass-revoke open customer links as the backfill.

## Concern and Repair Action compatibility

Keep current concern dispositions and production statuses. Do not invent a new authorization enum. Historical `ConcernDispositionChanged` events keep `new_disposition`. Portal/staff Record-approval rows that never wrote that event stay historical; new code must not rewrite them. Repair Action status remains stored and becomes a projection. Flag-recognition rows keep their original technician attribution. Unanswered Recommended concerns on closed ROs become follow-up records; do not rewrite them to Declined or Deferred.

## Open vs closed ROs

Open: write primary projection fields if added; keep `status` slug during compatibility window.  
Closed: do not rewrite status; projection reads Closed. Unanswered recommendations remain follow-up.  
Invoices/payments: untouched.

## Compatibility window

1. Add nullable primary/label/presentation columns.
2. Dual-read: new UI uses projection; old menus still understand slugs.
3. Dual-write: lifecycle authority writes both legacy slug and primary until reports are migrated.
4. Reports switch to primary + events after Slice I has already corrected `closedBetween` / `closed_at` on current slugs.
5. Stop writing obsolete slugs for new moves; historical rows unchanged.

## Rolling SaaS upgrade

Stancl pin moves only after Core merge and a pin PR. Tenants migrate independently. A shop on old Core must keep working against old columns. New columns nullable. Hosted customer-surface work still requires I0 on the pin (D-21).

## Application rollback

Rollback application to previous Core must ignore unknown columns and continue using `status` slugs. Do not drop legacy slugs in the first release. Presentation dual-read must not 404 a still-valid token solely because presentation columns are ignored by old code.

## Partial recovery

Migration job records per-tenant progress. Failed tenant retries from last RO id. Never rewrite closed financial documents to “fix” a partial run. A failed presentation classification leaves that RO in ambiguous legacy exposure until retry.

## Custom status mapping workshop

Before implementation, export distinct `repair_orders.status` values per tenant (read-only diagnostic, not in this assignment). Owner maps each custom slug to primary + label. Catalog settings cannot archive a status today, so migration must not assume archived custom slugs already exist as a first-class state.

## What not to do

- Delete Draft rows.
- Rewrite ApprovalEvent history.
- Reissue tokens and invalidate customer links without cause.
- Treat Ready Pickup as Closed in stored history.
- Classify token existence as presentation of every Recommended concern.
- Auto-present newly added work.
- Fabricate Declined/Deferred to make a closed RO look fully decided.
- Execute migrate on production from this packet.
- Reuse `BackfillRepairOrderStatusCatalogCommand` or legacy import Closed mapping as the four-state writer.
- Treat imported Closed rows as verified closeout. Unmapped import statuses became Closed without invoice, payment, or posting gates (DEF-68).
