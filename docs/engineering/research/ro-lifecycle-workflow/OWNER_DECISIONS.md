# Owner decisions

This register is the architecture register for PR #386. Independent review recommendations below are **recommended defaults pending explicit owner acceptance**. This review is not a signed owner decision register. Do not mark every decision approved.

Classifications:

- **Established by the owner** — already decided product rule.
- **Previously accepted in discussion** — working constraint, still not an owner signature unless also established.
- **Recommended default pending owner acceptance** — review recommendation, not a signed decision.
- **Still unresolved** — remaining genuine owner choice after recommended defaults are recorded.

## Established by the owner

| ID | Decision |
| --- | --- |
| E-01 | User-facing primary states are Estimates, Work in Progress, Completed, Closed. |
| E-02 | Draft is not a user-facing primary or secondary status. |
| E-03 | Unfinished estimates and unpresented recommendations stay private until intentional presentation. |
| E-04 | Additional recommendations during authorized work must not rewind production. |
| E-05 | Shop owners configure operations; ARK supplies defaults. |
| E-06 | Financial integrity, authorization, tenant isolation, and audit stay system-controlled. |
| E-07 | Board movement must not silently authorize, post, pay, or skip integrity checks. |
| E-08 | No Publish button. Initial Request Approval is intentional presentation of eligible scope. |
| E-09 | Implementation waits for independent review and owner approval. |
| E-10 | Primary lifecycle states are not Kanban columns. |
| E-11 | Dedicated full-width Estimates workspace. Waiting Approval belongs in Estimates, not the production Kanban. |
| E-12 | Factory-default production columns are Waiting Parts, Ready for Work, In Progress, Completed. Closed leaves the board. |
| E-13 | Estimates and Shop Board are contextual projections of one RO. |
| E-14 | Authorization does not establish production commencement. |
| E-15 | Desktop Kanban remains one horizontal row with independent overflow. |
| E-16 | Issue #388 follows lifecycle remediation. |

## Review constraints

| ID | Constraint | Classification |
| --- | --- | --- |
| R-01 | Alternative C remains the foundation. | Previously accepted in discussion. |
| R-02 | Authorization, payment, clocking, and production start are distinct. | Established by E-14. |
| R-03 | Close must not fabricate Declined or Deferred. | Previously accepted in discussion. |
| R-04 | Presentation is the customer-release boundary. Token or hub existence is not proof. | Previously accepted in discussion. |
| R-05 | Integrity defects can be fixed on the current lifecycle. | Previously accepted in discussion. |
| R-06 | Lifecycle permission must not imply closeout, posting, or presentation. Staff HTTP must not use a null actor. | Previously accepted in discussion. |
| R-07 | Ambiguous historical presentation requires staff review and intentional re-presentation before uncertain scope is exposed or authorized. | Review constraint. Not an owner signature. |
| R-08 | Complimentary assessment is not automatically Lost. | Review constraint. D-10 naming remains a recommended default. |

## Reconciled D-01 through D-22

### D-01 Architecture alternative

- **Recommended final choice:** Alternative C with Estimates workspace and four-column production board.
- **Classification:** Previously accepted in discussion. Owner-established direction matches C. Do not reopen.
- **Blocks integrity remediation?** No.

### D-02 Internal Draft representation

- **Recommended final choice:** Keep internal `draft`. Hide it.
- **Classification:** E-02 established. Persistence representation is a technical recommendation.
- **Blocks integrity remediation?** No.

### D-03 Waiting Approval column vs chip

- **Recommended final choice:** Waiting Approval lives in Estimates.
- **Classification:** Established by E-11.
- **Blocks integrity remediation?** No.

### D-04 Diagnostic authorization and production

- **Recommended final choice:** Diagnostic authorization is not In Progress. Authorized diagnosis is production-visible according to availability and commencement. Repair recommendations stay in Estimates.
- **Classification:** Established that authorized diagnosis remains production-visible.
- **Blocks integrity remediation?** No.

### D-05 Presentation as release

- **Recommended final choice:** Request Approval presents eligible scope. Waiting Approval is an Estimates fact, not the portal gate.
- **Classification:** Previously accepted in discussion.
- **Blocks integrity remediation?** I-A must deliver the presentation boundary.

### D-06 Publish button

- **Recommended final choice:** No Publish control.
- **Classification:** Established by E-08.

### D-07 Copy link

- **Recommended final choice:** Copy never bypasses presentation. Staff preview mints no customer-usable token.
- **Classification:** Previously accepted in discussion.
- **Blocks integrity remediation?** This is I-A work.

### D-08 / D-09 Unanswered recommendations

- **Recommended final choice:** Completed and Closed may proceed with unanswered recommendations. Persist follow-up. Unauthorized performed work remains a hard block.
- **Classification:** Previously accepted in discussion.

### D-10 Zero-dollar and no-sale outcomes

- **Recommended final choice:** Do not automatically classify every complimentary assessment as Lost. Use closeout/reporting classifications, not new primary states or Kanban columns:
  - **Completed, No Charge:** legitimate service or assessment performed without a customer charge. Durable record: authorized performed work plus a $0 invoice when existing invoice authority can issue $0 for approved invoiceable work. Do not fabricate payment.
  - **Closed, No Sale:** no sale occurred, with a reason. No performed billable service. No invoice for unperformed work.
  - **Lost opportunity:** an actual sales opportunity was not converted. Reporting classification. Current `lost` variant and `RepairOrderLostReason` remain the stored close family until a later closeout slice names the outcome explicitly.
- Scenario recommendations:
  - Complimentary assessment, no repair required: Completed No Charge. $0 invoice if performed authorized $0 work exists; otherwise a performed-service close record without inventing Approved repair work.
  - Complimentary assessment, repairs recommended but declined: Completed No Charge for the performed assessment. Declined recommendations stay declined follow-up. No sales post.
  - Cancel before arrival: Closed No Sale. Lost opportunity if a sales opportunity existed. No invoice.
  - Decline all, no services performed: Closed No Sale / lost opportunity. No invoice.
  - Authorized $0 inspection or service: Paid after a $0 invoice if authorized work was performed and balance is zero. Not Lost.
  - Warranty or goodwill with no customer balance: existing warranty/on-account or collection disposition `courtesy` / `goodwill`. Do not invent customer payment. Courtesy/goodwill currently remain in posted invoice sales and are excluded separately; do not silently relabel that as Lost.
- **Classification:** Recommended default pending owner acceptance. Current Core uses Lost `diagnostic_only` for some no-sale diagnostic visits.
- **Blocks integrity remediation?** No. I-A does not change closeout.

### D-11 Invoice issue timing

- **Recommended final choice:** Explicit invoice issuance at the appropriate completion or pickup action. Failures visible and actionable. Financial integrity holds regardless of the eventual configurable default.
- **Classification:** Recommended default pending owner acceptance. Current Ready Pickup failure is still an I-B defect.

### D-12 Waiting Approval vs delivery success

- **Recommended final choice:** Presentation sets the awaiting-decision queue. Delivery failure is a communication fact.
- **Classification:** Previously accepted in discussion.

### D-13 Additional approval placement

- **Recommended final choice:** Production card stays. Additional recommendation appears in Estimates.
- **Classification:** Established by E-04, E-11, and E-13.

### D-14 Reopen

- **Recommended final choice:** Later optional slice.
- **Classification:** Still unresolved for a later slice. Not an I-A question.

### D-15 QC

- **Recommended final choice:** Optional shop configuration, off by default for solo operators. When enabled, required QC cannot be bypassed by automatic completion.
- **Classification:** Recommended default pending owner acceptance.

### D-16 Vehicle availability and production entry

- **Recommended final choice:** Approved future appointments are not immediately dispatchable. When the vehicle or service condition is available and authorized work can proceed, Ready for Work does not require a separate manual Start Work action. Start Work or equivalent production evidence moves the work to In Progress.
- Availability conditions:
  - Shop visit: appointment Arrived or check-in / vehicle physically present.
  - Mobile: service location reachable and the visit can start; shop-floor presence is the wrong test.
  - Fleet: unit released to the shop or technician under the fleet policy; not a customer-waiting appointment alone.
- Authorized work awaiting parts before arrival stays scheduled / Awaiting Vehicle visibility. It is not Ready for Work and not Waiting Parts until the availability condition is met.
- **Classification:** Recommended default pending owner acceptance. E-12 and E-14 already establish Ready for Work as a column and authorization as not commencement.

### D-17 Production completion

- **Recommended final choice:** Suggest completion when all applicable authorized work is complete. Do not automatically complete the RO by default. If QC is enabled, suggestion and any later automation cannot bypass required QC.
- **Classification:** Recommended default pending owner acceptance.

### D-18 Drag-and-drop

- **Recommended final choice:** Defer until lifecycle authority and transition safeguards exist.
- **Classification:** Recommended default pending owner acceptance.

### D-19 Custom terminal statuses

- **Recommended final choice:** Closed remains the sole authoritative terminal primary state. Custom operational labels must not bypass closeout or financial safeguards.
- **Classification:** Recommended default pending owner acceptance. Current custom-terminal bypass is still an I-B defect.

### D-20 Declined and deferred visibility

- **Recommended final choice:** Show intentionally presented scope and legitimate customer decision history. Do not expose previously unpresented recommendations merely because staff recorded a disposition.
- **Classification:** Recommended default pending owner acceptance. I-A must hide unpresented declined/deferred work.

### D-21 Hosted I0

- **Recommended final choice:** Require I0 on the hosted Core pin before customer-facing integrity remediation is released hosted. This is a hosted release prerequisite, not a blocker to isolated Core development.
- **Classification:** Recommended default pending owner acceptance.

### D-22 Hub vs estimate token

- **Recommended final choice:** Hub estimate content follows the same presentation rule as the estimate token.
- **Classification:** Previously accepted in discussion.
- **Blocks integrity remediation?** I-A work.

### Automation vs projection

- **Recommended final choice:** Ready for Work and Waiting Parts are deterministic board projections of authorization, availability, and parts readiness. They are not automatic lifecycle transitions. Actual production commencement must be recorded. Consequential transitions use conservative Automatic / Ask advisor / Notify only defaults. Mandatory authorization, permission, completion, and financial safeguards remain non-configurable.
- **Classification:** Recommended default pending owner acceptance.

## Remaining genuine owner decisions

Recommended defaults above are recorded. The owner still needs to accept or change them. Genuine remaining choices:

1. D-10 naming of Completed No Charge / Closed No Sale / Lost opportunity, including whether a $0 invoice is required for every performed no-charge assessment.
2. D-11 whether invoice issue is always explicit or later configurable.
3. D-14 reopen, later slice.
4. D-15 / D-17 QC default and completion suggestion, including multi-tech shops.
5. D-16 exact availability rule for mobile and fleet, if the owner rejects the shop-presence analogue above.
6. D-19 catalog policy after I-B closes the current bypass.
7. D-20 final declined/deferred portal wording.
8. D-21 hosted pin timing.
9. Automation mode defaults for Start Work, parts-enabled return to In Progress, and Complete Work.
10. D-18 drag, later.
11. Operational cutover acceptance by Edward and Molly before hosted I-A release, including the read-only impact inventory of affected open repair orders.

Do not ask the owner to reconsider E-01 through E-16, D-03, D-06, or D-13. Isolated Core I-A development may be authorized separately from hosted cutover acceptance.
