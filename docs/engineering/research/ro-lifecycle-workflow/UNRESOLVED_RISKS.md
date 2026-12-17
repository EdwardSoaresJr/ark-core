# Unresolved risks and remaining blockers

## Investigation limits

- Production host was not accessed.
- Tenant databases were not queried. Custom status inventories and open-RO distributions are unknown.
- Full Pest suite was not run for this documentation packet.
- Molly has not reviewed the Estimates workspace or four-column board wireframes. Issue #388 still requires her header and advisor-workflow acceptance later.

## Product risks if implementation starts too early

- Shipping four-state UI or the new workspaces without presentation/release leaves the confidentiality defect in a prettier page.
- Shipping I-A without durable presentation persistence cannot stop living links from leaking newly added or modified unpresented work. Do not describe that as resolved.
- Filtering only the estimate token page leaves login, hub, vehicle PDFs, short links, customer display, email PDFs, mobile send, preview-minted tokens, and closed-RO stored PDFs as bypasses.
- Keeping ambiguous in-flight Recommended work visible for convenience discloses uncertain scope.
- Authorizing against live totals or `estimate_version` alone can record a tax, discount, fee, or allocation the customer never saw.
- Mobile send-estimate without a capability check can present work if later send is treated as presentation.
- Manufacturing a presented commercial revision from send, view, token, or hub history would invent evidence the current records cannot prove.
- Application rollback onto a previous Core that ignores presentation rows silently restores the living-snapshot leak unless an emergency customer-surface restriction is enabled first.
- Shipping hosted customer-surface integrity before an I0 pin leaves unresolved prices visible. Isolated Core development may proceed.
- Combining Slice I with four-state migration delays security and financial fixes.
- Treating authorization as Ready for Work without availability will dispatch tomorrow’s appointments tonight, including mobile and fleet units that are not yet serviceable.
- Depicting Awaiting Vehicle cars as Ready for Work contradicts the availability rule.
- Implementing Slice B on temporary slug placement before Slice W will later contradict derived production columns.
- Treating Ready for Work as In Progress recreates today’s “approved means started” mistake.
- Automatically classifying complimentary assessments as Lost will distort conversion, production, and financial reports.
- Parking every parts-blocked concern into Waiting Parts hides cars that still have proceedable authorized work.
- A fifth on-site Kanban column without owner approval recreates board sprawl.
- Dual workspace appearance without unique-RO count rules will double-count cars and sales.
- Building Needs Attention during lifecycle remediation duplicates Issue #388.
- Reusing import Closed mapping or catalog backfill as migration authority will manufacture false closeout or false Approved rows.

## Architectural risks

- Derived Waiting Parts that is too aggressive parks active multi-RA jobs.
- Optional labels treated as required recreate status sprawl.
- QC default-on punishes solo shops.
- Reopen without invoice rules can mutate closed financials.
- Board drag before authority checks recreates convert-on-drop risk.
- Current desktop Kanban CSS wraps columns; shipping four columns without replacing that grid would still fail E-15.

## Remaining blockers

1. Owner approval of this packet and remaining recommended defaults in [OWNER_DECISIONS.md](OWNER_DECISIONS.md).
2. Independent audit of `92b123cb` returned CONDITIONAL PASS. This revision addresses those I-A contract findings. PR #386 stays open until remaining owner acceptance.
3. Hosted I0 pin before hosted customer-surface integrity (D-21). Not a blocker to isolated Core I-A development.
4. Read-only custom-status inventory before mapping workshops. Not performed here.
5. Read-only hosted impact inventory of open repair orders whose unapproved Recommended scope cannot prove a presented commercial revision. Not performed here.
6. Edward and Molly accept operational cutover before hosted I-A release.
7. Canned Jobs Phase 1b remains under independent review on PRs #385 and #387. Later lifecycle PRs must not share that branch.
8. Issue #388 remains sequenced after lifecycle remediation.
9. Slice I-A implementation is a later bounded PR. This session does not begin it.

## What this packet cannot decide

The owner accepted D-10, D-11, D-19, and the Slice I-B product decisions on 17 December 2026. Remaining questions are D-14 reopen, D-15/D-17 QC and completion, D-16 mobile/fleet availability wording, D-18 drag, D-20 declined/deferred wording, D-21 hosted pin timing, and automation mode defaults. I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main. An open PR, staging branch, or local test result is insufficient. I-B is not implemented. Historical I-B recovery requires a later owner authorization after the read-only inventory. Whether Edward and Molly accept the I-A operational cutover remains a hosted-release decision. Whether production currently matches Stancl PR #558 requires an authorized host check.
