# Owner decisions

This register is the architecture register for the RO lifecycle packet merged in PR #386. Slice I-A is merged through #386 and #390.

On 17 December 2026 the owner accepted the Slice I-B product decisions. Those I-B decisions are binding future implementation requirements. They are not implemented. They are recorded here and in [docs/operations/slice-i-b-owner-decisions.md](../../../operations/slice-i-b-owner-decisions.md).

I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main. An open PR, staging branch, or local test result is insufficient. The integration must preserve canonical I0 invoice readiness and I-A presentation authority.

Decisions outside I-B remain as previously classified. This register is still not a signature for D-14 reopen, D-15/D-17 QC and completion, D-16 availability wording, D-18 drag, D-20 declined/deferred wording, D-21 hosted pin timing, or automation mode defaults.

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
| R-08 | Complimentary assessment is not automatically Lost. | Established by the owner in Slice I-B acceptance, 17 December 2026. |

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
- **Classification:** Previously accepted in discussion. Slice I-B later owner acceptance on 17 December 2026 confirms additional Recommended work must not block previously authorized completion and must remain Recommended until a real customer decision. See IB-10.
- The earlier discussion classification is preserved. It was not a signed owner register at the time of the architecture packet.

### D-10 Zero-dollar and no-sale outcomes

- **Accepted final choice:** Completed No Charge, Closed No Sale, and independent Lost opportunities are closeout and reporting classifications, not additional primary states.
  - Complimentary assessment may close without an invoice when no approved invoiceable work exists. Require durable performed-service evidence. Do not invent Approved repair work.
  - Authorized invoiceable work performed at zero customer charge issues a $0 invoice through the existing invoice authority. Financially the invoice is settled. Operationally the visit is Completed No Charge. Do not fabricate payment, cash, capture, deposit, or a receipt implying money changed hands.
  - Cancel before service is Closed No Sale.
  - Warranty or comeback no-charge work is Completed No Charge with existing billing posture retained.
  - Paid diagnostics keep declined or deferred repair opportunities independent of the paid visit.
  - Unanswered recommendations stay Recommended.
- **Classification:** Established by the owner, 17 December 2026. See IB-01 through IB-03.
- **Blocks integrity remediation?** I-B will implement this on the current lifecycle after the payment dependency is satisfied. It is not implemented. I-A does not change closeout. The earlier recommended D-10 default is superseded by this accepted choice.
- Historical Lost `diagnostic_only` rows stay stored until a separately authorized recovery.

### D-11 Invoice issue timing

- **Accepted final choice:** Support automatic Ready Pickup issuance and manual advisor issuance. Default for existing shops and new shops is automatic issuance (`invoice_issue_mode = ready_pickup`). Manual mode does not auto-issue on Ready Pickup. Both modes use `GenerateInvoiceSnapshotAction`, I0 readiness, authorization, reservation, and financial controls. Automatic issuance and Ready Pickup succeed atomically. Failures are visible and actionable.
- **Classification:** Established by the owner, 17 December 2026. See IB-04 and IB-05.
- Current Ready Pickup partial-write and swallowed-failure behavior remains an I-B defect until implementation. The earlier recommended D-11 default of always-explicit issuance is superseded by this accepted configurable default.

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

- **Accepted final choice:** Closed remains terminal. Custom terminal labels must not bypass closeout, financial authority, closeout permission, or collection reservation checks. Compatibility fallbacks must not restore a removed close transition. Reopen stays in the later slice.
- **Classification:** Established by the owner, 17 December 2026. See IB-11.
- Current custom-terminal bypass remains an I-B defect until implementation.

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

## Slice I-B accepted decisions

The owner accepted these I-B requirements on 17 December 2026. Canonical baseline: `3359a555f096b1a683963e5a82d5a77a8e08f7df`. Full binding text is in [docs/operations/slice-i-b-owner-decisions.md](../../../operations/slice-i-b-owner-decisions.md).

1. Visit and opportunity classifications
2. Complimentary assessments
3. Authorized zero-dollar repairs
4. Invoice issuance configuration
5. Ready Pickup integrity
6. On-account sales recognition
7. Paid closeout
8. Lost and unpaid invoices
9. Unfinished authorized work acknowledgment for Paid and On Account
10. Additional Recommended work
11. Terminal permissions and custom statuses

I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main. An open PR, staging branch, or local test result is insufficient. Payment remediation #395 remains an independent dependency. Last reviewed HEAD: `6975306ee58d72f59e160341da16f0402c63df74`. I-B is not implemented.

## Remaining genuine owner decisions outside I-B

1. D-14 reopen, later slice.
2. D-15 / D-17 QC default and completion suggestion, including multi-tech shops.
3. D-16 exact availability rule for mobile and fleet, if the owner rejects the shop-presence analogue above.
4. D-20 final declined/deferred portal wording.
5. D-21 hosted pin timing.
6. Automation mode defaults for Start Work, parts-enabled return to In Progress, and Complete Work.
7. D-18 drag, later.
8. Operational cutover acceptance by Edward and Molly before hosted I-A release, including the read-only impact inventory of affected open repair orders.
9. Historical I-B recovery after the read-only impact inventory. Separate authorization required.

Do not ask the owner to reconsider E-01 through E-16, D-03, D-06, D-10, D-11, D-13, D-19, or the accepted I-B decisions. Isolated Core I-A is merged. Hosted I-A release remains a separate decision.
