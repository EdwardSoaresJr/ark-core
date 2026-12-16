# Acceptance criteria

For later implementation after owner approval. This packet itself is accepted when an independent reviewer can trace claims to source, the superseded five-column board is gone from the recommendation, and the owner register remains unsigned except for decisions the owner already established.

## Packet acceptance

- Provenance distinguishes Core main, Stancl pin, documented production, unreleased I0/Phase 1a, and this proposal.
- Inventory and defect list DEF-01 through DEF-71 remain source-backed.
- Four primary states are distinct from production columns.
- Estimates workspace is a full-width operational view, not a modal or board lane.
- Default production columns are Waiting Parts, Ready for Work, In Progress, Completed.
- Dual workspace membership cannot duplicate records or double-count metrics.
- Issue #388 is acknowledged and not implemented.
- First integrity PR is bounded and independent of four-state UI.
- No production workflow code changed.
- Canned Jobs Phase 1b and PRs #385 / #387 untouched.
- PR is documentation-only.

## Later product acceptance

### Lifecycle

- Staff see only Estimates, WIP, Completed, Closed as primary states.
- Draft is not selectable.
- Additional presented recommendations do not rewind WIP.
- Authorization does not start In Progress.
- Payment and clock-in do not start production.
- Completed and Closed are allowed with unanswered recommendations.
- Unauthorized performed or invoiced work still blocks finish and close.

### Estimates workspace and board

- Dedicated Estimates workspace is full width, with search, sort, filter, and RO Builder access.
- Shop Board shows a prominent Estimates count and a return path.
- Default production columns are the four approved columns.
- Desktop Kanban is one horizontal row with independent overflow and no wrap or page-wide horizontal scroll.
- Board, List, and Cards remain available.
- Ready for Work excludes vehicles that are not present, unless the owner accepts another availability rule.
- In Progress requires commencement evidence.
- Waiting Parts requires remaining authorized work to be blocked.
- Checked-in vehicles without authorized billable work remain visible without a fifth mandatory column.
- Dual-listed ROs count once in production and once in the Estimates unique-RO badge.

### Release and portal

- Unpresented Recommended work is absent from every customer doorway.
- Request Approval presents eligible work after I0. Copy never bypasses presentation. Staff previews mint no customer-usable token.
- Existing links do not expose later unpresented recommendations.
- Home/vehicle do not 422 on unresolved I0 pricing.

### Integrity

- Slice I defects can be accepted on the current lifecycle without four-state UI.
- First integrity PR covers doorway confidentiality, I0, and revoke.
- Custom terminals cannot skip closeout.
- Ready Pickup invoice failure is visible.
- Oversized refunds are rejected. Lost unpaid invoices are explicit and audited.

### Permissions

- Technicians cannot close, post, or present through lifecycle permission.
- Staff HTTP cannot invoke null-actor transitions.

### Reports and migration

- Unique-RO and opportunity counts are documented and used consistently.
- Historical slugs and timestamps preserved.
- Imported Closed and backfill writers are not migration authority.
- Rollback still serves legacy slugs.

### Accessibility

- New controls meet the project WCAG 2.2 AA engineering standard on the changed surfaces, with evidence, without claiming certification.
