# Customer portal visibility

## Surfaces

| Surface | Route | Auth | Content |
| --- | --- | --- | --- |
| Estimate portal | `GET /portal/estimates/{token}` (`routes/portal.php:141-142`) | token hash, usable, unexpired | Living estimate snapshot, authorize, deposit, PDF |
| Estimate PDF | `/portal/estimates/{token}/pdf` | same token | I0 readiness on main (`PortalEstimatePdfController`) |
| Repair hub | `GET /r/{code}` and `/portal/r/{code}` | public code | Status, living snapshot totals/concerns, evidence, inspection link |
| Hub inspection | `/r/{code}/inspection` | public code | Findings when recorded |
| Inspection share | inspection access token | separate token | Inspection results |

Staff preview of the estimate page is in-app and does not create a customer token (`PortalEstimatePage` staff preview).

## What customers can see today

Living snapshot: `PortalEstimateSnapshot::forRepairOrder` resolves the current estimate document and presents it through `DocumentPdfPresenter::prepareForCustomer`. `CustomerFacingDocumentBoundary` strips concern `notes` and internal cost/labor-authority keys. Draft concerns are omitted because they are not `visibleToCustomer()`.

### Newly created RO

Staff can mint a hub code by printing documents/inspections or portal advertisement (`CreateOrReuseRepairOrderPortalAccessAction` callers include inspection print and `RepairPortalAdvertisementProjection`). If a code exists, `/r/{code}` shows living estimate totals and customer-visible concerns even if the RO is still Draft/Estimate and Waiting Approval was never set.

Estimate portal-link copy requires a customer, at least one line, and not draft-only (`RepairOrderEstimatePortalLinkController.php:16-22`). It does not require Waiting Approval. Token creation on main runs I0 readiness.

### Unfinished estimates

Draft concerns are hidden. As soon as a concern is Recommended, it is customer-visible on any valid estimate token or hub code. Waiting Approval is not consulted by `PortalEstimateShowController` or `RepairPortalShowController`.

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

### Inspection results

Hub shows inspection when finding count > 0. Inspection portal link is a separate share. Inspection ratings are customer-visible on that surface; this is independent of estimate release.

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
- pin `800d0e79` token create (class absent)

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
- Estimate tokens have `revoked_at`, but no staff revoke writer was found in application actions. Tests set `revoked_at` directly.
- Repair hub access has `revokeAndReplace` for compromise (`CreateOrReuseRepairOrderPortalAccessAction.php:54-74`). No staff HTTP caller was found; `RepairPortalAccessTest` exercises it.

None of these is a complete estimate release. Recommended is currently both “advisor decided this is the recommendation” and “customer may see it.” Those must split: Recommended can remain internal until presented. Document and evidence share controls should stay separate from estimate presentation.

## Portal pricing visibility

Customer presentation policies for labor and parts already exist (`CustomerLaborPresentationPresenter`, `CustomerPartPresentationPresenter`). Workflow change must not bypass those presenters or I0.

## Scenario 25 current outcome

A customer with a previously minted token or hub code can open unfinished Recommended work. A customer without a URL cannot. Copying the portal link is enough to create availability. Unpublished in the owner sense is **not** enforced today.
