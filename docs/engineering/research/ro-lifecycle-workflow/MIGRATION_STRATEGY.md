# Migration strategy

Do not run this against live environments in this assignment. Live status distributions were not queried.

Integrity remediation in Slice I does not require four-state migration. I-A requires presentation classification, complete commercial presentation persistence, and a minimal RO recovery action before any customer doorway can claim confidentiality.

## Principles

- Preserve historical slugs, variants, timestamps, approval events, invoices, payments, portal codes, and tokens.
- New projections may map old slugs. Old event payloads keep original `from_status` / `to_status`.
- Do not assume Approved means production started.
- Do not assume Waiting Parts means every authorized concern is blocked.
- Do not assume Closed means verified financial closeout.
- Do not assume Draft means the vehicle is not physically present.
- Do not assume estimate presentation means all current recommendations were presented.
- Token, hub, send, or view existence is not presentation of all Recommended work and is not contractual estimate freezing.
- Newly added work is never classified as previously presented.
- Previously valid approvals and contractual documents stay intact.
- Simultaneous Estimates and Shop Board appearance must not rewrite financial or production history.
- Do not reuse `BackfillRepairOrderStatusCatalogCommand` or legacy import Closed mapping as the new migration authority.
- Do not mass-revoke customer links.
- Do not fabricate presentation history.
- Do not automatically re-present or send during migration.

## Inventory of persisted RO statuses

System slugs listed in the inventory. Custom shop statuses live in `ro_statuses`. Unknown slug currently falls back to Draft via `fromSlug`. Migration must not rely on that fallback.

## Mapping

| Legacy | Primary | Estimates workspace | Production board | Ambiguity |
| --- | --- | --- | --- | --- |
| `draft` | Estimates | unfinished | — unless check-in visibility | Empty vs started internal draft. Vehicle may already be present. |
| `estimate` | Estimates | preparing | — | Presentation did not exist as a first-class record. |
| `waiting_approval` | Estimates unless production already started | awaiting approval if classified presented | diagnosis production if already started | Not presentation proof. |
| `approved` | WIP if authorized work is being managed | remaining unapproved recs | Ready for Work only if available and work can start; otherwise scheduled / Awaiting Vehicle visibility. Waiting Parts only if available and remaining work cannot proceed. Do not invent In Progress. | Current authorization advance writes Approved. |
| `waiting_parts` | WIP if authorized work is being managed | remaining recs | Waiting Parts only if available and remaining authorized work cannot proceed | Do not invent In Progress from a parts slug. |
| `ready_for_work` | WIP | remaining recs | Ready for Work only if available and work can start | Hidden today. Not commencement. |
| `in_progress` | WIP | additional recs | In Progress only with commencement evidence | Prefer production evidence. |
| `quality_check` | WIP | additional recs | In Progress with QC label if enabled | |
| `completed` | Completed | follow-up recs | Completed | Unanswered recommendations stay follow-up. |
| `invoiced` | Completed | follow-up recs | Completed | Document state. |
| `ready_pickup` | Completed | follow-up recs | Completed | `closed_at` on Ready Pickup is not Closed. |
| `closed` | Closed | follow-up opportunities only | — | Imported Closed is not verified closeout (DEF-68). Current Lost `diagnostic_only` is not automatically Completed No Charge. |
| custom non-terminal | map by shop/owner | if sales work remains | mapped column or derived placement | Do not guess. |
| custom terminal | **do not auto-map to Closed** | | | Ambiguous financial close. |

## Presentation classification

Classify each concern on an open RO. An existing customer URL is not proof of presentation. Existing send, view, token, and hub records generally cannot prove the exact commercial revision previously presented.

| Class | Evidence | Customer visibility after I-A | Recovery |
| --- | --- | --- | --- |
| Verified previously presented | A durable presentation record that names this concern **and** the complete presented commercial revision | Remains visible and authorizable only at that presented revision | Keep links. Do not re-hide verified scope. Current send/view rows do not meet this test. |
| Previously authorized | `ApprovalEvent` / `ApprovedWorkScope` / concern Approved, including later declined or deferred after a recorded decision | Remains visible as authorized or decided history at the authorized amounts | Preserve amounts and events. Later edits are a new revision. |
| Incidental link | Token, hub, short link, login Review estimate, print QR, vehicle PDF, email, or customer display without a presentation record | Unpresented Recommended stays hidden | Existing URL may still open, filtered. Staff must present before uncertain Recommended scope is exposed or authorized. |
| Ambiguous historical presentation | Recommended work currently visible, with send/view/token/hub evidence that does **not** identify concern scope or commercial revision | Uncertain Recommended scope is **hidden** | Staff review and intentional re-presentation are required before exposure or authorization. |
| Newly added recommendations | Concern created or moved to Recommended after the last verified presentation, with no presentation row | Hidden until presented | Same living token remains valid for already classified work. |
| Existing concern modified after presentation | Presented concern later changed in customer-visible representation or commercial amounts | Customer sees the last presented revision. New revision hidden and not authorizable | Staff re-present the new revision. |
| Changed authorization revision | Customer opens an older revision after staff edited presented work | Authorize rejects the stale revision | Reload the newly presented revision. |

Draft stays hidden. Previously authorized work stays visible. Staff-recorded Declined/Deferred that was never presented stays hidden. Closed-RO stored estimate PDFs follow the same presentation serve rule. Issued invoices keep existing contractual rules.

## I-A schema versus later migrations

I-A adds only presentation, snapshot, fingerprint, classification, recovery-needed, and revocation fields. Dual-read those fields.

Later slices add primary-state, label, and commencement columns. Do not mix those later migrations into the I-A migration.

## Staged release migration

1. I-A: I0 on every doorway; complete presentation rows; stop incidental minting; add revoke; classify; hide uncertain, new, and modified unpresented scope; add RO recovery.
2. Write presentation rows only for previously authorized work and any later verified presentation. Do not present-all. Do not treat send/view as verified revision evidence.
3. Turn on the unpresented filter immediately.
4. Slice R adds Estimates-workspace presentation UX and reporting. It does not first establish the hide rule.
5. Slice L mapping is independent of presentation classification.
6. Estimates workspace and four-column board read the new projections. They do not rewrite invoices or approvals.

## Legacy cutover and advisor recovery

Before hosted rollout, produce a read-only impact inventory of affected open repair orders. This architecture assignment does not query live shops.

I-A recovery lives on the existing RO:

1. Identify affected estimates requiring presentation review.
2. Explain why customer visibility requires review.
3. Open the existing RO directly.
4. Review current eligible scope and commercial totals.
5. Intentionally re-present the selected scope.
6. Preserve previous approvals.
7. Allow the existing valid customer link to work with the newly presented revision.
8. Distinguish re-presentation from sending another SMS or email.

Do not require advisors to rebuild estimates. Do not automatically re-present every affected estimate. Do not automatically send communications during migration or recovery.

Edward and Molly accept the operational cutover before hosted release.

## In-flight customer recovery

1. Keep the current token/hub URL valid unless staff revoke a leaked URL.
2. Show verified presented and previously authorized work only.
3. Hide ambiguous historical Recommended scope until staff re-present. Show the RO recovery action. Do not leave uncertain scope customer-visible for convenience.
4. Hide newly added and modified unpresented revisions.
5. If I0 fails, hide prices and authorize. Do not 422 the whole portal page.
6. Replacement mint after revoke happens only through presentation.

Do not mass-revoke open customer links.

## Open vs closed ROs

Open: classify presentation; keep `status` slug during compatibility.
Closed: do not rewrite status. Unanswered recommendations remain follow-up. Stored estimate PDFs still require a presented revision or previously authorized contractual history.
Invoices/payments: untouched.
Imported Closed: historical, not verified closeout.
Historical Lost `diagnostic_only`: leave stored. Do not rewrite those rows into Completed No Charge during I-A or I-B. I-B historical recovery requires separate owner authorization after the read-only inventory. I-B migration may add `invoice_issue_mode` with default `ready_pickup`. It must not backdate `posted_at` or bulk-post historical on-account repair orders.

## Compatibility window

I-A:

1. Add nullable presentation, snapshot, fingerprint, classification, and revocation fields.
2. Dual-read. Missing presentation rows hide uncertain Recommended scope.

Later slices:

3. Add primary/label/commencement columns when those slices ship.
4. Dual-write until reports migrate.
5. Reports switch after Slice I date fixes.
6. Stop writing obsolete slugs for new moves.

Tenant migration is local and retryable. Presentation tables stay in the shop database. Old Core must keep serving unmigrated rows. New Core must tolerate missing presentation rows by treating uncertain Recommended scope as hidden, not as presented.

## Rolling SaaS upgrade

Stancl pin moves only after Core merge and a pin PR. Hosted customer-surface work requires I0 on the pin (D-21). That is a hosted release prerequisite, not a blocker to isolated Core development.

## Application rollback

A rollback must not silently restore a known confidentiality vulnerability.

- Previous Core that ignores presentation columns would again serve living Recommended work. That rollback is unsafe unless an emergency customer-surface restriction is enabled first.
- Emergency restriction: hide uncertain and unpresented Recommended scope; keep previously authorized history and issued contractual documents; hide prices for uncertain scope.
- Preserve revocation records and presentation rows.
- Nullable schema may remain.
- Presentation dual-read on the new revision must not 404 a still-valid token solely because presentation is missing. Missing presentation hides uncertain Recommended scope.

## What not to do

- Delete Draft rows.
- Rewrite ApprovalEvent history.
- Treat Ready Pickup as Closed in stored history.
- Classify token, hub, send, or view existence as presentation of every Recommended concern.
- Treat historical send or view activity as contractual estimate freezing.
- Keep ambiguous in-flight Recommended work visible.
- Auto-present or auto-send during cutover.
- Fabricate Declined/Deferred or presentation history.
- Treat imported Closed rows as verified closeout.
- Rewrite historical Lost `diagnostic_only` into Completed No Charge during confidentiality work.
- Reuse backfill or import writers.
- Double-count a dual-listed RO.
- Execute migrate on production from this packet.
- Mix later lifecycle migrations into I-A.
