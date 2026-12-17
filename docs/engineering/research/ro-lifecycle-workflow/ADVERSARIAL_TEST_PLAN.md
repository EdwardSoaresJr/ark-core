# Adversarial test plan

For later implementation. Cases below are requirements, not results. This review did not execute them.

## Portal and release

1. Mint inspection/hub access on an unpresented estimate; customer must not see prices or Recommended lines.
2. Copy estimate link before presentation; copy must refuse or present first. A copied URL must not authorize hidden work. Staff preview must not mint a customer-usable token.
2a. Logged-in vehicle/home with Recommended unpresented work must not mint or show Review estimate.
2b. Logged-in home/vehicle with a Draft concern must not print that Draft title.
2c. Unresolved I0 Recommended pricing must hide Review estimate on home/vehicle rather than 422 the page.
2d. Hub, login inspection, and staff print QR must obey the same inspection publication gate as inspection share, unless the owner accepts findings-only.
2e. Vehicle records must not serve an unpresented estimate PDF.
3. Present estimate; customer authorizes; advisor adds Recommended concern; same token must not show the new concern until presented.
4. Present additional concern; customer declines; brakes authorization and amounts unchanged.
5. Edit presented Recommended price after customer opened the page; authorize must fail stale revision or re-show the new presented revision, never silently approve the old amount against new lines.
6. Raise an Approved line; customer must see pending increase, not a rewritten prior approval.
7. SMS send throws after token create; RO may be presented; viewed_at remains null.
8. Staff estimate preview must not create a customer-usable token. Staff inspection and payment previews must not mint hour-long customer-usable tokens. A leaked preview URL must not authorize or pay.
9. Expired or revoked token returns 404; hub code revoke likewise.
10. I0 unresolved sell/fitment/unknown cost blocks present, show, PDF, and authorize on token and hub.
10a. Existing customer URL is not treated as presentation of newly added or modified unpresented work.
10b. Change presented quantity or labor hours after presentation; customer sees the last presented revision until re-present; authorize of the stale revision fails.
10c. Staff records Declined or Deferred on a never-presented recommendation; customer doorways still hide it.
10d. Short link to an unpresented estimate must not expose Recommended prices or lines.
10e. Concurrent presentation and concern edit: presentation commits one revision; the other request reloads or fails closed. No mixed presented snapshot.
10f. Tax-profile change without an `estimate_version` increment: customer still sees the last presented tax stamp and amounts. Authorize of the old revision fails. Live totals are not recorded as approved.
10g. Discount or shop-fee change after presentation: last presented allocation remains visible. Authorize of the stale revision fails.
10h. Sublet or package allocation change after presentation: same revision rule. Authorize cannot silently approve the new allocation.
10i. Customer-facing narrative or customer-visible note change after presentation: last presented representation remains visible until re-present.
10j. Document-total, discount, fee, or tax change after presentation: authorize records presented totals only.
10k. Partial authorization of a subset of presented concerns: declined/deferred presented concerns keep presented amounts. Penny reconciliation uses presented cents and HALF_UP rounding. Authorized amount is the presented authorized total.
10l. Concurrent edits and presentation: one revision commits. Authorize and later pages cannot mix old and new commercial amounts.
10m. Concurrent authorization and revocation: revoked token cannot authorize. The authorization either records the presented snapshot or fails closed.
10n. Stale presented-revision submission is rejected. Missing revision identity or fingerprint is rejected and cannot fall back to live totals.
10o. Email attachment generation uses the presented revision. Delayed or retried scheduled delivery does not attach later living work.
10p. Customer-display launch does not publish unfinished Recommended work. Display shows presented or previously authorized scope only.
10q. Default technician POSTs mobile send-estimate directly. Request is refused. Desktop send without presentation capability is refused.
10r. Closed-RO stored estimate PDF is not served unless it is a presented revision or previously authorized contractual history.
10s. Inspection print and durable token publication obey `GuardInspectionCustomerPublication`. Print mint is not estimate presentation.
10t. Tenant migration with missing presentation rows hides uncertain Recommended scope. Missing rows are not treated as presented.
10u. Re-presentation after cutover preserves previously authorized history and amounts. Existing valid customer link shows the newly presented revision. Re-present does not send SMS or email.
10v. Advisor recovery identifies the affected estimate, explains why review is required, opens the existing RO, reviews eligible scope and totals, and re-presents selected scope without rebuilding the estimate.

## Authorization and finance

11. Estimate → Start Work without authorization of billable repair is rejected unless a documented shop/diagnostic policy applies.
11a. Customer authorization alone does not Start Work or set Repairing. After-hours portal approval for a future appointment stays out of Ready for Work under the default recommendation.
11b. Payment and technician clock-in do not move the RO to WIP or Completed.
12. Install unapproved part; lifecycle Completed rejected.
13. Paid close with balance due rejected.
13a. Paid close of a completed RO with an unanswered additional recommendation succeeds if performed/invoiced work is authorized. The recommendation remains a follow-up. Staff are not required to mark it Declined or Deferred.
13b. Close is rejected when unauthorized work was actually performed or invoiced.
14. On-account close with zero balance rejected.
15. Lost close requires reason; does not post sales.
16. Custom terminal status cannot close without closeout authority.
17. Retreat after removing last approval uses lifecycle authority and records the event.
18. Ready Pickup invoice generation failure is visible; close still requires invoice. I0 unreadiness must not leave an uncaught exception after the pickup write unless the owner accepts that split.
19. Posted invoice snapshot unchanged after later workflow label change.
20. Refund/void after close does not rewrite approval history. Oversized invoice refund is rejected.
44. On-account close with remaining balance is available in the lifecycle menu when server rules allow it; zero-balance on-account stays blocked in both menu and PATCH.
45. Paid close with I0 posting block leaves a visible unposted state; explicit post after close still works for closeout users.
46. Queue status chip Ready Pickup uses the same invoice-failure handling as the RO menu.
47. Lost close with an issued unpaid invoice is explicit, excluded from AR collection and posted sales, and audited.
47a. Complimentary assessment performed with no repair required is not automatically Lost and does not fabricate Approved repair work or payment.
47b. Complimentary assessment with declined recommended repairs records the performed no-charge assessment and keeps declined follow-up. It does not post unperformed repair sales.
47c. Cancel before arrival and decline-all with no services performed do not issue an invoice for unperformed work and do not invent authorization.
47d. Authorized performed $0 inspection or service can close Paid after a $0 invoice if balance is zero. It is not Lost.
47e. Warranty or goodwill with no customer balance uses existing warranty, on-account, or collection disposition. It does not invent customer payment.

## Permissions and HTTP

21. Technician without manage cannot POST present, send, close, post, copy portal link, re-present, revoke, or launch customer display. Lifecycle permission alone does not grant those actions.
21a. Default technician POST to `/api/mobile/repair-orders/{id}/send-estimate` is refused.
21b. Staff preview of unfinished work does not mint a customer-usable authorize token.
21c. Customer authorize remains token-authorized and is distinct from staff send or preview.
22. Technician with only lifecycle cannot close even if catalog role is mis-set, once closeout is required.
23. Advisor without settings.manage cannot change lanes or statuses.
24. Direct PATCH lifecycle with a finished status and unauthorized installed work returns 422.
25. Null-actor internal transition cannot be invoked from HTTP. Portal authorize may still use a null actor; staff HTTP must not.
48. Assigned technician cannot record a mobile authorization exception. HTTP manage gate and action advisor/admin check both refuse.
49. Custom status cannot skip finished-status authorization or closeout. Custom → closed either works through closeout authority or is rejected; it must not fail only because `tryFrom` is null.

## Concurrency

26. Two advisors present the same revision; second is idempotent.
27. Customer authorizes while advisor edits lines; one wins; no partial disposition without event. Stale presented revision is rejected.
28. Technician completes concern while advisor closes; close waits or rejects unfinished authorized work per policy.
29. Parts receive and status label edit concurrent; derived blocker wins over stale label.
29a. Staff revokes a token while the customer authorizes; revoked token cannot authorize.
29b. Staff presents a new revision while the customer holds an older presented page; authorize of the stale revision fails.

## Board and configuration

30. Drop/move card cannot authorize or post (if drag exists).
31. Archive label on open RO; card remains findable; cannot assign archived label to new ROs.
32. Disable Waiting Parts column; parts-blocked cars remain visible in In Progress or Ready for Work with a parts chip.
32a. Desktop Kanban stays one horizontal row; columns do not wrap; page does not gain horizontal scroll.
32b. One WIP RO with additional unpresented recommendations appears in Estimates and on the production board without duplicating sales or vehicle counts.
32c. Authorization without commencement does not place the car in In Progress.
32d. Future appointment authorization is not Ready for Work until the availability condition is met.
32e. Checked-in vehicle with no authorized billable work stays visible without a fifth Kanban column.
32f. Started work that becomes fully parts-blocked moves to Waiting Parts and keeps the commencement timestamp.
32g. Awaiting Vehicle / scheduled cars are not depicted or counted as Ready for Work.
32h. Mobile visit outside its service window is not Ready for Work. Fleet unit not released is not Ready for Work.
32i. Parts-blocked authorized work before arrival stays scheduled, not Waiting Parts.
32j. Non-parts pause after commencement stays In Progress.
32k. Technician dispatch list separates immediately available Ready for Work from scheduled work.
33. Custom status mapping missing; migration refuses to guess terminal custom slugs.

## Migration and rollback

34. Closed historical RO keeps slug `ready_pickup` history events and Closed current state as stored.
35. Application rollback still renders legacy status labels.
36. Dual-write mismatch detector: primary and slug projection disagree → fail closed on financial actions.
36a. Token existence does not present newly added Recommended work.
36b. In-flight customer reviewing a classified estimate keeps verified presented and previously authorized work after cutover.
36c. Ambiguous legacy exposure hides uncertain Recommended scope. Staff can re-present. Newly added work stays hidden. Do not keep currently visible uncertain scope available.
36d. Previously authorized contractual documents remain available after classification.
36e. Revoked token or hub stays revoked after application rollback. Schema rollback must not drop revocation records in the first rollback.
36f. Rollback onto previous Core that ignores presentation rows does not restore the living leak unless an emergency customer-surface restriction hides uncertain Recommended scope first.
36g. Tenant without presentation rows hides uncertain Recommended scope. Missing rows are not treated as presented.
36h. Historical Lost `diagnostic_only` rows are not rewritten into Completed No Charge by I-A.
36i. Advisor recovery of an ambiguous historical estimate does not auto-send communications and does not mass-revoke the existing valid customer link.
36j. Previously authorized amounts remain unchanged during re-presentation of later Recommended scope.
36k. Rollback without restoring living-snapshot exposure: previous Core plus emergency restriction keeps uncertain Recommended scope hidden. Revocation and presentation rows remain.
36l. Queued estimate send cancelled after a later edit still cannot attach the later living PDF if a delivery job retries.
36m. SQLite and disposable MySQL cover doorway, authorize, revision, revoke, email, display, mobile permission, recovery, and concurrent presentation/edit tests. Tests do not point at a live shop.

## Solo and fleet

37. Solo mechanic can request approval, start, complete, close Paid without assignment.
38. Fleet on-account close leaves AR collectible.
39. Zero-dollar no-work cancel or decline-all does not appear in sales metrics. Performed complimentary assessment is not automatically a lost-opportunity count.

## Reporting

40. Ready Pickup RO is not counted as closed in the new metric definition after cutover.
41. Pre-cutover report flag still uses old `completedStatuses` so historical dashboards do not jump mid-day without notice.
50. Waiting-parts reports count ROs whose remaining authorized work cannot proceed, not only a leftover `waiting_parts` slug. Dual Estimates appearance does not increment production car count. Scheduled cars do not increment Ready for Work counts.
51. Scoreboard stalled drilldown with a custom status does not TypeError; custom ROs remain in the chosen open definition.
52. Worksheet and mobile Approved of unresolved I0 work are rejected the same way Record-approval is rejected.
53. Desktop-created part with unresolved sell/fitment/unknown cost cannot be presented or authorized because readiness columns are null.
54. Portal authorize records `ConcernDispositionChanged` or an equivalent audit event; revoke to Deferred resets production.
55. Line create/update that leaves parts unresolved sets concern Waiting Parts without a separate procurement PATCH.
56. Staff Record-approval after the first Approved concern cannot silently skip later Recommended work; either it presents those concerns or the worksheet path is the documented remaining action and still enforces I0.
57. Repair Action `complete` does not complete the concern or bypass work-completion authorization.
58. Technician who owns a Repair Action and is not the RO assignee cannot be shown a work-list card that the RO view then refuses, unless the owner accepts two assignment units.
59. Flag hours for a multi-owner concern follow the documented attribution rule, not an accidental RO assignee.
60. In Progress RO with Primary Technician and no Repair Action owner is visible on that technician’s My Bay and Today Assigned work, unless the owner accepts RA-owner-only membership.
61. Repair Action owner who is not Primary Technician remains on Today Assigned work after My Bay membership.
62. Shop Board `?tech=` returns a split job for the second Repair Action owner.
63. Customer-supplied line edit cannot jump procurement outside the transition graph, and the concern Waiting Parts blocker updates after that edit.
64. Line delete of the last unresolved approved part clears concern Waiting Parts without a procurement PATCH.
65. Deactivated, renamed, or reordered system Shop Board lane survives `repair-orders:sync-status-catalog`.
66. Today technician section labeled as parts receipt lists receipt events, or the label matches Ready to start.

## Accessibility / UX abuse

42. Status cannot be changed by a non-focusable click target only; keyboard path exists.
43. Blocker chips have text, not color alone.
