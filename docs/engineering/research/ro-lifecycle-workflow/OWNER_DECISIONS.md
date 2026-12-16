# Owner decisions

Recommendations below are **not** approved owner decisions. Established assignment constraints are listed first. Independent review accepted Alternative C as the architectural foundation, subject to the corrections in this packet. That review acceptance is not owner approval of D-01 through D-22.

## Established by the assignment

| ID | Decision |
| --- | --- |
| E-01 | User-facing primary states are Estimates, Work in Progress, Completed, Closed. |
| E-02 | Draft is not a user-facing primary or secondary status. Draft may remain an internal persistence concept. |
| E-03 | Unfinished estimates stay hidden until ready for authorization. |
| E-04 | Additional recommendations during authorized work must not force the RO back to Estimates. |
| E-05 | Shop owners configure operations; ARK supplies defaults. |
| E-06 | Financial integrity, authorization, tenant isolation, and audit stay system-controlled. |
| E-07 | Board movement must not silently authorize, post, pay, or skip integrity checks. |
| E-08 | No Publish button merely because another system has one. |
| E-09 | Implementation waits for independent review and owner approval. |

## Review corrections that constrain later owner choices

These are architectural constraints from the independent review. They are not signed owner decisions.

| ID | Constraint |
| --- | --- |
| R-01 | Alternative C remains the recommended foundation. |
| R-02 | Customer authorization, payment, technician clocking, and production start are distinct events. Authorization alone must not imply technicians have begun work or that the vehicle is in production. |
| R-03 | Close must not require fabricating Declined or Deferred for unanswered recommendations. Unanswered recommendations remain follow-up opportunities independent of the closed RO. |
| R-04 | Deliberate presentation of eligible concern scope is the customer-release boundary. Token or hub existence is not proof that all Recommended work was presented. |
| R-05 | Integrity, customer-visibility, and financial defects can be remediated on the current lifecycle without the four-state migration. |
| R-06 | Technicians must not gain implicit closeout, invoice posting, or customer presentation through broad lifecycle permissions. Null-actor transitions must not be exposed on staff HTTP. |

## Open decisions

### D-01 Architecture alternative

- **Question:** Adopt A, B, or C?
- **Recommended:** C.
- **Review:** Independent review accepts C as the foundation, subject to this packet’s corrections. Owner has not signed D-01.
- **Alternatives:** A persisted secondary slug; B derived-only.
- **Example:** Brake job waiting on pads while a later recommendation awaits approval. A can only show one secondary slug. C shows WIP + parts blocker + approval chip.
- **Technical:** C needs derivation tests and optional label catalog.
- **If A:** mixed blockers stay wrong. **If B:** custom shop language has no home unless labels are added later.

### D-02 Internal Draft representation

- **Question:** Keep slug `draft` internally, or Estimates + `estimate_started` flag?
- **Recommended:** Keep internal Draft slug through migration; hide it. Projection maps Draft → Estimates.
- **Alternatives:** new boolean; auto-create in Estimate.
- **Example:** Check-in creates a row before lines exist.
- **Technical:** create paths and first-line move already use Draft.
- **If auto Estimate on create:** empty ROs look like started estimates.

### D-03 Waiting Approval column vs chip

- **Question:** Keep Waiting Approval as a default board column?
- **Recommended:** Yes, for Estimates-stage presented work. WIP additional approval stays in WIP with a chip; optional overlay.
- **Alternatives:** column includes WIP cars; drop the column and use a chip only.
- **Example:** Three cars awaiting first approval vs one WIP car with a new axle-seal recommendation.
- **If WIP cars move to Waiting Approval column:** technicians lose the car from WIP view.

### D-04 Diagnostic authorization and WIP

- **Question:** Does authorized diagnostic work move the RO to WIP?
- **Recommended:** No automatic primary-state move on diagnostic authorization alone. Authorized diagnosis is Work approved. Start Work or actual production start is Work actively underway. Small shops may use one Start Work action after authorization when the vehicle is present.
- **Alternatives:** stay in Estimates until repair authorization; auto WIP on any diagnostic approval.
- **Example:** Customer approves diagnosis only, then leaves. Vehicle is not in a bay.
- **If auto WIP on diagnosis approval:** board claims production that has not started.
- **If stay in Estimates until repair authorization and hide diagnosis:** use a Diagnosing label only after Start Work, not after approval alone.

### D-05 Waiting Approval as release

- **Question:** Is Request approval / Waiting Approval the release action?
- **Recommended:** Presentation is the release. Initial Request Approval may place an Estimates-stage RO in Waiting Approval as a consequence of presentation. WIP additional recommendations require their own presentation and do not rewind the RO. Waiting Approval is not the portal gate.
- **Alternatives:** separate Publish; release only on successful SMS.
- **Example:** Advisor copies a link at the counter. Copy may mint a customer URL only after the same presentation as Request Approval.
- **If status-only release:** WIP additional work cannot release without rewind, and a Waiting Approval slug would leak unpresented work.

### D-06 Publish button

- **Question:** Add a Publish control?
- **Recommended:** No. Use Request approval / Present recommendation.
- **Alternatives:** Publish plus send.
- **Example:** Tekmetric share/unshare is the analogue, named as share not Publish.
- **If Publish added:** two verbs for one act.

### D-07 Copy link releases

- **Question:** Does copying the portal link present the estimate?
- **Recommended:** A copied customer link must never bypass presentation. Copy that returns a customer-usable URL must first present the same eligible scope as Request Approval, after I0 readiness. Staff-only preview must not mint a customer-usable token.
- **Alternatives:** copy remains a staff preview only and never mints a customer URL.
- **Example:** Customer at the counter scans a QR/link.
- **If copy mints without presentation:** staff can leak unpresented work. That is today’s defect.
- **If copy presents:** copy and Request Approval are the same release act with two delivery shapes.

### D-08 Open recommendations at Completed

- **Question:** May an RO enter Completed with unanswered Recommended concerns?
- **Recommended:** Yes. Authorized work that was performed can be complete while additional recommendations remain unanswered. Show a follow-up chip. Do not require Declined or Deferred.
- **Alternatives:** require decline/defer first.
- **Example:** Brakes done; alignment recommendation unanswered.
- **If required:** Completed is blocked by sales follow-up and advisors will fabricate dispositions.

### D-09 Open recommendations at Closed

- **Question:** Must open recommendations be resolved before Closed?
- **Recommended:** No. A completed and paid RO may close with unanswered recommendations. Persist those recommendations as durable follow-up opportunities independent of the closed RO. Explicit Declined and Deferred remain customer decisions when the customer actually made them. Unauthorized work actually performed or invoiced remains a hard integrity block.
- **Alternatives:** require decline/defer or a documented exception before paid/on-account close.
- **Example:** Customer pays and leaves without answering a cabin-filter recommendation.
- **If required:** close is blocked by unanswered sales follow-up, not by financial integrity.
- **If allowed without follow-up records:** declined/deferred/unanswered metrics and later visits lose the opportunity.

### D-10 Zero-dollar and no-work close

- **Question:** How do no-work visits close?
- **Recommended:** Lost (or a no-sale close variant) with reason. Do not post as sales. A $0 authorized inspection that was performed may close Paid after a $0 invoice if shop policy bills $0.
- **Alternatives:** new primary Cancelled.
- **Example:** Customer cancels before arrival; RO created from appointment.
- **If Cancelled primary:** extra terminal state without financial meaning.

### D-11 Invoice issue timing

- **Question:** When is the invoice issued?
- **Recommended:** Explicit issue, defaulting to Completed or Ready for Pickup action. Do not hide issue failure.
- **Alternatives:** keep silent auto-issue on Ready Pickup.
- **Example:** Ready Pickup today can succeed even if invoice generation throws a `RuntimeException`. An I0 `ValidationException` is not caught and can fail the request after status and `closed_at` are already written.
- **If silent auto-issue remains:** close later fails confusingly. Queue chips can trigger the same side effect.

### D-12 Waiting Approval vs delivery success

- **Question:** Set Waiting Approval when presented, or only after successful send?
- **Recommended:** When presented. Delivery failure is a separate communication fact. Presentation, not carrier success, is customer availability for in-person approval.
- **Alternatives:** only after send success.
- **Example:** SMS fails; customer is standing at the counter with a printed copy or presented link.
- **If send-gated:** in-person approval has no Waiting Approval state.

### D-13 Additional approval board placement

- **Question:** Where does a WIP RO with a presented additional recommendation sit?
- **Recommended:** Work in Progress column + approval chip. Waiting Approval column remains the first-estimate queue.
- **Alternatives:** move card to Waiting Approval; duplicate card.
- **Example:** Brakes in progress; axle seal presented.
- **If moved to Waiting Approval:** shop thinks authorized work stopped.

### D-14 Reopen closed ROs

- **Question:** Add reopen?
- **Recommended:** Yes, later slice, with closeout permission, audit, and invoice correction rules. Comebacks default to a new RO. Do not combine reopen with the first integrity or four-state slices.
- **Alternatives:** never reopen; always new RO even for invoice correction.
- **Example:** Closed invoice has a wrong labor hour.
- **If no reopen:** corrections need credit documents.

### D-15 QC required

- **Question:** Is QC a default completion requirement?
- **Recommended:** Off for solo/default; shop setting for multi-tech shops.
- **Alternatives:** always require Quality Check status.
- **Example:** Mobile mechanic completes the only authorized job.
- **If always on:** extra click with no second person.

### D-16 Auto-advance Estimates → WIP on authorization

- **Question:** Automatic WIP on authorization?
- **Recommended:** Default **off**. Authorization records Work approved. Primary stays Estimates until Start Work, technician production start on authorized work, or a shop-configured auto-advance. Practical small-shop default: after authorization, offer Start Work immediately; do not treat portal approval, payment, or clock-in as Start Work. Shops that want Tekmetric-style “approval moves the car into production management” may enable auto-advance for same-day authorized work when the vehicle is present. Approved future appointments and authorized work awaiting vehicle arrival stay Estimates until the vehicle is present and Start Work or the shop’s arrival rule runs.
- **Alternatives:** auto WIP on any authorization, matching current `AdvanceRepairOrderAfterCustomerAuthorizationAction` and Tekmetric; manual Start Work only with no shop setting.
- **Example:** Customer approves from the portal after hours for a next-day appointment.
- **If default auto WIP:** approved cars look like they are in production overnight.
- **If no setting and Start Work only:** larger shops that currently rely on authorization advance must change habit.

### D-17 Auto-complete when authorized work is done

- **Question:** Automatic Completed?
- **Recommended:** No by default. Suggest Complete Work.
- **Alternatives:** auto Completed.
- **Example:** Last concern marked complete by a technician.
- **If auto:** advisor may not have reviewed pickup/payment.

### D-18 Drag-and-drop

- **Question:** Add board drag?
- **Recommended:** Not in the first implementation slices. Current board is click-through.
- **Alternatives:** drag as lifecycle request.
- **Example:** Advisor drags to Completed.
- **If drag ships early:** financial bypass risk.

### D-19 Custom terminal statuses

- **Question:** Allow shops to create terminal statuses?
- **Recommended:** No. Closed is the only terminal primary state. Custom labels cannot be terminal.
- **Alternatives:** custom terminals that still run closeout.
- **Example:** Shop creates “Archived” as terminal and skips invoice.
- **If allowed without closeout:** integrity hole (current defect). Integrity remediation can forbid or closeout-gate custom terminals on the current lifecycle.

### D-20 Customer visibility of declined/deferred

- **Question:** Keep declined/deferred visible on the portal?
- **Recommended:** Yes, after they were presented or authorized. Unpresented decline is staff-only. Unanswered recommendations stay hidden until presented. After close, presented declined/deferred history remains on the contractual record; unanswered follow-up is a shop opportunity, not a forced customer decision.
- **Alternatives:** hide declined; show unanswered recommendations to the customer without presentation.
- **Example:** Customer declined alignment; later visit follow-up.
- **If hidden:** customer cannot see what they declined.
- **If unanswered work is shown without presentation:** unfinished recommendations leak.

### D-21 Hosted I0 prerequisite

- **Question:** Must hosted shops receive I0 before lifecycle/release work?
- **Recommended:** Yes. Integrity and presentation slices that touch customer surfaces also require I0 on the hosted pin before those slices ship hosted.
- **Alternatives:** ship release rules on pin without I0.
- **Example:** Production pin lacks `BillableWorkReadiness`.
- **If skipped:** portal can present unresolved prices.

### D-22 Repair hub vs estimate token

- **Question:** Should `/r/{code}` show estimate pricing before release?
- **Recommended:** No. Hub may show visit status. Estimate totals/concerns follow the same presentation rule as the estimate token. Inspection customer URLs should use the existing share publication gate. Incidental hub codes minted by print, advertisement, or snapshot preparation are not presentation.
- **Alternatives:** hub is always a full living estimate; inspection hub/login/print remain findings-only.
- **Example:** Printing an inspection currently can mint hub access. Login can mint Review estimate. Vehicle records can list a generated estimate PDF.
- **If hub or login remains open:** estimate release is bypassed.

## Remaining owner choices, concise

Unsigned. Review constraints R-01–R-06 do not sign these.

1. D-01 confirm Alternative C.
2. D-04 / D-16 WIP timing: default Start Work vs shop auto-advance; diagnostic and future-appointment rules.
3. D-05 / D-07 / D-12 / D-22 release: Request Approval, copy-link, send failure, hub/login/vehicle PDFs.
4. D-08 / D-09 unanswered recommendations at Completed and Closed; follow-up records.
5. D-10 / D-11 / D-14 no-work close, invoice issue timing, later reopen.
6. D-15 / D-17 / D-18 QC, auto-complete, drag.
7. D-19 custom terminals.
8. D-20 declined/deferred visibility after presentation.
9. D-21 hosted I0 before customer-surface integrity or release work.
10. D-02 / D-03 / D-06 / D-13 Draft representation, Waiting Approval column, no Publish, WIP additional-approval placement.
