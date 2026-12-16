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
| Present estimate / request approval | `repair_orders.manage` |
| Record authorization | `repair_orders.manage` |
| Assign technicians | `repair_orders.manage` |
| Change operational label / primary state | `repair_orders.manage` or `repair_orders.lifecycle` (technician floor moves only) |
| Complete Repair Actions | production + view; technicians |
| QC | lifecycle or manage, shop policy |
| Complete RO | lifecycle/manage + completion gates |
| Close RO | `repair_orders.closeout` **and** lifecycle route — closeout currently not required on the PATCH |
| Reopen RO | `repair_orders.closeout` or destructive, owner decision |
| Configure workflow | `settings.manage` |
| Board columns | `settings.manage` |

## Privilege and bypass risks

1. Desktop lifecycle OR-gate: lifecycle without manage can change status if catalog roles allow. Default technician role includes lifecycle and several In Progress edges, including estimate → in_progress.
2. Close via lifecycle PATCH does not require `repair_orders.closeout`, while posting does. Advisor defaults include both, so this is latent for custom grants. Catalog paid-close and lost-close fallbacks can also allow admin/advisor close after a settings change removes the matching Closed edge (`RepairOrderStatusCatalog.php:420-438`, `:684-720`).
3. Send-estimate SMS on `operations.access` can mint tokens and move Waiting Approval after send. Confirm technician operations.access: default technician lacks operations.access, so default technicians cannot use that route.
4. Hidden buttons are not authorization. Every present/authorize/complete/close action must abort on the server.
5. Portal token is a bearer URL. Release must control what the snapshot includes, not only who can mint the URL.
6. Custom transition roles in settings can grant technician close if an admin adds that edge. Settings must not allow a transition that skips closeout authority.
7. `actor === null` in `canTransitionSlug` skips role checks (`RepairOrderStatusCatalog.php:366-368`). Portal authorize calls `RecordCustomerAuthorizationAction` without an actor (`PortalEstimateAuthorizeController.php:121-130`), which advances lifecycle with `$actor = null` (`RecordCustomerAuthorizationAction.php:92`, `AdvanceRepairOrderAfterCustomerAuthorizationAction.php:52-66`). That is intended for customer authorization, not a staff HTTP bypass. Internal callers must not use null actor for privileged staff moves.
8. Desktop technicians can open, produce, and PATCH lifecycle on ROs that are not assigned to them. Mobile scopes technicians to assignment. Future workflow work should not widen that desktop gap.
9. Mobile API routes use Sanctum and active-staff middleware without capability middleware (`routes/api.php:143`). Each controller must authorize itself.
10. Custom statuses cannot close. `canTransitionSlug` requires `RepairOrderStatus::tryFrom($fromSlug)` when the target is `closed` (`RepairOrderStatusCatalog.php:343-347`). A Settings-added custom → closed edge still fails.
11. Finished-status unauthorized-work checks use a hardcoded slug list (`WorkCompletionAuthorization.php:30-37`). A custom finished status skips that gate.
12. Worksheet Approved is manage-gated and still skips I0. Privilege is not the issue; the missing readiness check is.
13. Mobile work-list assignment and mobile RO-view assignment can disagree for the same technician.
14. Technician My Bay In Progress membership uses Repair Action ownership. Lifecycle start still accepts Primary Technician. Assignment and board membership can disagree.
15. Status-catalog sync can undo shop lane deactivation without a settings.manage action on that request.

## Direct HTTP

Lifecycle, disposition, production, portal-link, send-estimate, and close are HTTP endpoints. Tests must hit those endpoints with under-privileged users, not only hide UI controls.
