# Scenario and placement matrix

Proposed behavior after the owner-approved four-state lifecycle, dedicated Estimates workspace, and four-column production board.

Legend:

- **Estimates:** appears in the Estimates workspace
- **Board:** production column, or `—` if the car is not on the production Kanban
- **Portal:** Hidden / Presented / Auth
- Primary states remain Estimates, Work in Progress, Completed, Closed

## Placement rules used below

| Condition | Estimates | Board |
| --- | --- | --- |
| Unfinished or preparing estimate | yes | — unless authorized diagnosis is in production |
| Presented, awaiting first decision | yes | — unless authorized diagnosis is in production |
| Authorized, vehicle not present / future appointment | maybe follow-up | not Ready for Work; scheduled / Awaiting Vehicle visibility |
| Authorized, mobile window and vehicle accessible, work can start, not started | no, unless other sales follow-up | Ready for Work |
| Authorized, fleet unit released, work can start, not started | no, unless other sales follow-up | Ready for Work |
| Authorized, fleet unit not released | maybe follow-up | scheduled / Awaiting Vehicle visibility |
| Authorized, physically present, work can start, not started | no, unless other sales follow-up | Ready for Work |
| All remaining authorized work parts-blocked and available | no, unless other sales follow-up | Waiting Parts |
| Authorized work awaiting parts before arrival | maybe follow-up | scheduled / Awaiting Vehicle visibility, not Waiting Parts yet |
| Production commenced, entirely parts-blocked, still available | additional recs stay in Estimates | Waiting Parts; commencement preserved |
| Production commenced, paused for a non-parts reason | additional recs stay in Estimates | In Progress with On Hold label or filter |
| Some authorized work can proceed | additional recs stay in Estimates | Ready for Work or In Progress |
| Production commenced | additional recs stay in Estimates | In Progress |
| Authorized production complete | remaining recs may stay as follow-up | Completed |
| Closed | follow-up opportunities only | — |

## 1. Simple oil service, immediate authorization

Primary Estimates through presentation and authorization. If the availability condition is met, production column Ready for Work. Start Work or technician start → In Progress → Completed → Closed Paid. Portal hidden until presentation. Copy cannot bypass presentation. Authorization is not In Progress. Payment is not Start Work.

## 2. Diagnostic-only appointment

Diagnosis authorized. Vehicle present. Board Ready for Work, then In Progress while diagnosing. Repair recommendations, if later prepared, stay in Estimates until presented and decided. Portal shows diagnosis package only if presented.

## 3. Diagnosis completed, repair declined

Board In Progress then Completed. Repair Declined remains visible if presented. Invoice diagnosis only.

## 4. Estimate before vehicle arrival

Estimates workspace. Awaiting Vehicle. Not Ready for Work. Portal hidden until presented. Appointment Arrived does not start production.

## 5. Partial estimate approval

Authorized portion can enter Ready for Work if the availability condition is met and work can start. Unanswered Recommended stays in Estimates as follow-up. Do not fabricate Declined. Authorization records presented amounts for the approved concerns. Partial approval uses existing allocation and rounding.

## 6. Multiple concerns, mixed authorization

Same as 5. Deferred remains follow-up eligible and out of the estimate total.

## 7. Multiple technicians

Board In Progress. Tech filter must match every Repair Action owner. Current `?tech=` matches only the first owner (DEF-62).

## 8. One Repair Action waiting for parts

Board In Progress or Ready for Work with a parts chip. Not whole-car Waiting Parts if other authorized work can proceed.

## 9. Partial parts receipt

Stay Waiting Parts if no authorized work can proceed. If receipt enables work and production already started, In Progress. Receipt alone is not commencement.

## 10. Additional recommendation during repair

Primary stays Work in Progress. Board stays In Progress. Axle seal appears in Estimates until presented, then as awaiting approval. Portal hides it until presented. Current living token exposes it immediately.

## 11. Warranty approval pending

Customer-pay sibling can proceed if authorized. Waiting Warranty Approval is a label, not a column.

## 12. Warranty and customer-pay on one RO

One primary lifecycle. Billing split. Not a second board.

## 13. Customer-supplied parts

Blocker is awaiting customer / in hand. Waiting Parts only if remaining authorized work cannot proceed.

## 14. Sublet repair

Board follows remaining authorized work. Optional Waiting Sublet label.

## 15. QC failure and rework

Board In Progress with rework. Completed blocked until QC policy is satisfied if QC is enabled.

## 16. Completed vehicle awaiting pickup

Board Completed. Pickup and unpaid chips. Not Closed.

## 17. Prepaid repair awaiting completion

Deposit does not start production or Waiting Parts. Primary/board follow authorization, vehicle availability, and commencement.

## 18. Fleet vehicle released on account

Completed → Closed On account. Off the board. AR remains. Closed ≠ paid.

## 19. Customer cancels before arrival

Estimates workspace. Closed, No Sale with reason. Lost opportunity if a sales opportunity existed. No invoice. No fabricated authorization or performed work. Not a production column.

## 20. Customer declines all work, no services performed

Stay in Estimates until staff close Closed, No Sale / Lost opportunity. Do not auto-close. No invoice for unperformed work.

## 21. Complimentary assessment and no-charge outcomes

Complimentary assessment performed with no repair required: Completed, No Charge. $0 invoice only if approved invoiceable performed work exists; otherwise a performed-service close record. Do not invent Approved repair work. Do not classify as Lost.

Complimentary assessment performed, repairs recommended but declined: Completed, No Charge for the performed assessment. Declined recommendations stay follow-up. No sales post for unperformed repairs.

Authorized $0 inspection or service that was performed: Paid after a $0 invoice if balance is zero.

Warranty or goodwill with no customer balance: existing warranty, on-account, or collection disposition. Do not invent customer payment.

See D-10. Historical Lost `diagnostic_only` remains current stored behavior until a later closeout slice.

## 22. Reopened completed RO

Today Completed can retreat to In Progress. Closed cannot reopen. Proposed Closed reopen is D-14.

## 23. Comeback after closure

New RO. Prior closed invoice unchanged.

## 24. Refund or invoice correction

Ledger operations. Closed corrections need reopen or credit document.

## 25. Customer attempts unpublished estimate

No doorway shows unpresented Recommended work. Current token, hub, login, vehicle PDF, and short link can leak.

## 26. Concurrent advisor and technician changes

Serialize lifecycle and estimate mutations. Derived board refreshes after commit.

## 27. Authorization arrives while estimate is being edited

Authorize the presented revision only. Stale, missing, or superseded commercial revisions are rejected. Later live totals are not recorded as customer-approved.

## 28. Shop changes workflow configuration with open ROs

Archived labels remain until replaced. Disabled columns remap by derived production placement. Custom terminals remain an integrity defect today.

## 29. Legacy RO upgraded

`approved` / `ready_for_work` map to Ready for Work only with authorization, availability, and no commencement evidence. Do not invent In Progress. `waiting_parts` maps to Waiting Parts only if the RO is available and remaining authorized work cannot proceed. Parts-blocked future arrivals stay scheduled. Closed stays Closed. Presentation classification does not treat token, hub, send, or view existence as presentation. Ambiguous Recommended scope stays hidden until staff re-present on the existing RO. Existing valid links remain. Previous approvals stay intact. See [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md).

## 30. One-person mobile mechanic

Board can be a list. Same-day authorization may show Ready for Work when the mobile availability condition is met. Start then In Progress. QC off. Portal approval, payment, and clock-in are not commencement. Shop-floor presence is the wrong availability test.

## 31. Unanswered recommendation at paid close

Paid close succeeds if performed and invoiced work is authorized. Unanswered recommendation becomes follow-up. Estimates workspace may still list the opportunity after Closed. Do not mark Declined to unlock close.

## 32. Authorized work starts, then every remaining job is parts-blocked

Keep commencement timestamp. If still available, board moves from In Progress to Waiting Parts. When parts enable work, return to In Progress. Do not rewind to Estimates. If availability is also lost, scheduled visibility plus the preserved commencement fact.

## 33. Complimentary assessment, vehicle on site, no authorized billable work

Estimates workspace unfinished / on-site. Shop Board On-site strip, not a production column. No fabricated authorization.

## 34. Checked-in vehicle waiting on customer decision

Estimates workspace awaiting approval. On-site visibility. Not Ready for Work until authorization and remaining work can proceed.

## 35. Additional approval after production started

Board remains In Progress. Estimates lists the new approval. Approval does not move the card to a Waiting Approval column.

## Count example

RO 1042 is In Progress and has two unpresented additional recommendations.

- Shop Board In Progress count: +1
- Shop Board Estimates badge: +1
- Estimates header unique ROs: +1
- Opportunity count: +2
- Sales / posted revenue: unchanged by the Estimates appearance

## Contradictions that revised the architecture

1. Whole-RO Waiting Parts cannot represent scenario 8.
2. A Waiting Approval production column fails scenarios 10 and 35. Additional approval lives in Estimates.
3. Authorization is not In Progress. Scenarios 1, 2, 4, 17, and 30 must not treat approval, payment, or clock-in as commencement.
4. Closed ≠ paid.
5. Token existence is not presentation.
6. Close is not a fabricated customer decision.
7. Primary lifecycle is not the Kanban column set.
8. A future appointment or Awaiting Vehicle car is not Ready for Work.
9. A checked-in vehicle without authorized billable work is not a fifth Kanban column.
10. An existing customer URL is not presentation.
11. Ambiguous historical Recommended scope stays hidden until staff re-present.
12. Complimentary assessment is not automatically Lost.
13. Slice B cannot invent temporary placement that Slice W would later contradict.

## 36. Fleet unit released vs not released

Released fleet unit with authorized work that can proceed and no commencement: Ready for Work. Unreleased unit: scheduled visibility. Customer-waiting appointment alone is not release.

## 37. Authorized work awaiting parts before arrival

Scheduled / Awaiting Vehicle visibility. Not Waiting Parts and not Ready for Work until the availability condition is met.

## 38. Work commenced, then paused for a non-parts reason

Stay In Progress. On Hold label or filter. Not Waiting Parts.

## 39. Ambiguous historical customer estimate

Existing URL remains valid. Verified presented and previously authorized work stay visible. Uncertain Recommended scope is hidden until staff re-present. Newly added work stays hidden.
