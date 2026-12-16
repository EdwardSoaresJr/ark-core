# Migration strategy

Do not run this against live environments in this assignment. Live status distributions were not queried.

Integrity remediation in Slice I does not require four-state migration. Presentation classification is required before hiding currently visible Recommended work.

## Principles

- Preserve historical slugs, variants, timestamps, approval events, invoices, payments, portal codes, and tokens.
- New projections may map old slugs. Old event payloads keep original `from_status` / `to_status`.
- Do not assume Approved means production started.
- Do not assume Waiting Parts means every authorized concern is blocked.
- Do not assume Closed means verified financial closeout.
- Do not assume Draft means the vehicle is not physically present.
- Do not assume estimate presentation means all current recommendations were presented.
- Ambiguous historical records stay ambiguous until classified.
- Token or hub existence is not presentation of all Recommended work.
- Newly added work is never classified as previously presented.
- Previously valid approvals and contractual documents stay intact.
- Simultaneous Estimates and Shop Board appearance must not rewrite financial or production history.
- Do not reuse `BackfillRepairOrderStatusCatalogCommand` or legacy import Closed mapping as the new migration authority.

## Inventory of persisted RO statuses

System slugs listed in the inventory. Custom shop statuses live in `ro_statuses`. Unknown slug currently falls back to Draft via `fromSlug`. Migration must not rely on that fallback.

## Mapping

| Legacy | Primary | Estimates workspace | Production board | Ambiguity |
| --- | --- | --- | --- | --- |
| `draft` | Estimates | unfinished | — unless check-in visibility | Empty vs started internal draft. Vehicle may already be present. |
| `estimate` | Estimates | preparing | — | Presentation did not exist as a first-class record. |
| `waiting_approval` | Estimates unless production already started | awaiting approval if classified presented | diagnosis production if already started | Could be first estimate or post-revocation retreat. Not presentation proof. |
| `approved` | WIP if authorized work is being managed | remaining unapproved recs | Ready for Work, Waiting Parts, or In Progress from evidence | Current authorization advance writes Approved. Do not invent In Progress. |
| `waiting_parts` | WIP if authorized work is being managed | remaining recs | Waiting Parts only if remaining authorized work cannot proceed | Do not invent In Progress from a parts slug. |
| `ready_for_work` | WIP | remaining recs | Ready for Work if vehicle present and work can start | Hidden today. Not commencement. |
| `in_progress` | WIP | additional recs | In Progress if commencement evidence exists; else Ready for Work | Current slug may have been set by authorization-era workflow. Prefer production evidence. |
| `quality_check` | WIP | additional recs | In Progress with QC label if enabled | |
| `completed` | Completed | follow-up recs | Completed | Unanswered recommendations stay follow-up. |
| `invoiced` | Completed | follow-up recs | Completed | Document state. |
| `ready_pickup` | Completed | follow-up recs | Completed | `closed_at` on Ready Pickup is not Closed. |
| `closed` | Closed | follow-up opportunities only | — | Imported Closed is not verified closeout (DEF-68). |
| custom non-terminal | map by shop/owner to primary + production placement | if sales work remains | mapped column or derived placement | Do not guess. |
| custom terminal | **do not auto-map to Closed** | | | Ambiguous financial close. |

## Presentation classification

Classify each concern on an open RO. Do not infer a class from “a token exists.”

| Class | Evidence | Customer visibility after cutover | Recovery |
| --- | --- | --- | --- |
| Verified previously presented | Presentation/send/view record that names this concern or the estimate revision that contained it | Remains visible and authorizable if still Recommended | Keep links. |
| Previously authorized | `ApprovalEvent` / concern Approved, including later declined or deferred after a recorded decision | Remains visible as authorized or decided history | Preserve amounts and events. |
| Incidental link | Token, hub, short link, login Review estimate, print QR, or vehicle PDF minted without a presentation record | Unpresented Recommended stays hidden | Existing URL may still open, filtered. Staff can present to restore review. |
| Ambiguous legacy exposure | Recommended work currently visible, with send/view evidence that does not identify concern scope | Hold as ambiguous | Keep currently visible Recommended work available until the customer decides or staff re-present. Do not treat later Recommended additions as presented. |
| New after link | Concern created or moved to Recommended after the token/hub was minted, with no presentation row | Hidden until presented | Same token remains valid for already classified work. |

Draft stays hidden. Approved, and previously presented Declined/Deferred, stay visible.

## Staged release migration

1. Slice I-A: I0 on every doorway; stop incidental minting; add revoke; classify before hiding in-flight Recommended work.
2. Add nullable presentation columns. Dual-read uses the classification table, not “token exists.”
3. Write presentation rows only for verified presented and previously authorized work.
4. Turn on the unpresented filter for new Recommended work immediately.
5. Slice L mapping is independent of presentation classification.
6. Estimates workspace and four-column board read the new projections. They do not rewrite invoices or approvals.

## In-flight customer recovery

1. Keep the current token/hub URL valid.
2. Show verified-presented and previously authorized work.
3. For ambiguous legacy exposure, keep currently visible Recommended concerns available for that open window and show staff a recover/re-present banner.
4. Hide new-after-link concerns until presentation.
5. If I0 fails, hide prices and authorize. Do not 422 the whole portal page.
6. Replacement mint after revoke happens only through presentation.

Do not mass-revoke open customer links.

## Open vs closed ROs

Open: write primary projection fields if added; keep `status` slug during compatibility.  
Closed: do not rewrite status. Unanswered recommendations remain follow-up.  
Invoices/payments: untouched.  
Imported Closed: historical, not verified closeout.

## Compatibility window

1. Add nullable primary/label/presentation/commencement columns.
2. Dual-read.
3. Dual-write until reports migrate.
4. Reports switch after Slice I date fixes.
5. Stop writing obsolete slugs for new moves.

## Rolling SaaS upgrade

Stancl pin moves only after Core merge and a pin PR. Tenants migrate independently. Hosted customer-surface work still requires I0 on the pin (D-21).

## Application rollback

Previous Core ignores unknown columns and continues using `status` slugs. Presentation dual-read must not 404 a still-valid token solely because old code ignores presentation columns.

## What not to do

- Delete Draft rows.
- Rewrite ApprovalEvent history.
- Treat Ready Pickup as Closed in stored history.
- Classify token existence as presentation of every Recommended concern.
- Auto-present newly added work.
- Fabricate Declined/Deferred.
- Treat imported Closed rows as verified closeout.
- Reuse backfill or import writers.
- Double-count a dual-listed RO in sales or production metrics.
- Execute migrate on production from this packet.
