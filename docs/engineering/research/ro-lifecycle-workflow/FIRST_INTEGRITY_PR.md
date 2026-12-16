# First integrity remediation PR — Slice I-A

This is an implementation-ready plan. This architecture session does not implement it.

The first bounded PR is **customer confidentiality, portal authorization revision integrity, I0 readiness on every customer doorway, intentional presentation, and token / hub revocation**.

Living customer links currently expose whatever Recommended work exists now. A conservative hide rule cannot keep that guarantee unless I-A stores what was actually presented. **Minimum durable presentation persistence therefore belongs in I-A.** Do not ship a knowingly incomplete confidentiality boundary while describing the issue as resolved.

Do not combine the 71-defect inventory into one PR. Do not require four-state migration, the Estimates workspace, or the four-column Shop Board.

## Exact defects

| ID | Current failure | Why this PR |
| --- | --- | --- |
| DEF-01 | Token, hub, or login Review estimate can expose Recommended work without presentation | Confidentiality |
| DEF-02 | Living links pick up later Recommended work | Confidentiality. I-A must persist presentation and filter existing links. |
| DEF-03 | Hub skips I0 | Customer price integrity |
| DEF-11 | No staff revoke writer for estimate tokens | Cannot close a leaked URL |
| DEF-34 | Login visit summary can show a Draft concern title | Confidentiality |
| DEF-35 | Login Review estimate mints an authorize-capable token whenever Recommended work exists | Authorization boundary |
| DEF-36 | Inspection publication gate bypassed on hub, login, and staff print QR | Inspection confidentiality |
| DEF-37 | Vehicle records can serve generated estimate PDFs without send or presentation | Confidentiality |
| DEF-38 | Portal home/vehicle can 422 on unresolved I0 pricing | Availability |
| DEF-39 | Staff inspection and payment previews mint hour-long customer-usable tokens | Preview must stay staff-only |
| Related | Short links redirect with no presentation check. Copy-link mints a customer URL without presentation. Staff estimate preview is already tokenless. Hub codes minted by print or snapshot preparation are incidental doorways. Authorization currently uses live lines, not a presented revision. |

DEF-04 / D-21 is a hosted pin prerequisite, not a Core application change in this PR. Hosted shops must receive I0 before this PR’s customer-surface gates ship hosted. Isolated Core development may proceed without the pin.

Out of this PR: closeout, retreat, Ready Pickup, refunds, Lost unpaid invoice, reporting `closed_at`, custom terminals, Estimate→In Progress authorization, four-state UI, Estimates workspace, Kanban, DEF-67 through DEF-71 except where a doorway test covers a shared I0 path.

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

## Minimum presentation persistence in I-A

I-A must persist, per concern:

- `presented_at`, presenter, presentation revision
- presented snapshot of concern identity, included lines, quantities, labor hours, and prices
- classification of legacy exposure

Without that record, an existing URL cannot distinguish verified presented scope from newly added or modified unpresented work.

Presentation is Request Approval or an equivalent intentional present action. Copy that returns a customer URL must present first. Token or hub existence is not presentation.

## Confidentiality guarantees I-A must deliver

Every customer doorway uses the same filter.

| Scope | I-A guarantee |
| --- | --- |
| Draft | Hidden |
| Verified previously presented Recommended | Visible and authorizable at the presented revision |
| Previously authorized | Visible as authorized history. Later price, quantity, or hour changes are pending revision, not a rewrite of the prior approval |
| Incidental token/hub/short-link/PDF/print | URL may still open. Unpresented Recommended stays hidden |
| Ambiguous historical presentation | Uncertain Recommended scope is hidden until staff review and intentional re-presentation. Previously authorized and verified presented scope stay visible |
| Newly added recommendations | Hidden until presented |
| Existing concern modified after presentation | Customer sees the last presented revision. The new revision is hidden and not authorizable until re-presented |
| Changed prices, quantities, labor hours | Same revision rule. Authorize rejects a stale presented revision |
| Staff-recorded Declined/Deferred that was never presented | Staff-only until presentation or a recorded customer decision after presentation |
| Presented Declined/Deferred | Visible as decision history |

Preserve valid historical approvals and contractual documents. Do not mass-revoke customer links. Do not fabricate presentation history.

## Proposed changes

1. Add nullable presentation rows and presented-revision snapshots.
2. Classify open ROs using [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md). Write presentation rows only for verified presented and previously authorized work.
3. Apply the visibility filter on token HTML/PDF, hub, login Review estimate, vehicle estimate PDFs, and short-link destinations.
4. Apply I0 on every customer estimate surface. Unresolved pricing hides prices and authorization instead of 422ing home/vehicle.
5. Stop login Review-estimate minting unless the filtered scope is presentable or previously authorized.
6. Copy-link presents first or refuses. Staff estimate preview stays tokenless.
7. Staff inspection and payment previews mint no customer-usable token.
8. Inspection customer URLs on hub, login, and print QR use the share publication gate.
9. Vehicle estimate PDFs require presentation. Issued invoice PDFs keep existing issued/presented rules.
10. Staff revoke for estimate tokens, inspection tokens, and hub codes. Replacement mint requires presentation.
11. Authorize the presented revision only. Reject stale revisions.

Do not add a Publish button.

## Transaction and permission boundaries

- Staff HTTP passes the authenticated actor. Null-actor transitions stay unreachable from staff HTTP.
- Copy, present, revoke, and preview stay `repair_orders.manage`. Lifecycle permission must not present, copy, or revoke.
- Portal authorize may still use a null actor for the customer path. It must refuse unpresented, modified-unpresented, ambiguous, or stale revisions.
- Presentation and token mint commit together.
- Home/vehicle reads must not throw `ValidationException` to the customer.

## Migration

- No live migration in this architecture assignment.
- Nullable presentation and revocation columns. Dual-read.
- Do not treat token or hub existence as presentation.
- Do not keep ambiguous in-flight Recommended work visible.
- Do not mass-revoke open customer links.
- Hosted: old Core keeps serving unmigrated rows. I0 must be on the pin before hosted rollout.

## Remaining Slice R after I-A

Slice R does **not** own the confidentiality boundary. After I-A, Slice R owns:

- Estimates-workspace presentation queues and advisor UX
- Follow-up records for unanswered presented recommendations
- Notification after presentation, distinct from presentation itself
- Presentation reporting and approval-duration metrics
- Shop settings for presentation copy and follow-up, not the hide rule
- Later polish of staff re-present banners, if I-A already enforces re-presentation

If I-A lands without durable presentation rows, Slice R cannot be treated as the first time existing links stop leaking new work.

## Tests

Adversarial cases: 1–10, 2a–2e, 5, 6, 10a–10e, 26, 27, 29a, 29b, 36a–36h.

SQLite and disposable MySQL doorway, authorize, revision, revoke, and concurrent presentation/edit tests. Do not point tests at a live shop.

Permission tests: technician with only lifecycle cannot copy, present, preview-mint, or revoke.

## Hosted compatibility

- Pin `800d0e79` lacks I0. Hosted customer-surface release waits for an I0 pin.
- Stancl pin moves only after Core merge and a pin PR.
- Dual-read: old hosted code ignores new presentation columns.

## Rollback

A rollback must not silently restore a known customer confidentiality vulnerability.

- Revert application code only if the previous revision still hides unpresented scope, or if an emergency customer-surface restriction is enabled first.
- Emergency restriction: customer estimate doorways show visit status, previously authorized history, and previously presented contractual documents only. Uncertain Recommended scope stays hidden. Prices for uncertain scope stay hidden.
- Preserve revocation records. Do not drop `revoked_at` or presentation rows in the first rollback.
- Nullable schema may remain.
- In-flight recovery after rollback still requires verified presented or previously authorized evidence. Ambiguous scope stays hidden until re-presented.
- Do not re-enable the living snapshot that exposes current Recommended work.

## Acceptance

- Every doorway obeys the same visibility and revision filter.
- Existing links do not expose newly added or modified unpresented work.
- Ambiguous historical Recommended scope stays hidden until staff re-present.
- Copy cannot mint an unpresented customer URL.
- Staff previews mint no customer-usable token.
- Staff can revoke a leaked token or hub code.
- Home/vehicle do not 422 on unresolved I0 pricing.
- Authorize rejects a stale presented revision.
- Rollback cannot silently restore the living leak.
- No four-state UI, Estimates workspace, or Shop Board change is required.
- Canned Jobs Phase 1b, SaaS onboarding, VizyPay, Business Planner, and the hosted pin are untouched.
