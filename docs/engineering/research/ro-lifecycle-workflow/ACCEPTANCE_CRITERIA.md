# Acceptance criteria

For later implementation after owner approval. This packet itself is accepted when an independent reviewer can trace claims to source, the superseded five-column board is gone from the recommendation, confidentiality and placement contradictions are closed, and the owner register remains unsigned except for decisions the owner already established.

## Packet acceptance

- Provenance distinguishes Core main, Stancl pin, documented production, unreleased I0/Phase 1a, and this proposal.
- Inventory and defect list DEF-01 through DEF-71 remain source-backed.
- Four primary states are distinct from production columns.
- Estimates workspace is a full-width operational view, not a modal or board lane.
- Default production columns are Waiting Parts, Ready for Work, In Progress, Completed.
- Dual workspace membership cannot duplicate records or double-count metrics.
- Ready for Work wireframes do not depict Awaiting Vehicle cars as dispatchable Ready for Work cards.
- Ambiguous historical Recommended scope is hidden until staff re-present.
- Slice I-A includes minimum durable presentation persistence.
- Slice B depends on Slice W availability, remaining-work, and commencement authorities.
- Recommended owner defaults are recorded as pending acceptance, not as a signed register.
- Issue #388 is acknowledged and not implemented.
- First integrity PR is bounded and independent of four-state UI, closeout redesign, and Kanban.
- Complete commercial snapshot, authorization fingerprint, doorway inventory, mobile permission, and legacy cutover contracts are specified.
- `presentedConcerns()` is not treated as intentional presentation authority.
- Estimate freeze claims distinguish living refresh, invoice `markPresentedToCustomer`, and terminal close. Send/view is not contractual freezing.
- No production workflow code changed.
- Canned Jobs Phase 1b and PRs #385 / #387 untouched.
- PR is documentation-only and remains open.

## Later product acceptance

### Lifecycle

- Staff see only Estimates, WIP, Completed, Closed as primary states.
- Draft is not selectable.
- Additional presented recommendations do not rewind WIP.
- Authorization does not start In Progress.
- Payment and clock-in do not start production.
- Completed and Closed are allowed with unanswered recommendations.
- Unauthorized performed or invoiced work still blocks finish and close.
- Complimentary assessment is not automatically Lost. Owner-accepted D-10 classifications do not add primary states or Kanban columns.
- Slice I-B implementation acceptance is the matrix in [docs/operations/slice-i-b-test-and-dependency-matrix.md](../../../operations/slice-i-b-test-and-dependency-matrix.md).

### Estimates workspace and board

- Dedicated Estimates workspace is full width, with search, sort, filter, and RO Builder access.
- Shop Board shows a prominent Estimates count and a return path.
- Default production columns are the four approved columns.
- Desktop Kanban is one horizontal row with independent overflow and no wrap or page-wide horizontal scroll.
- Board, List, and Cards remain available.
- Ready for Work excludes approved future appointments, Awaiting Vehicle cars, unreleased fleet units, and mobile visits outside the service-availability condition, unless the owner accepts another availability rule.
- Ready for Work does not require a separate Start Work click once availability and proceedable authorized work exist.
- In Progress requires commencement evidence.
- Waiting Parts requires availability and remaining authorized work to be blocked.
- Non-parts pause stays In Progress.
- Checked-in vehicles without authorized billable work remain visible without a fifth mandatory column.
- Dual-listed ROs count once in production and once in the Estimates unique-RO badge.
- Production counts and technician dispatch lists distinguish scheduled work from immediately available work.

### Release and portal

- Unpresented Recommended work is absent from every customer doorway, including customer display, email PDF, mobile send, and closed-RO stored estimate PDFs.
- Request Approval presents eligible work after I0. Copy never bypasses presentation. Send presents before delivery. Staff previews mint no customer-usable token.
- Existing links do not expose later unpresented recommendations or later revisions of presented work.
- Existing URL is not treated as presentation.
- Ambiguous historical Recommended scope stays hidden until staff re-present.
- Previously authorized work and verified presented contractual history remain available.
- Authorize rejects a stale, missing, or superseded presented revision and records presented amounts.
- Tax-profile, discount, shop-fee, sublet, package, narrative, and document-total changes cannot silently change the amount being authorized.
- Partial authorization uses existing allocation and rounding and preserves previously authorized amounts.
- Email attachments and delayed delivery use the presented revision.
- Customer display does not publish unfinished work.
- Unpresented Declined/Deferred staff dispositions stay hidden.
- Home/vehicle do not 422 on unresolved I0 pricing.
- Login Draft titles stay hidden.
- I-A advisor recovery identifies affected estimates and re-presents selected scope without auto-send.

### Integrity

- Slice I defects can be accepted on the current lifecycle without four-state UI.
- First integrity PR covers doorway confidentiality, I0, presentation persistence, revision integrity, and revoke.
- I-A confidentiality guarantees are not deferred to Slice R.
- Custom terminals cannot skip closeout.
- Ready Pickup invoice failure is visible.
- Oversized refunds are rejected. Lost unpaid invoices are explicit and audited.
- Rollback cannot silently restore the living-snapshot confidentiality leak.

### Permissions

- Technicians cannot close, post, present, send, copy, re-present, or revoke through lifecycle permission or mobile authentication alone.
- Desktop and mobile present/send/copy/re-present/revoke/preview enforce equivalent capabilities.
- Staff HTTP cannot invoke null-actor transitions.
- Customer authorization remains a distinct token-authorized customer action.

### Reports and migration

- Unique-RO, opportunity, scheduled, and immediately available counts are documented and used consistently.
- Historical slugs and timestamps preserved.
- Presentation rows written only from verified presented or previously authorized evidence.
- Imported Closed and backfill writers are not migration authority.
- Rollback preserves revocation records and presentation rows.
- Tenant migration treats missing presentation rows as hidden uncertain Recommended scope, not as presented.
- Hosted customer-surface release waits for I0 on the pin.
- Hosted rollout is preceded by a read-only impact inventory of affected open repair orders.
- Edward and Molly accept operational cutover before hosted release.
- I-A migration adds presentation and revocation fields only. Later lifecycle and commencement migrations stay later.

### Accessibility

- New controls meet the project WCAG 2.2 AA engineering standard on the changed surfaces, with evidence, without claiming certification.
