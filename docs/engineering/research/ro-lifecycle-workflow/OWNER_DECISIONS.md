# Owner decisions

Recommendations below are **not** approved decisions. Established assignment constraints are listed first.

## Established by the assignment

| ID | Decision |
| --- | --- |
| E-01 | User-facing primary states are Estimates, Work in Progress, Completed, Closed. |
| E-02 | Draft is not a user-facing primary or secondary status. |
| E-03 | Unfinished estimates stay hidden until ready for authorization. |
| E-04 | Additional recommendations during authorized work must not force the RO back to Estimates. |
| E-05 | Shop owners configure operations; ARK supplies defaults. |
| E-06 | Financial integrity, authorization, tenant isolation, and audit stay system-controlled. |
| E-07 | Board movement must not silently authorize, post, pay, or skip integrity checks. |
| E-08 | No Publish button merely because another system has one. |
| E-09 | Implementation waits for independent review and owner approval. |

## Open decisions

### D-01 Architecture alternative

- **Question:** Adopt A, B, or C?
- **Recommended:** C.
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
- **Recommended:** Yes. Authorized work in progress is WIP.
- **Alternatives:** stay in Estimates until repair authorization.
- **Example:** Customer approves diagnosis only.
- **If stay in Estimates:** board hides active diagnostic labor.

### D-05 Waiting Approval as release

- **Question:** Is Request approval / Waiting Approval the release action?
- **Recommended:** Presentation is the release. Waiting Approval is the Estimates-stage consequence. WIP uses present-concern without primary rewind.
- **Alternatives:** separate Publish; release only on successful SMS.
- **Example:** Advisor copies a link at the counter.
- **If status-only release:** WIP additional work cannot release without rewind.

### D-06 Publish button

- **Question:** Add a Publish control?
- **Recommended:** No. Use Request approval / Present recommendation.
- **Alternatives:** Publish plus send.
- **Example:** Tekmetric share/unshare is the analogue, named as share not Publish.
- **If Publish added:** two verbs for one act.

### D-07 Copy link releases

- **Question:** Does copying the portal link present the estimate?
- **Recommended:** Yes, same as Request approval, after I0 readiness.
- **Alternatives:** copy is staff-only preview; customer URL minted only on send.
- **Example:** Customer at the counter scans a QR/link.
- **If copy does not release:** staff can leak unpresented work, which is today’s defect. Preview must use staff routes.

### D-08 Open recommendations at Completed

- **Question:** May an RO enter Completed with unresolved Recommended concerns?
- **Recommended:** Yes, with a visible blocker. Authorized work is done.
- **Alternatives:** require decline/defer first.
- **Example:** Brakes done; alignment recommendation unanswered.
- **If required:** Completed is blocked by sales follow-up.

### D-09 Open recommendations at Closed

- **Question:** Must open recommendations be resolved before Closed?
- **Recommended:** Yes for paid/on-account close, unless staff record decline/defer or a documented exception. Lost close may leave them unresolved with a reason.
- **Alternatives:** allow close with open recommendations.
- **Example:** Customer pays and leaves without answering a cabin filter recommendation.
- **If allowed:** follow-up metrics need the open recommendation, not the closed RO, as the unit.

### D-10 Zero-dollar and no-work close

- **Question:** How do no-work visits close?
- **Recommended:** Lost (or a no-sale close variant) with reason. Do not post as sales. $0 authorized inspection that was performed may close Paid after a $0 invoice if shop policy bills $0.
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
- **Recommended:** When presented. Show delivery failure separately.
- **Alternatives:** only after send success.
- **Example:** SMS fails; customer is standing at the counter with a printed/link copy.
- **If send-gated:** in-person approval has no Waiting Approval state.

### D-13 Additional approval board placement

- **Question:** Where does a WIP RO with a presented additional recommendation sit?
- **Recommended:** Work in Progress column + approval chip. Waiting Approval column remains first-estimate queue.
- **Alternatives:** move card to Waiting Approval; duplicate card.
- **Example:** Brakes in progress; axle seal presented.
- **If moved to Waiting Approval:** shop thinks authorized work stopped.

### D-14 Reopen closed ROs

- **Question:** Add reopen?
- **Recommended:** Yes, later slice, with closeout permission, audit, and invoice correction rules. Comebacks default to a new RO.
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

- **Question:** Automatic?
- **Recommended:** Yes, default on, shop can disable.
- **Alternatives:** manual Start Work only.
- **Example:** Customer approves from the portal after hours.
- **If manual only:** approved cars sit in Estimates overnight.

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
- **If allowed without closeout:** integrity hole (current defect).

### D-20 Customer visibility of declined/deferred

- **Question:** Keep declined/deferred visible on the portal?
- **Recommended:** Yes, after they were presented. Unpresented decline is staff-only.
- **Alternatives:** hide declined.
- **Example:** Customer declined alignment; later visit follow-up.
- **If hidden:** customer cannot see what they declined.

### D-21 Hosted I0 prerequisite

- **Question:** Must hosted shops receive I0 before lifecycle/release work?
- **Recommended:** Yes.
- **Alternatives:** ship release rules on pin without I0.
- **Example:** Production pin lacks `BillableWorkReadiness`.
- **If skipped:** portal can present unresolved prices.

### D-22 Repair hub vs estimate token

- **Question:** Should `/r/{code}` show estimate pricing before release?
- **Recommended:** No. Hub may show visit status. Estimate totals/concerns follow the same presentation rule. Inspection customer URLs should use the existing share publication gate.
- **Alternatives:** hub is always a full living estimate; inspection hub/login/print remain findings-only.
- **Example:** Printing an inspection currently can mint hub access. Login can mint Review estimate. Vehicle records can list a generated estimate PDF.
- **If hub or login remains open:** estimate release is bypassed.
