# First integrity remediation PR

This is an implementation-ready plan. This architecture session does not implement it.

The first bounded PR is **customer confidentiality, portal authorization boundaries, I0 readiness on every customer doorway, and token / hub revocation**. Those defects share one risk: a customer can currently see or authorize work that was never intentionally presented, and leaked URLs cannot be revoked from staff HTTP.

Do not combine the 71-defect inventory into one PR. Do not require four-state migration, the Estimates workspace, or the four-column Shop Board.

## Exact defects

| ID | Current failure | Why this PR |
| --- | --- | --- |
| DEF-01 | Token, hub, or login Review estimate can expose Recommended work without presentation | Confidentiality |
| DEF-02 | Living links pick up later Recommended work | Confidentiality. Full presentation persistence may land here as a dual-read filter, or immediately after in Slice R. This PR must at least stop incidental minting and I0-open doorways from authorizing unpresented work once a hide rule exists. Recommended: ship a conservative hide of Recommended work that has no presentation or prior authorization record, with the migration classification in [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md) so in-flight customers are not locked out. |
| DEF-03 | Hub skips I0 | Customer price integrity |
| DEF-11 | No staff revoke writer for estimate tokens | Cannot close a leaked URL |
| DEF-34 | Login visit summary can show a Draft concern title | Confidentiality |
| DEF-35 | Login Review estimate mints an authorize-capable token whenever Recommended work exists | Authorization boundary |
| DEF-36 | Inspection publication gate bypassed on hub, login, and staff print QR | Inspection confidentiality |
| DEF-37 | Vehicle records can serve generated estimate PDFs without send or presentation | Confidentiality |
| DEF-38 | Portal home/vehicle can 422 on unresolved I0 pricing | Availability plus leak-adjacent failure |
| DEF-39 | Staff inspection and payment previews mint hour-long customer-usable tokens | Preview must stay staff-only |
| Related | Short links redirect with no presentation check. Copy-link mints a customer URL without presentation. Staff estimate preview is already tokenless and must stay that way. Hub codes minted by print or snapshot preparation are incidental doorways. |

DEF-04 / D-21 is a hosted pin prerequisite, not a Core application change in this PR. Hosted shops must receive I0 before this PR’s customer-surface gates can ship hosted.

Out of this PR: closeout, retreat, Ready Pickup, refunds, Lost unpaid invoice, reporting `closed_at`, custom terminals, Estimate→In Progress authorization, DEF-67 through DEF-71 except where a doorway test happens to cover a shared I0 path. Those remain independently deliverable later integrity PRs.

## Current authorities

| Path | Current authority |
| --- | --- |
| Estimate token show / PDF / authorize | `PortalEstimateShowController`, `PortalEstimatePdfController`, `PortalEstimateAuthorizeController`, `ResolveEstimateAccessTokenAction`, `PortalEstimateAuthorization` |
| Token mint | `CreateOrReuseEstimateAccessTokenAction`, `RepairOrderEstimatePortalLinkController`, `CustomerVehicleDetailProjection` |
| Hub | `RepairPortalShowController`, `RepairPortalHubProjection`, `CreateOrReuseRepairOrderPortalAccessAction` |
| Login portal | `PortalHomeProjection`, `PortalVehicleShowController`, `CustomerVehicleDetailProjection` |
| Vehicle documents | `PortalVehicleDocumentController`, `PortalVehicleDocumentAccess` |
| Inspection share | `GuardInspectionCustomerPublication`, inspection token controllers |
| Inspection hub / login / print | `RepairPortalInspectionController`, `PortalVehicleInspectionController`, `RepairOrderInspectionPrintController` |
| Staff previews | `RepairOrderPortalEstimatePreviewController` (tokenless), `RepairOrderPortalInspectionPreviewController` and `RepairOrderPortalPaymentPreviewController` (mint hour tokens) |
| Short links | `PortalShortLinkRedirectController`, `CreatePortalShortLinkAction` |
| I0 | `BillableWorkReadiness` |
| Permissions | copy / preview / portal-session require `repair_orders.manage`. Default technicians lack that grant. |

## Proposed changes

1. Add a customer-visibility filter used by every doorway. Draft stays hidden. Recommended work is customer-visible only when presented, previously authorized, or classified as ambiguous legacy exposure under the recovery procedure. Previously presented declined/deferred history stays visible if D-20’s recommended default is kept.
2. Apply I0 readiness on hub show, hub estimate content, login Review estimate, and customer estimate PDF paths. Unresolved pricing hides prices and authorization instead of 422ing the whole home or vehicle page.
3. Stop login Review-estimate minting unless the work is presentable/authorized under the same filter. Catch I0 failures and hide Review estimate.
4. Copy-link that returns a customer-usable URL must present eligible scope first, after I0, or refuse. Staff estimate preview remains tokenless and must not call `forStaffPreview` in a way that produces a customer URL.
5. Staff inspection and payment previews render staff-only pages. They must not mint customer-usable inspection or pay tokens.
6. Inspection customer URLs on hub, login, and print QR use `GuardInspectionCustomerPublication`, or the owner explicitly accepts findings-only. This packet recommends the same publication gate.
7. Vehicle document routes refuse unpresented estimate PDFs. Invoice PDFs keep existing issued/presented rules.
8. Short-link redirect follows the same customer-visibility rule as the destination.
9. Add staff revoke for estimate tokens, inspection tokens, and hub codes. Revoke is `repair_orders.manage`. Replacement mint still requires presentation.
10. Incidental hub advertisement or print mint does not present estimate scope.

Do not add a Publish button. Initial Request Approval remains the intentional presentation act. If presentation columns are added in this PR, they are nullable and dual-read.

## Transaction and permission boundaries

- Portal authorize continues to use a valid token. Staff HTTP must pass the authenticated actor. Null-actor transitions stay unreachable from staff HTTP.
- Copy, present, revoke, and preview stay `repair_orders.manage`. Lifecycle permission must not present, copy, or revoke.
- Portal authorize may still use a null actor for the customer path. That path must still refuse unpresented or stale revisions.
- Presentation and token mint should commit together. A failed presentation must not leave a newly mintable customer URL for hidden work.
- Home/vehicle reads must not throw `ValidationException` to the customer.

## Migration

- No live migration in this architecture assignment.
- Implementation may add nullable presentation and revocation timestamps. Existing `revoked_at` on tokens is unused by staff writers today.
- Classify open ROs using [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md). Do not treat token or hub existence as presentation of all Recommended work. Do not hide ambiguous in-flight Recommended work solely because scope evidence is incomplete.
- Do not mass-revoke open customer links.
- Hosted: nullable columns, dual-read, old Core must keep serving unmigrated rows. I0 must be on the pin before hosted rollout.

## Tests

Adversarial cases from [ADVERSARIAL_TEST_PLAN.md](ADVERSARIAL_TEST_PLAN.md): 1–10, 2a–2e, 36a–36c.

SQLite: feature tests for every doorway, copy, preview, revoke, login 422 replacement, Draft title omission, inspection publication, and short-link redirect.

Disposable MySQL: the same doorway and authorize tests against MySQL so token hash, timestamp, and I0 validation behavior match hosted engines. Do not point tests at a live shop.

Permission tests: technician with only lifecycle cannot copy, present, preview-mint, or revoke. Advisor without manage cannot copy. Unauthenticated portal token still cannot authorize hidden work.

## Hosted compatibility

- Pin `800d0e79` lacks I0. Shipping this PR hosted without an I0 pin would leave unresolved prices visible on current token pages.
- Stancl pin moves only after Core merge and a pin PR. This plan does not advance the pin.
- Dual-read: old hosted code ignores new presentation columns. New code must not 404 a still-valid token solely because presentation is missing on an ambiguous legacy RO.

## Rollback

Revert application code. Nullable columns may remain. Re-enabling the old living snapshot is a confidentiality regression and needs an explicit owner acceptance if rollback is required after customers have been filtered. Do not drop revocation timestamps in the first rollback.

## Acceptance

- Every doorway in [CUSTOMER_PORTAL_VISIBILITY.md](CUSTOMER_PORTAL_VISIBILITY.md) obeys the same visibility filter.
- Copy cannot mint an unpresented customer URL.
- Staff previews mint no customer-usable token.
- Staff can revoke a leaked token or hub code.
- Home/vehicle do not 422 on unresolved I0 pricing.
- In-flight classified estimates remain reviewable.
- Newly added Recommended work stays hidden until presented.
- No four-state UI, Estimates workspace, or Shop Board column change is required for this PR to land.
- Canned Jobs Phase 1b, SaaS onboarding, VizyPay, and the hosted pin are untouched.
