# Permissions matrix

Reuse existing capabilities. Do not add permissions unless a later review proves a gap that cannot be expressed with current ones.

## Default role grants

From `config/ark-permissions.php`.

| Capability | Admin | Advisor | Technician | Customer |
| --- | --- | --- | --- | --- |
| `repair_orders.view` | yes | yes | yes | no |
| `repair_orders.manage` | yes | yes | no | no |
| `repair_orders.lifecycle` | **no default** | **no default** | yes | no |
| `repair_orders.closeout` | yes | yes | no | no |
| `estimates.manage` | yes | yes | no | no |
| `estimate_documents.manage` | yes | yes | no | no |
| `financial.view` | yes | yes | no | no |
| `financial.manage` | yes | no | no | no |
| `settings.manage` | yes | no | no | no |
| `production.access` | yes | yes | yes | no |
| `operations.access` | yes | yes | no | no |
| `portal.access` | no | no | no | yes |

Additive sync (`AdditiveAuthorizationSynchronizer`) adds missing default grants and never revokes. Live shops may have extra grants.

## Action → current enforcement

| Action | Current gate | Notes |
| --- | --- | --- |
| View ROs (desktop index/show/PDF) | `repair_orders.view` (`routes/web.php:909-910`, `:1458-1460`) | No technician assignment filter. Show redirects technician-lens users to production landing with no ownership check (`RepairOrderShowController.php:50-52`, `RepairOrderProductionLandingController.php:14-24`). Documented as currently unscoped in `docs/operations/technician-discovery-audit.md:138-144`. |
| View ROs (mobile / tech app) | `MobileStaffAccess::canViewRepairOrder` | Technician must be `assigned_technician_id` (`MobileStaffAccess.php:88-89`). Mobile work list uses Repair Action owner (`MobileWorkProjection.php:60-66`). |
| Edit estimates | manage / estimates.manage on mutating routes | Desktop and mobile disposition require `repair_orders.manage`. Worksheet Approved skips I0. |
| Record authorization exception | Desktop `repair_orders.manage` (`routes/web.php:1941-1943`). Mobile HTTP `canViewRepairOrder` only (`MobileAuthorizationExceptionController.php:25`). Action requires admin/advisor (`RecordAuthorizationExceptionAction.php:19-40`). | Assigned technician is refused by the action. HTTP gate should still match desktop. |
| Complete Repair Action communication | `repair_orders.manage` (`routes/web.php:2000-2002`) | `complete` does not run work-completion authorization. |
| Copy estimate portal link | `repair_orders.manage` (`routes/web.php:1319-1321`) | Does not release via Waiting Approval |
| Staff-assisted customer portal | `repair_orders.manage` (`routes/web.php:1359-1361`) | Logs staff in as the customer. Customer-session visibility rules then apply. |
| Send estimate SMS | `operations.access` on conversation send-estimate | Email additionally requires manage inside controller |
| Record customer authorization (shop) | concern disposition routes | Must remain server-side |
| Portal authorize | valid token + Recommended concerns + I0 on main | No staff capability |
| Assign technicians | manage paths | |
| Change part procurement | `repair_orders.manage` (`routes/web.php:2084-2086`) | Default technicians cannot receive/order parts on web. |
| Repair Action communication / complete | `repair_orders.manage` (`routes/web.php:2000-2002`) | Default technicians can change concern production, not Repair Action status. |
| Change operational status (desktop) | manage **or** lifecycle | Technicians with lifecycle can PATCH any RO id. Catalog roles still gate the edge. No assignment check on `RepairOrderLifecycleController`. |
| Change operational status (mobile) | manage | Technicians blocked (`MobileStaffAccess.php:121-129`). |
| Review request + optional paid close | same as lifecycle (`routes/web.php:1692-1694`) | `close_paid` calls `lifecycle->move(..., closed, paid)` (`SendReviewRequestController.php:71-76`). Default technician catalog does not grant `ready_pickup → closed`. |
| Complete concern production | Desktop manage **or** `production.access` (`routes/web.php:1937-1938`, `RepairOrderConcernProductionStatusController.php:21-24`) | Desktop does not require assignment. Mobile production update requires view, which for technicians is RO-assignee-only (`MobileStaffAccess.php:100-107`). |
| QC / RO Completed | lifecycle transition + catalog roles | |
| Close RO | lifecycle PATCH; close roles in catalog, plus admin/advisor fallbacks | Controller does not check `repair_orders.closeout`. Queue chips use the same PATCH; close chips confirm on the RO first. |
| Post RO | `repair_orders.closeout` | Separate from close PATCH. Allowed after Closed. Payment does not post. |
| Configure workflow / board | `settings.manage` | Admin default only |
| Financial manage | `financial.manage` | Admin |

## Recommended mapping (no new capabilities)

| Action | Capability |
| --- | --- |
| View ROs | `repair_orders.view` |
| Edit estimates | `repair_orders.manage` / `estimates.manage` as today |
| Present estimate / request approval | `repair_orders.manage` only. `repair_orders.lifecycle` must not present. |
| Copy customer estimate link | `repair_orders.manage`. Copy that returns a customer-usable URL must present first. Lifecycle must not copy. |
| Staff estimate preview | `repair_orders.manage`. Must not mint a customer-usable token. Current estimate preview is tokenless. |
| Staff inspection/payment preview | `repair_orders.manage`. Current inspection and payment previews mint hour-long customer-usable tokens. Future preview must not. |
| Record authorization | `repair_orders.manage`. Portal authorize remains token-based, not a staff capability. |
| Assign technicians | `repair_orders.manage` |
| Change operational label / primary state | `repair_orders.manage` or `repair_orders.lifecycle`. Technician lifecycle is floor production only: Start Work, QC, complete production. It is not closeout, invoice posting, or customer presentation. |
| Complete Repair Actions | production + view; technicians |
| QC | lifecycle or manage, shop policy |
| Complete RO | lifecycle/manage + completion gates. Completion is not close. |
| Invoice generate / refresh / post | `repair_orders.closeout` |
| Close RO | `repair_orders.closeout` **and** the lifecycle route. Closeout is currently not required on PATCH or review-request paid close. Technician lifecycle alone must not close. |
| Reopen RO | `repair_orders.closeout`, owner decision |
| Configure workflow | `settings.manage` |
| Board columns | `settings.manage` |
| Estimates workspace view | `operations.access` + `repair_orders.view` | Default technicians lack `operations.access`. Presentation, copy, and authorize stay manage/send gates. |

## Privilege and bypass risks

1. Desktop lifecycle OR-gate: lifecycle without manage can change status if catalog roles allow. Default technician role includes lifecycle and several In Progress edges, including estimate → in_progress.
2. Close via lifecycle PATCH does not require `repair_orders.closeout`, while posting does. Advisor defaults include both, so this is latent for custom grants. Catalog paid-close and lost-close fallbacks can also allow admin/advisor close after a settings change removes the matching Closed edge (`RepairOrderStatusCatalog.php:420-438`, `:684-720`).
3. Send-estimate SMS on `operations.access` can mint tokens and move Waiting Approval after send. Confirm technician operations.access: default technician lacks operations.access, so default technicians cannot use that route.
4. Hidden buttons are not authorization. Every present/authorize/complete/close action must abort on the server.
5. Portal token is a bearer URL. Release must control what the snapshot includes, not only who can mint the URL.
6. Custom transition roles in settings can grant technician close if an admin adds that edge. Settings must not allow a transition that skips closeout authority.
7. `actor === null` in `canTransitionSlug` and `canClose` skips role checks (`RepairOrderStatusCatalog.php:366-368`, `:416-418`). Portal authorize currently advances lifecycle with a null actor. That is intended for customer authorization, not a staff HTTP bypass. Current desktop lifecycle PATCH and review-request paid close pass `$request->user()` (`RepairOrderLifecycleController.php:93-98`, `SendReviewRequestController.php:71-76`). Future staff HTTP must keep a real actor. Null-actor transitions must not be exposed on staff HTTP.
8. Desktop technicians can open, produce, and PATCH lifecycle on ROs that are not assigned to them. Mobile scopes technicians to assignment. Future workflow work should not widen that desktop gap.
9. Mobile API routes use Sanctum and active-staff middleware without capability middleware (`routes/api.php:143`). Each controller must authorize itself.
10. Custom statuses cannot close. `canTransitionSlug` requires `RepairOrderStatus::tryFrom($fromSlug)` when the target is `closed` (`RepairOrderStatusCatalog.php:343-347`). A Settings-added custom → closed edge still fails.
11. Finished-status unauthorized-work checks use a hardcoded slug list (`WorkCompletionAuthorization.php:30-37`). A custom finished status skips that gate.
12. Worksheet Approved is manage-gated and still skips I0. Privilege is not the issue; the missing readiness check is.
13. Mobile work-list assignment and mobile RO-view assignment can disagree for the same technician.
14. Technician My Bay In Progress membership uses Repair Action ownership. Lifecycle start still accepts Primary Technician. Assignment and board membership can disagree.
15. Status-catalog sync can undo shop lane deactivation without a settings.manage action on that request.

## Permission review against current grants and HTTP

Confirmed on Core `4e41b9f8` `config/ark-permissions.php` and `routes/web.php`:

| Actor / path | Current fact | Proposed constraint |
| --- | --- | --- |
| Default technician | `view`, `lifecycle`, `production.access`. No `manage`, `closeout`, `operations.access`, `estimates.manage`. | Keep. Do not add closeout, posting, or presentation to technician defaults. |
| Default advisor/admin | `manage` and `closeout`. No default `lifecycle`. | Close still needs `closeout` on PATCH. Manage without closeout must not close. |
| Desktop lifecycle PATCH | `manage\|lifecycle` (`routes/web.php:1688-1690`). Controller does not check `closeout`. | Close moves additionally require `closeout`. Technician lifecycle must not close, post, or present. |
| Review-request paid close | Same `manage\|lifecycle` gate; `close_paid` calls lifecycle close (`SendReviewRequestController.php:30-33`, `:71-76`). | Same closeout requirement. |
| Invoice generate/refresh/post | `closeout` (`:1684-1686`, `:1696-1702`). | Keep. Lifecycle must not substitute. |
| Estimate portal-link copy | `manage` (`:1319-1321`). Mints customer URL without presentation. | Keep manage. Copy must present first or refuse. Lifecycle must not be added. |
| Staff estimate preview | `manage` (`:1331-1333`). Current preview is tokenless (`RepairOrderPortalEstimatePreviewController.php:14-20`). | Keep tokenless. |
| Staff inspection preview | `manage` (`:1339-1341`). Mints a one-hour inspection token and renders customer `/portal/inspections/{token}` URLs (`RepairOrderPortalInspectionPreviewController.php:21-27`, `PortalInspectionPage.php:58`). Mobile preview returns that customer URL (`MobileRepairOrderInspectionPortalPreviewController.php:26-29`). | Preview must not mint a customer-usable token. |
| Staff payment preview | `manage`. Mints a one-hour pay token (`RepairOrderPortalPaymentPreviewController.php:31`, `CreateCustomerPayTokenAction.php:24-27`). | Preview must not mint a customer-usable token. |
| Send estimate SMS | `operations.access`. Default technician lacks that grant. | Keep. Lifecycle must not send or present. |
| Staff-assisted portal session | `manage`. | Keep. After login, customer visibility rules apply. Session is not presentation. |

## Direct HTTP

Lifecycle, disposition, production, portal-link, preview, send-estimate, invoice, post, and close are HTTP endpoints. Tests must hit those endpoints with under-privileged users, not only hide UI controls. A technician with only lifecycle must fail present, copy, post, invoice, and close. Staff HTTP must not invoke null-actor close or lifecycle moves.
