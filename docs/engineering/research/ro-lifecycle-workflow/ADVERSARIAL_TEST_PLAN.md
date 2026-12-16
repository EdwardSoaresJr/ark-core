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

## Authorization and finance

11. Estimate → Start Work without authorization of billable repair is rejected unless a documented shop/diagnostic policy applies.
11a. Customer authorization alone does not Start Work or set Repairing. After-hours portal approval for a future appointment stays Estimates under the default recommendation.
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

## Permissions and HTTP

21. Technician without manage cannot POST present, close, post, or copy portal link. Lifecycle permission alone does not grant those actions.
22. Technician with only lifecycle cannot close even if catalog role is mis-set, once closeout is required.
23. Advisor without settings.manage cannot change lanes or statuses.
24. Direct PATCH lifecycle with a finished status and unauthorized installed work returns 422.
25. Null-actor internal transition cannot be invoked from HTTP. Portal authorize may still use a null actor; staff HTTP must not.
48. Assigned technician cannot record a mobile authorization exception. HTTP manage gate and action advisor/admin check both refuse.
49. Custom status cannot skip finished-status authorization or closeout. Custom → closed either works through closeout authority or is rejected; it must not fail only because `tryFrom` is null.

## Concurrency

26. Two advisors present the same revision; second is idempotent.
27. Customer authorizes while advisor edits lines; one wins; no partial disposition without event.
28. Technician completes concern while advisor closes; close waits or rejects unfinished authorized work per policy.
29. Parts receive and status label edit concurrent; derived blocker wins over stale label.

## Board and configuration

30. Drop/move card cannot authorize or post (if drag exists).
31. Archive label on open RO; card remains findable; cannot assign archived label to new ROs.
32. Disable Waiting Parts column; parts-blocked cars remain visible in In Progress or Ready for Work with a parts chip.
32a. Desktop Kanban stays one horizontal row; columns do not wrap; page does not gain horizontal scroll.
32b. One WIP RO with additional unpresented recommendations appears in Estimates and on the production board without duplicating sales or vehicle counts.
32c. Authorization without commencement does not place the car in In Progress.
32d. Future appointment authorization is not Ready for Work until the vehicle is present.
32e. Checked-in vehicle with no authorized billable work stays visible without a fifth Kanban column.
32f. Started work that becomes fully parts-blocked moves to Waiting Parts and keeps the commencement timestamp.
33. Custom status mapping missing; migration refuses to guess terminal custom slugs.

## Migration and rollback

34. Closed historical RO keeps slug `ready_pickup` history events and Closed current state as stored.
35. Application rollback still renders legacy status labels.
36. Dual-write mismatch detector: primary and slug projection disagree → fail closed on financial actions.
36a. Token existence does not present newly added Recommended work.
36b. In-flight customer reviewing a classified estimate keeps verified presented and previously authorized work after cutover.
36c. Ambiguous legacy exposure follows the recovery procedure; staff can re-present; newly added work stays hidden.

## Solo and fleet

37. Solo mechanic can request approval, start, complete, close Paid without assignment.
38. Fleet on-account close leaves AR collectible.
39. Zero-dollar no-work Lost close does not appear in sales metrics.

## Reporting

40. Ready Pickup RO is not counted as closed in the new metric definition after cutover.
41. Pre-cutover report flag still uses old `completedStatuses` so historical dashboards do not jump mid-day without notice.
50. Waiting-parts reports count ROs whose remaining authorized work cannot proceed, not only a leftover `waiting_parts` slug. Dual Estimates appearance does not increment production car count.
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
