# Customer portal visibility

## Surfaces

| Surface | Route | Auth | Content |
| --- | --- | --- | --- |
| Estimate portal | `GET /portal/estimates/{token}` (`routes/portal.php:141-142`) | token hash, usable, unexpired | Living estimate snapshot, authorize, deposit, PDF |
| Estimate PDF | `/portal/estimates/{token}/pdf` | same token | I0 readiness on main (`PortalEstimatePdfController`) |
| Repair hub | `GET /r/{code}` and `/portal/r/{code}` | public code | Status, living snapshot totals/concerns, evidence, inspection link |
| Hub inspection | `/r/{code}/inspection` | public code | Findings when recorded |
| Inspection share | inspection access token | separate token | Inspection results |
| Authenticated portal home/vehicle | `auth:portal` | customer session | Active visit summary, Review estimate, documents, inspection URL |
| Vehicle document PDF | `/portal/vehicles/{vehicle}/documents/{document}` | customer session | Stored EstimateDocument PDF, including estimates |
| Staff-assisted portal | `GET /app/repair-orders/{id}/portal-session` | `repair_orders.manage` | Logs the staff browser in as the customer |

Staff estimate preview is in-app and currently does not create a customer token (`RepairOrderPortalEstimatePreviewController.php:14-20`, `PortalEstimatePage.php:54-66`). `CreateOrReuseEstimateAccessTokenAction` still has a `forStaffPreview` mint path (`:22-32`); estimate preview must not start using it to produce a customer-usable URL.

Staff inspection preview currently mints a one-hour inspection token and renders customer inspection URLs (`RepairOrderPortalInspectionPreviewController.php:21-27`, `PortalInspectionPage.php:58`). Mobile inspection preview returns that customer URL (`MobileRepairOrderInspectionPortalPreviewController.php:26-29`). Staff payment preview currently mints a one-hour pay token (`RepairOrderPortalPaymentPreviewController.php:31`). Those preview tokens are customer-resolvable until expiry. Future staff-only preview must not mint a customer-usable token.

Staff portal-session is an intentional assisted view, not a customer-initiated release (`RepairOrderPortalSessionController.php:14-45`, `routes/web.php:1359-1361`). After that login, the same customer-session visibility rules apply. Portal-session is not presentation.

Waiting Approval, EstimateSent, and send history are not show gates on any of these surfaces. A usable token, active hub code, or portal session is enough. Token or hub existence is not proof that all Recommended work was intentionally presented. An existing customer URL is not proof of presentation.

## What customers can see today

Living snapshot: `PortalEstimateSnapshot::forRepairOrder` resolves the current estimate document and presents it through `DocumentPdfPresenter::prepareForCustomer`. `CustomerFacingDocumentBoundary` strips concern `notes` and internal cost/labor-authority keys. Draft concerns are omitted because they are not `visibleToCustomer()`.

### Newly created RO

Create persists Draft. Intake concerns start Draft. Estimate HTML/PDF/hub snapshots omit Draft concerns (`CustomerFacingDocumentBoundary::sanitizeConcerns`, `:119-129`). Send/copy of an estimate is blocked only when every concern is Draft (`RepairOrder::outgoingEstimateIsDraftOnly`, `:902-916`). If there are **no** concerns, that helper returns false (`:906-907`).

Staff can mint a hub code by printing documents/inspections or by preparing a customer snapshot (`DocumentPdfPresenter::prepare` / `prepareForCustomer` both call `withRepairPortalAdvertisement`, `:26-46`, `:125-139`). Opening a living estimate or hub page therefore can mint `/r/{code}` as a side effect (`PortalEstimateSnapshot.php:22-28`). If a code exists, `/r/{code}` shows living estimate totals and customer-visible concerns even if the RO is still Draft/Estimate and Waiting Approval was never set (`RepairPortalShowController.php:17-22`; test `RepairPortalAccessTest.php:91-99`).

Estimate portal-link copy requires a customer, at least one line, and not draft-only (`RepairOrderEstimatePortalLinkController.php:16-22`). It does not require Waiting Approval. Token creation on main runs I0 readiness.

A logged-in customer can see a Draft visit. `CustomerVehicleDetailProjection` treats every `operationalQueueValues()` slug as an active visit (`:64-67`). When the catalog is booted, that set is `advisorBoardSlugs()` (`RepairOrderStatus.php:121-126`, `RepairOrderStatusCatalog.php:95-104`). Default Draft is `show_on_advisor_board` (`RepairOrderStatusCatalogDefaults.php:135`, `:449`, `:465`). Home and vehicle pages print `visitSummary`, which uses the first concern by position with no `visibleToCustomer()` filter (`CustomerVehicleDetailProjection.php:189-198`; `home.blade.php:94`; `vehicles/show.blade.php:58`). A Draft concern title can therefore appear on the login portal even though estimate cards hide Draft.

### Unfinished estimates

Draft concerns are hidden on estimate/PDF/hub snapshots. As soon as a concern is Recommended, it is customer-visible on any valid estimate token or hub code. Waiting Approval is not consulted by `PortalEstimateShowController` or `RepairPortalShowController`.

If the customer-facing label is `Awaiting your approval` (any Recommended concern), vehicle detail **mints** an estimate token and shows Review estimate (`CustomerVehicleDetailProjection.php:136-144`, `:234-241`). Home loads the same projection (`PortalHomeProjection.php:90-93`). That mint does not require a send or Waiting Approval (`PortalVehicleDetailTest.php:100-155`). Token create throws `ValidationException` when I0 customer-estimate readiness fails (`CreateOrReuseEstimateAccessTokenAction.php:35`, `BillableWorkReadiness.php:121-128`). `PortalVehicleShowController` and `PortalHomeProjection` do not catch it, so home/vehicle can 422 instead of hiding Review estimate.

### Internal recommendations

Draft = internal. Recommended = visible. Concern notes stripped. Internal RO notes are not part of the snapshot concern payload after the boundary.

### Revised prices

Living snapshot updates until the RO is closed. A customer with an old token sees current prices, not the price at send time, unless a contractual freeze applies. Estimate documents freeze contractually when presented/issued; `markPresentedToCustomer` is invoice-only. Living estimate links therefore track edits.

### Additional work

New Recommended concerns appear on existing tokens and hub pages without a new send. That is the additional-recommendation defect.

### Declined / deferred

`visibleToCustomer()` is true. They appear with declined/deferred marks. They do not count toward the current estimate total.

### Invoices

Issued/frozen invoice PDFs are served via vehicle records / payment surfaces, not as a rewrite of the live estimate PDF (`PortalEstimatePage` comment `:160-164`). Hub can still show living totals.

Authenticated vehicle records list any `EstimateDocument` with `generated_at` and a viewable PDF (`CustomerVehicleDetailProjection.php:210-223`, `PortalVehicleDocumentAccess.php:16-27`). That includes **estimate** PDFs, not only invoices (`PortalVehicleDetailTest.php:69-76`, `:95-97`). Access does not check send, Waiting Approval, or `customer_presented_at`. Vehicle document routes serve the stored file (`PortalVehicleDocumentController.php:21-37`). If a living estimate PDF is stale (`needs_pdf_refresh`), `hasViewablePdf` is false (`EstimateDocumentService.php:319-333`).

Staff opening an invoice PDF without `preview=1` marks it presented (`EstimateDocumentPdfController.php:17-20`). `markPresentedToCustomer` is invoice-only (`EstimateDocument.php:131-139`). That freezes silent invoice rewrite. It is not an estimate hide/show flag.

Pay pages require an issued non-voided invoice and balance due. Account statements use posted AR invoices.

### Inspection results

Share/send of an inspection portal link requires `GuardInspectionCustomerPublication` (`RepairOrderInspectionPortalLinkController.php:19`, `SendInspectionLinkAction.php:49`). The guard blocks missing findings, incomplete coverage, or publication blockers. Existing inspection tokens stay resolvable after later gaps (class comment `:8-10`).

These customer surfaces show recorded findings **without** that publication gate:

- Repair hub inspection card when finding count > 0 (`RepairPortalHubProjection.php:68-94`)
- `/r/{code}/inspection` (`RepairPortalInspectionController.php:89-101`; `RepairPortalAccessTest.php:129-156`)
- Authenticated `/portal/vehicles/{vehicle}/inspections/{repairOrder}` ownership check only (`PortalVehicleInspectionController.php:82-89`); vehicle detail offers the URL whenever findings exist (`CustomerVehicleDetailProjection.php:177-186`)
- Staff inspection print/PDF, which also mints hub access with findings only (`RepairOrderInspectionPrintController.php:24-30`, `:53-69`)

Inspection item notes are on the customer report after prefix strip (`InspectionReportProjection.php:368`). Photos use the customer-facing allowlist.

### Internal notes

Concern notes removed at customer boundary. Other internal notes depend on scoped-note customer boundary. Do not treat staff worksheet notes as portal-safe without that boundary.

## I0 readiness (Core main only)

`BillableWorkReadiness::assertRepairOrderReadyForCustomerEstimate` blocks unresolved sell price, required unresolved fitment, and unknown acquisition cost without acknowledgement, for lines in customer estimate scope.

Applied on main:

- customer token create
- live estimate page (blocks display and authorization)
- authorize POST
- estimate PDF
- SMS send

Not applied:

- repair hub show
- authenticated portal home/vehicle, except token mint which **does** assert I0 and can 422 the page
- vehicle document PDF serve (stored file)
- inspection customer surfaces
- pin `800d0e79` token create (class absent)
- worksheet/mobile concern Approved (`UpdateConcernDispositionAction`)
- desktop-created lines whose readiness columns are still null (`RepairOrderLineStoreController`; `BillableWorkReadiness` blocks only present unresolved enums)

## Notification vs availability vs view

| Event | Meaning |
| --- | --- |
| Token minted | Customer **can** open if they have the URL |
| SMS/email send succeeded | Shop attempted delivery |
| SMS/email failed | Availability may still exist if token was created before send threw — send creates token first (`SendEstimateLinkAction.php:71`) |
| First portal open | `RecordPortalEstimateViewAction` + `last_viewed_at` |
| Waiting Approval | Operational status, Draft/Estimate send side effect |

Failed SMS must not be recorded as viewed. Current view recording is portal-open based. Keep that. Do not infer view from Waiting Approval.

## Existing release-like mechanisms

ARK does not have a Publish button for estimates. Closest mechanisms:

- Draft vs Recommended (customer visibility of a concern)
- Draft-only send block
- Token mint (availability)
- `customer_presented_at` on invoices
- I0 readiness (price integrity, not intentional release)
- Waiting Approval after send from Draft/Estimate only
- Documents library `customer_visible`, default false, with Show to Customer / Shop only (`SetDocumentVisibilityAction`, `DocumentVisibilityController`). This shares uploaded/scanned customer documents. It does not hide or reveal estimate concerns.
- Evidence visibility on the RO (`RepairOrderEvidenceVisibilityController`). Customer-facing evidence projections filter shared evidence. This is photo/file share, not estimate-line release.
- Estimate tokens have `revoked_at`, but no staff revoke writer was found in application actions. Tests set `revoked_at` directly. Resend mints a **new** token and leaves the previous token usable (`SendEstimateLinkTest.php:128-141`; `CreateOrReuseEstimateAccessTokenAction.php:37-48`).
- Inspection tokens also honor `revoked_at` if set. No Core inspection-token revoke writer was found. Customer inspection tokens are created with `expires_at` null (`CreateOrReuseInspectionAccessTokenAction.php:33-37`).
- Repair hub access has `revokeAndReplace` for compromise (`CreateOrReuseRepairOrderPortalAccessAction.php:54-74`). No staff HTTP caller was found; `RepairPortalAccessTest` exercises it.
- Short links `/go/{code}` redirect if not expired (`PortalShortLinkRedirectController.php:13-21`, `PortalShortLink.php:36-41`). No send-state or presentation check. Purpose resend overwrites `destination_url` on the existing code (`CreatePortalShortLinkAction.php:19-36`).

None of these is a complete estimate release. Recommended is currently both “advisor decided this is the recommendation” and “customer may see it.” Those must split: Recommended can remain internal until presented. Document and evidence share controls should stay separate from estimate presentation. Staff preview must not mint a customer-usable token. Copy of a customer link must present first or refuse.

Release work must cover every customer doorway listed above, including documents, inspection, short links, hub, and authenticated vehicle pages. Filtering only the estimate token page leaves the other doors open. The first integrity PR is this doorway set plus I0, minimum durable presentation persistence, authorization revision integrity, and revoke. See [FIRST_INTEGRITY_PR.md](FIRST_INTEGRITY_PR.md).

## Portal pricing visibility

Customer presentation policies for labor and parts already exist (`CustomerLaborPresentationPresenter`, `CustomerPartPresentationPresenter`). Workflow change must not bypass those presenters or I0.

## Scenario 25 current outcome

A customer with a previously minted token or hub code can open unfinished Recommended work. A logged-in customer can also receive a newly minted Review estimate URL when Recommended work exists, including on an In Progress RO. Draft concern titles can appear on login visit summaries. Inspection results can appear on hub/login/print-QR without the share publication gate. Unpublished in the owner sense is **not** enforced today.

## Confidentiality rules after I-A

Every customer doorway uses the same filter. Presentation is Request Approval or an equivalent intentional present action. Copy that returns a customer URL must present first.

| Scope | Customer visibility and authorization |
| --- | --- |
| Draft | Hidden |
| Verified previously presented Recommended | Visible and authorizable only at the presented revision of concern identity, lines, quantities, labor hours, and prices |
| Previously authorized | Visible as authorized history at the authorized amounts. Later edits are pending revision. Preserve `ApprovalEvent` history and issued contractual documents |
| Incidental token, hub, short link, login Review estimate, print QR, or vehicle PDF | URL may still open. Unpresented Recommended stays hidden. Token mint is not presentation |
| Ambiguous historical presentation | Uncertain Recommended scope is hidden until staff review and intentional re-presentation. Do not keep currently visible uncertain scope available for convenience |
| Newly added recommendations | Hidden until presented |
| Existing concern modified after presentation | Customer sees the last presented revision. The new revision is hidden and not authorizable until re-presented |
| Changed prices, quantities, labor hours, or authorization revision | Same revision rule. Authorize rejects a stale presented revision |
| Staff-recorded Declined/Deferred that was never presented | Hidden until presentation or a recorded customer decision after presentation (D-20) |
| Presented Declined/Deferred | Visible as decision history |
| Unanswered recommendations after close | Shop follow-up. Do not hide previously presented declined/deferred history. Do not fabricate a customer decision |
| Staff preview tokens, if any still exist during cutover | Incidental links, not presentation |

Do not mass-revoke customer links. Do not fabricate presentation history. Preserve valid historical approvals and contractual documents.

Slice I-A delivers these doorway guarantees, including durable presentation rows and presented-revision checks. Slice R does not first establish the hide rule. Remaining Slice R work is Estimates-workspace presentation UX, follow-up queues, notification after presentation, and presentation reporting. See [FIRST_INTEGRITY_PR.md](FIRST_INTEGRITY_PR.md) and [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md).

A rollback must not restore the living snapshot that exposes current Recommended work. Emergency customer-surface restriction keeps uncertain scope hidden. See the rollback section of the migration strategy.
