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
| View ROs | `repair_orders.view` + mobile view rules | Technician mobile view limited |
| Edit estimates | manage / estimates.manage on mutating routes | Confirm each line route in later implementation |
| Copy estimate portal link | `repair_orders.manage` (`routes/web.php:1319-1321`) | Does not release via Waiting Approval |
| Staff-assisted customer portal | `repair_orders.manage` (`routes/web.php:1359-1361`) | Logs staff in as the customer. Customer-session visibility rules then apply. |
| Send estimate SMS | `operations.access` on conversation send-estimate | Email additionally requires manage inside controller |
| Record customer authorization (shop) | concern disposition routes | Must remain server-side |
| Portal authorize | valid token + Recommended concerns + I0 on main | No staff capability |
| Assign technicians | manage paths | |
| Change operational status (desktop) | manage **or** lifecycle | Technicians with lifecycle can hit desktop PATCH |
| Change operational status (mobile) | manage | Technicians blocked |
| Complete concern production | production controllers | Completion authorization check |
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
7. `actor === null` in `canTransitionSlug` skips role checks (`RepairOrderStatusCatalog.php:366-368`). Internal callers must not use null actor for privileged moves.

## Direct HTTP

Lifecycle, disposition, production, portal-link, send-estimate, and close are HTTP endpoints. Tests must hit those endpoints with under-privileged users, not only hide UI controls.
