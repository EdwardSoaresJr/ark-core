# Scenario matrix

Proposed Alternative C behavior. Current-code contradictions are called out under each scenario where they change the outcome. Primary states: Estimates, WIP, Completed, Closed. Secondary is optional. Blockers are derived.

Legend for portal: Hidden = unpresented/Draft; Presented = customer can see; Auth = can authorize presented Recommended work.

## 1. Simple oil service, immediate authorization

| | |
| --- | --- |
| Primary | Estimates → WIP → Completed → Closed Paid |
| Secondary | Building Estimate → none |
| Concern | Draft → Recommended → Approved |
| RA auth | follows concern |
| RA production | Pending → In Progress → Completed |
| Blockers | none after approval |
| Board | Estimates → WIP → Completed → off board |
| Portal | Hidden until Request approval; then Presented/Auth; after approve, authorized scope visible |
| Next | Start work, complete, close paid |
| Finance | Invoice, payment, post on paid close |

Current: send or portal-link copy can expose Recommended without Waiting Approval.

## 2. Diagnostic-only appointment

| | |
| --- | --- |
| Primary | Estimates → WIP (if diagnosis authorized) → Completed → Closed |
| Secondary | Diagnosing optional |
| Concern | Diagnosis Approved; no repair concern or repair never presented |
| Production | Diagnosis In Progress → Completed |
| Board | WIP while diagnosing |
| Portal | Diagnosis package presented/authorized; repair not visible if never presented |
| Finance | Invoice authorized diagnosis only |

## 3. Diagnosis completed, repair declined

| | |
| --- | --- |
| Primary | WIP → Completed → Closed |
| Concern | Diagnosis Approved; repair Declined |
| Portal | Declined repair visible as declined if it was presented |
| Finance | Invoice diagnosis only; declined not billed |
| Next | Close; deferred follow-up not created for Declined |

## 4. Estimate before vehicle arrival

| | |
| --- | --- |
| Primary | Estimates |
| Secondary | Awaiting Vehicle optional; else Building Estimate |
| Appointment | Scheduled/Confirmed, independent |
| Portal | Hidden until presented; shop may present a pre-arrival estimate |
| Board | Estimates |
| Finance | No invoice |

Current intake still creates Draft RO; appointment Arrived does not start WIP.

## 5. Partial estimate approval

| | |
| --- | --- |
| Primary | Estimates → WIP after any approval |
| Concerns | One Approved, others Declined or still Recommended if not decided |
| Portal | Mixed dispositions visible if presented |
| Board | WIP; remaining Recommended is a follow-up, not a rewind |
| Finance | Totals/invoice follow Approved only |

Current portal is already per-concern. RO Waiting Approval vs Approved is the coarse duplicate.

## 6. Multiple concerns, mixed authorization

Same as 5, plus Deferred sibling. Deferred remains visible, out of total, follow-up eligible. Concern summaries stay independent.

## 7. Multiple technicians simultaneously

| | |
| --- | --- |
| Primary | WIP |
| RA owners | Tech A on brakes, Tech B on tires |
| Production | both In Progress |
| Board | WIP; tech filter shows either assignee/owner |
| Advisor | sees both RA owners; RO assignee may be one person |

Current RO assignee cannot represent both. RA owners can. Shop Board `?tech=` matches only the first owned Repair Action, then the RO assignee. Technician My Bay In Progress requires Repair Action ownership. Today Assigned work can still drop an RA owner who is not Primary Technician.

## 8. One Repair Action waiting for parts

| | |
| --- | --- |
| Primary | WIP |
| Blockers | parts on RA-1; RA-2 in progress |
| Board | WIP + parts chip (recommended). Not whole-car Waiting Parts if other authorized work proceeds |
| Secondary | Waiting Parts only if shop wants the label |

Current: RO `waiting_parts` is a whole-RO slug. Parts do not auto-set it. Parts pressure chips can appear on an In Progress card that remains in Work in Progress. Concern Waiting Parts updates only after a procurement PATCH. Ready for Work is the only RO transition blocked by unresolved approved parts.

## 9. Partial parts receipt

Procurement `partial`. Blocker remains until remaining approved parts received or installed/canceled. Concern production stays Waiting Parts. Do not mark Ready.

## 10. Additional recommendation during repair

| | |
| --- | --- |
| Primary | stays WIP |
| New concern | Draft → Recommended unpresented → presented Recommended |
| Existing brakes | remain Approved, production continues |
| Portal | axle seal hidden until presented; then Auth |
| Board | WIP + approval chip |
| Finance | prior approval amounts unchanged; new approval is a new event |

Current living token exposes the new Recommended concern immediately.

## 11. Warranty approval pending

Primary Estimates or WIP depending on whether other authorized work exists. Secondary Waiting Warranty Approval. Customer-pay sibling can proceed if authorized. Do not bill warranty lines as customer-pay without billing class.

## 12. Warranty and customer-pay on one RO

One primary lifecycle. Split by concern billing class. Portal customer-pay presentation follows customer billing rules. Close may be Paid for customer portion and still need warranty settlement — owner/finance follow-up, not a new primary state.

## 13. Customer-supplied parts

`PartLineSource::CustomerSupplied`. Blocker is awaiting customer / confirm in hand, not shop Ordered. Waiting Parts column only if shop maps that blocker there. Installed requires approved scope.

## 14. Sublet repair

Optional Waiting Sublet label. Primary WIP. Completion of sublet is production/procurement-like, not authorization. No sublet status engine found; do not invent vendor integration here.

## 15. QC failure and rework

WIP, QC enabled. Fail → production reopened, Rework label. Authorization unchanged. Completed blocked until QC policy satisfied or waived.

Current: quality_check is an RO status; no persisted fail result found.

## 16. Completed vehicle awaiting pickup

Primary Completed. Secondary Ready for Pickup. Blocker: vehicle not released; maybe balance due. Board Completed. Portal shows completed/pickup copy. Close not yet.

## 17. Prepaid repair awaiting completion

Deposit/payment exists, work not done. Primary WIP or Estimates. Balance may be zero or credit. Payment does not complete or close. Tekmetric credit-due analogue: if paid exceeds invoice, payment projection must show credit, not Closed.

## 18. Fleet vehicle released on account

Primary Completed → Closed On account. Balance remains. AR posting. Vehicle release recorded. Closed ≠ paid. Collect later via AR.

Current on-account close already supports this.

## 19. Customer cancels before work begins

Estimates. Close Lost / no-sale with reason (no_response, went_elsewhere, duplicate). No invoice post as sale. Appointment Canceled is separate.

## 20. Customer declines all work

Stay Estimates or close Lost with price_declined. No WIP. Portal shows declined presented work. Do not auto-close without staff confirmation.

Tekmetric keeps Declined All in Estimates; ARK can do the same until staff close.

## 21. No-work-performed closure

Lost close, reason diagnostic_only or other, note if required. Metrics exclude Lost from sales (`affects_metrics` false). Do not require fake production complete.

## 22. Reopened completed RO

Today: Completed is not terminal; staff can retreat Completed → In Progress on default graph. Closed cannot reopen. Proposed: Completed → WIP allowed with permission; Closed reopen is D-14.

## 23. Comeback after closure

New RO. Prior closed invoice unchanged. Optional link to prior RO for history. Do not mutate closed financials.

## 24. Refund or invoice correction

Ledger refund/void. If Closed, correction requires reopen or credit document. Status rename must not rewrite invoice snapshots.

## 25. Customer attempts unpublished estimate

Proposed: no customer doorway shows unpresented Recommended work. Existing token, hub, login Review estimate, vehicle estimate PDF, and short link follow the same presentation rule. Inspection customer URLs follow the existing publication gate. Current: token, hub code, or logged-in Review estimate can show Recommended work. Login summaries can show a Draft title. Hub/login/print can show inspection findings without the share publication gate.

## 26. Concurrent advisor and technician changes

Lifecycle and estimate mutations use concurrency guards on staff surfaces. Production update vs lifecycle move must serialize on RO version. Last write must not drop authorization events. Derived board refreshes after commit.

## 27. Authorization arrives while estimate is being edited

Proposed: authorize presented revision only; stale revision rejected. Current: authorizes live concern lines. I0 readiness rechecked on main.

## 28. Shop changes workflow configuration with open ROs

Archived labels remain on open ROs until replaced. Disabled columns remap by primary state. Financial transitions unchanged. Custom terminal creation forbidden in proposed model.

Current: custom statuses can be created terminal; deactivating board flags can hide open ROs from the board (`show_on_advisor_board=false` → no column).

## 29. Legacy RO upgraded

Open `waiting_parts` → primary WIP, derived parts blocker, optional Waiting Parts label. Closed stays Closed with original variant and timestamps. Historical events keep original slugs. Portal tokens remain valid; presentation backfill: already-visible Recommended work on open tokens is treated as presented so customers are not suddenly locked out mid-authorization. Owner may choose stricter backfill (D-22 related).

## 30. One-person mobile mechanic

Solo shop: assignment gate is skipped only when no active Advisor exists. Sole staff auto-assign requires exactly one active staff user. Operational profile Solo Shop / Mobile Mechanic does not skip assignment by itself. Secondary labels off. Board can be a list. Actions: Request approval, Start work, Complete, Close. QC off. I0 and authorization still on.

## Contradictions that revised the architecture

1. Whole-RO Waiting Parts cannot represent scenario 8. Derivation must be per authorized remaining work. Current concern Waiting Parts also lags line create/edit because sync is procurement-PATCH-only.
2. Waiting Approval as a primary rewind fails scenario 10. Release is concern-level. Staff Record-approval currently will not promote later Recommended concerns after the first approval.
3. Closed ≠ paid fails if fleet AR is ignored. On-account stays.
4. Customer Notified as a status fails send-vs-view.
5. RA status as authority fails mixed technician work. Repair Action `complete` is not concern Completed and does not check approved-scope coverage.
6. Board drop converting commercial state (Shopmonkey) fails financial safety; ARK board stays a projection.
7. Worksheet Approved currently can authorize unresolved I0 work. Customer Record-approval cannot. Scenario 1 and 27 must use one Approved gate.
8. Diagnostic Testing Package can be staff-authorized while the concern stays Recommended. Scenario 2 must not treat that `WorkAuthorization` as customer approval.
