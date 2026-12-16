# Owner decisions

This register is the final architecture register for PR #386. It is not a signature sheet. Do not mark every decision approved.

Classifications:

- **Established by the owner** — this assignment or an earlier owner instruction already decided the product rule.
- **Previously accepted in discussion** — independent review or an earlier packet recommendation was accepted as the working constraint, still not an owner signature unless also established.
- **Still unresolved** — a remaining material choice. Recommended answers are below.

## Established by the owner

| ID | Decision |
| --- | --- |
| E-01 | User-facing primary states are Estimates, Work in Progress, Completed, Closed. |
| E-02 | Draft is not a user-facing primary or secondary status. Draft may remain internal persistence. |
| E-03 | Unfinished estimates and unpresented recommendations stay private until intentional presentation. |
| E-04 | Additional recommendations during authorized work must not rewind the RO to Estimates. |
| E-05 | Shop owners configure operations; ARK supplies defaults. |
| E-06 | Financial integrity, authorization, tenant isolation, and audit stay system-controlled. |
| E-07 | Board movement must not silently authorize, post, pay, or skip integrity checks. |
| E-08 | No Publish button merely because another system has one. Initial Request Approval is intentional presentation of eligible scope. |
| E-09 | Implementation waits for independent review and owner approval. |
| E-10 | Primary lifecycle states are not Kanban columns. |
| E-11 | Estimates and Waiting Approval leave the default production Kanban. A dedicated full-width Estimates workspace is the sales surface. |
| E-12 | Factory-default production columns are Waiting Parts, Ready for Work, In Progress, Completed. Closed leaves the board. |
| E-13 | Estimates workspace and Shop Board are projections of the same RO. Simultaneous appearance is allowed. Records, revenue, balances, history, and authorization are not duplicated. |
| E-14 | Authorization alone does not mean production started. In Progress requires actual production commencement. |
| E-15 | Desktop Kanban remains one horizontal row with independent overflow. Columns must not wrap or create page-wide horizontal scroll. |
| E-16 | Issue #388 follows lifecycle remediation. This packet does not implement attention, notifications, or header redesign. |

Independent review accepted Alternative C as the architectural foundation. That review acceptance is **previously accepted in discussion**. It is consistent with E-01 through E-16. It is not a separate owner signature of every remaining D-row.

## Review constraints that still bind later choices

| ID | Constraint | Classification |
| --- | --- | --- |
| R-01 | Alternative C remains the foundation: four primary states, optional labels, derived blockers. | Previously accepted in discussion; owner product direction now matches it. |
| R-02 | Authorization, payment, clocking, and production start are distinct. | Established by E-14 and earlier review. |
| R-03 | Close must not fabricate Declined or Deferred for unanswered recommendations. | Previously accepted in discussion and restated by this assignment. |
| R-04 | Deliberate presentation is the customer-release boundary. Token or hub existence is not presentation proof. | Previously accepted in discussion and restated by this assignment. |
| R-05 | Integrity defects can be fixed on the current lifecycle without four-state migration. | Previously accepted in discussion. |
| R-06 | Technicians must not gain implicit closeout, posting, or presentation through lifecycle permission. Staff HTTP must not use a null actor. | Previously accepted in discussion. |

## Reconciled D-01 through D-22

### D-01 Architecture alternative

- **Recommended final choice:** Alternative C, with the Estimates workspace and four-column production board as the projections.
- **Classification:** Previously accepted in discussion. Owner-established lifecycle and board direction now match C. Named D-01 does not need to be reopened.
- **Consequences:** No second status engine. Board columns are projections.
- **Dependencies:** none for Slice I. Slice L/B/E implement the projections.
- **Blocks integrity remediation?** No.

### D-02 Internal Draft representation

- **Recommended final choice:** Keep internal `draft` through migration. Hide it. Projections map Draft to Estimates / unfinished estimate.
- **Classification:** Established that Draft is not user-facing (E-02). The persistence representation is still a technical recommendation.
- **Consequences:** Create paths keep working. Staff never select Draft.
- **Dependencies:** Slice L.
- **Blocks integrity remediation?** No.

### D-03 Waiting Approval column vs chip

- **Recommended final choice:** Do not keep Waiting Approval as a default production column. Awaiting-approval work lives in the Estimates workspace. Production cards may show an approval chip.
- **Classification:** Established by E-11. The previous five-column D-03 recommendation is superseded.
- **Consequences:** Production technicians keep the car. Advisors work approvals in Estimates.
- **Dependencies:** Slice E after L, or a current-lifecycle Estimates page that still reads slugs if shipped earlier.
- **Blocks integrity remediation?** No.

### D-04 Diagnostic authorization and production

- **Recommended final choice:** Diagnostic authorization is Work approved, not In Progress. Authorized diagnostic or inspection work is eligible for Ready for Work or In Progress according to vehicle availability and actual commencement. Resulting repair recommendations remain in the Estimates workspace.
- **Classification:** Established by this assignment that authorized diagnosis must remain production-visible. Exact Start Work default is the remaining D-16 detail.
- **Consequences:** A vehicle in a bay for diagnosis is not hidden because repair recommendations are unapproved.
- **Dependencies:** Slice L/C/T.
- **Blocks integrity remediation?** No.

### D-05 Waiting Approval as release

- **Recommended final choice:** Presentation is the release. Initial Request Approval may record Waiting Approval as an Estimates-workspace state. It is not the portal gate. WIP additional recommendations need their own presentation and do not rewind the RO.
- **Classification:** Previously accepted in discussion and restated by this assignment.
- **Consequences:** Waiting Approval is a sales-queue fact, not a production column.
- **Dependencies:** Slice R.
- **Blocks integrity remediation?** Partially. Slice I can close doorway/I0/revoke holes before presentation persistence.

### D-06 Publish button

- **Recommended final choice:** No Publish control.
- **Classification:** Established by E-08.
- **Consequences:** One verb: Request approval / Present recommendation.
- **Dependencies:** none.
- **Blocks integrity remediation?** No.

### D-07 Copy link releases

- **Recommended final choice:** A copied customer link never bypasses presentation. Copy that returns a customer URL presents first. Staff preview mints no customer-usable token.
- **Classification:** Previously accepted in discussion and restated by this assignment.
- **Consequences:** Counter QR/link is the same release act as Request Approval.
- **Dependencies:** First integrity PR / Slice R.
- **Blocks integrity remediation?** This is integrity work. It does not wait for four-state UI.

### D-08 Open recommendations at Completed

- **Recommended final choice:** Completed is allowed with unanswered recommendations. Show follow-up. Do not require Declined or Deferred.
- **Classification:** Previously accepted in discussion and restated by this assignment.
- **Consequences:** Production complete is not sales complete.
- **Dependencies:** Slice L.
- **Blocks integrity remediation?** No.

### D-09 Open recommendations at Closed

- **Recommended final choice:** A completed and paid RO may close with unanswered recommendations. Persist them as follow-up. Unauthorized performed or invoiced work remains a hard block.
- **Classification:** Previously accepted in discussion and restated by this assignment.
- **Consequences:** Close is financial/authorization integrity, not a fabricated customer decision.
- **Dependencies:** Slice L / follow-up records.
- **Blocks integrity remediation?** Unauthorized performed work is already an integrity concern.

### D-10 Zero-dollar and no-work close

- **Recommended final choice:** Lost or no-sale close with reason. Do not post as sales. A performed $0 authorized inspection may close Paid after a $0 invoice if shop policy bills $0. Complimentary assessment with no billable authorization does not invent Approved work.
- **Classification:** Still unresolved.
- **Consequences:** Cancel-before-arrival and complimentary check-in need a close path that does not fake production or sales.
- **Dependencies:** Slice L close variants. Not Slice I confidentiality.
- **Blocks integrity remediation?** No.

### D-11 Invoice issue timing

- **Recommended final choice:** Explicit issue, defaulting to a Completed or Ready for Pickup action. Do not hide issue failure. Keep Ready Pickup failure visible on the current lifecycle.
- **Classification:** Still unresolved as shop default. The current silent/uncaught Ready Pickup failure is an integrity defect regardless of the eventual default.
- **Consequences:** Close later does not fail mysteriously. Queue chips cannot hide invoice failure.
- **Dependencies:** Slice I for current Ready Pickup behavior. Slice L for Completed naming.
- **Blocks integrity remediation?** The defect fix does not wait for the shop default.

### D-12 Waiting Approval vs delivery success

- **Recommended final choice:** Presentation sets the awaiting-decision queue. Delivery failure is a communication fact.
- **Classification:** Previously accepted in discussion.
- **Consequences:** Counter approval works when SMS fails.
- **Dependencies:** Slice R.
- **Blocks integrity remediation?** No.

### D-13 Additional approval board placement

- **Recommended final choice:** Production card stays in its production column with an approval chip. The additional recommendation appears in the Estimates workspace.
- **Classification:** Established by E-04, E-11, and E-13. The previous “keep a Waiting Approval column” D-13 recommendation is superseded.
- **Consequences:** Brakes stay In Progress. The axle seal is an Estimates opportunity.
- **Dependencies:** Slice E and B.
- **Blocks integrity remediation?** No.

### D-14 Reopen closed ROs

- **Recommended final choice:** Later optional slice, closeout permission, audit, invoice correction rules. Comebacks default to a new RO.
- **Classification:** Still unresolved. Do not combine with Slice I or four-state start.
- **Consequences:** Closed invoice corrections need reopen or credit documents.
- **Dependencies:** Slice O after L and I.
- **Blocks integrity remediation?** No.

### D-15 QC required

- **Recommended final choice:** Off for solo/default. Shop setting for multi-tech shops. Completed requires QC only when enabled.
- **Classification:** Still unresolved.
- **Consequences:** Solo mechanics are not forced through a second-person gate.
- **Dependencies:** Slice T/L.
- **Blocks integrity remediation?** No.

### D-16 Production entry after authorization

- **Recommended final choice:** Authorization records Work approved. If the vehicle is present and at least one authorized concern can proceed, the production column is Ready for Work. If remaining authorized work is entirely parts-blocked, Waiting Parts. In Progress only after Start Work or other recorded production commencement. Future appointments and vehicles not physically available use Awaiting Vehicle and are not immediately dispatchable. Default auto-advance into In Progress stays off. Shops may configure Automatic / Ask advisor / Notify only for Start Work. Payment and clock-in never start production.
- **Classification:** Established that authorization is not In Progress (E-14) and that Ready for Work is a default production column (E-12). Remaining: whether authorization plus vehicle present is enough for Ready for Work without a separate Start Work click, and the shop automation default.
- **Consequences:** After-hours portal approval for tomorrow’s appointment does not look like a bay-ready car tonight.
- **Dependencies:** Slice L/B/T. Slice I can still reject Estimate→In Progress without authorization on current slugs.
- **Blocks integrity remediation?** No. Unauthorized In Progress is already a Slice I defect.

### D-17 Auto-complete when authorized work is done

- **Recommended final choice:** No by default. Suggest Complete Work. Optional Automatic / Ask / Notify later, never skipping QC if QC is required.
- **Classification:** Still unresolved.
- **Consequences:** Advisor can still review pickup and payment.
- **Dependencies:** Slice T/L.
- **Blocks integrity remediation?** No.

### D-18 Drag-and-drop

- **Recommended final choice:** Not in the first implementation slices. Current board is click-through.
- **Classification:** Still unresolved for a later slice. First slices should not add drag.
- **Consequences:** Avoids financial bypass from a drop.
- **Dependencies:** After authority-checked lifecycle.
- **Blocks integrity remediation?** No.

### D-19 Custom terminal statuses

- **Recommended final choice:** Closed is the only terminal primary state. Custom labels cannot be terminal. Slice I can forbid or closeout-gate today’s custom terminals on the current lifecycle.
- **Classification:** Still unresolved as catalog policy. The current custom-terminal closeout bypass is an integrity defect either way.
- **Consequences:** A shop cannot invent Archived and skip invoice rules.
- **Dependencies:** Slice I for the defect. Slice L for the catalog rule.
- **Blocks integrity remediation?** The defect fix can land on current slugs.

### D-20 Customer visibility of declined/deferred

- **Recommended final choice:** Visible after presentation or authorization. Unpresented decline stays staff-only. Unanswered recommendations stay hidden until presented. After close, presented declined/deferred history remains on the contractual record.
- **Classification:** Still unresolved.
- **Consequences:** Customers can see what they declined. Unfinished recommendations do not leak.
- **Dependencies:** Slice R.
- **Blocks integrity remediation?** Slice I can hide Draft titles and unpresented Recommended work using a conservative rule.

### D-21 Hosted I0 prerequisite

- **Recommended final choice:** Hosted shops receive I0 before customer-surface integrity or presentation work ships hosted.
- **Classification:** Still unresolved as a hosted release gate, and already a documented pin gap. Recommended: yes.
- **Consequences:** Pin `800d0e79` cannot receive portal I0 behavior until I0 is pinned.
- **Dependencies:** hosted pin PR after Core merge. Not this packet.
- **Blocks integrity remediation?** Blocks **hosted** customer-surface rollout, not local Core Slice I development.

### D-22 Repair hub vs estimate token

- **Recommended final choice:** Hub may show visit status. Estimate totals and concerns follow the same presentation rule as the estimate token. Inspection customer URLs use the share publication gate. Incidental hub codes are not presentation.
- **Classification:** Previously accepted in discussion and restated by this assignment.
- **Consequences:** Print, advertisement, and login cannot become a side-door estimate.
- **Dependencies:** First integrity PR / Slice R.
- **Blocks integrity remediation?** This is first-PR integrity work.

## Remaining material questions

Only these still need owner answers. Each has a recommended answer.

1. **D-16 production entry.** Customer approves brakes after hours for tomorrow’s 8 a.m. appointment. Recommended: Estimates workspace may show the approval; production board does not treat the car as Ready for Work until the vehicle is present. When the vehicle is here and work can start, Ready for Work is the default column without requiring In Progress. Start Work or technician production start moves In Progress.
2. **Checked-in vehicle with no authorized billable work.** Complimentary look-over, or customer waiting on a first estimate. Recommended: Estimates workspace plus an On-site / Awaiting decision visibility strip or filter on Shop Board. No fifth mandatory Kanban column. Do not fabricate authorization.
3. **D-10 complimentary or no-work close.** Customer declines everything or leaves after a free assessment. Recommended: Lost / no-sale with reason. Do not post sales. Do not invent Approved work to make the board look busy.
4. **D-11 invoice issue default.** Recommended: explicit issue at Completed / pickup, with visible failure. Ready Pickup’s current silent failure is still fixed in integrity work.
5. **D-15 / D-17 QC and auto-complete.** Last authorized concern is completed. Recommended: QC off for solo default; suggest Complete Work; do not auto-complete.
6. **D-18 drag.** Recommended: no drag in first slices.
7. **D-19 custom terminals.** Recommended: forbid custom terminals; Slice I still has to stop today’s closeout bypass.
8. **D-20 declined/deferred portal visibility.** Recommended: show after presentation or decision; hide unanswered unpresented work.
9. **D-21 hosted I0.** Recommended: I0 pin before hosted customer-surface integrity ships.
10. **Automation defaults.** Parts received, Start Work, and Complete Work. Recommended: Notify only or Ask advisor for production moves; Automatic only where the owner later enables it. Mandatory safeguards stay on.

Do not ask the owner to reconsider E-01 through E-16, D-03, D-06, or D-13 unless a newly discovered financial or security conflict appears. None was found.
