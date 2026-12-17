# Current-state inventory

Source: Core `4e41b9f8`. Hosted pin `800d0e79` matches this inventory except I0 `BillableWorkReadiness` and later Canned Jobs Phase 1a files, which are absent on the pin. Line numbers refer to Core main.

## 1. Repair order lifecycle status

**Field:** `repair_orders.status`, `string(32)`, default `'draft'` (`database/migrations/2026_05_31_210820_create_repair_orders_table.php:15`).  
**Cast:** `RepairOrderStatusCast` → `RepairOrderWorkflowStatus` (`app/Ark/Operations/RepairOrders/RepairOrderStatusCast.php`).  
**Enum:** `RepairOrderStatus` (`app/Ark/Operations/RepairOrders/RepairOrderStatus.php:7-20`).  
**Catalog:** `ro_statuses`, `ro_status_variants`, `ro_status_transitions`, `ro_status_transition_roles`. Bootstrapped by `RepairOrderStatusCatalog` / `RepairOrderStatusCatalogDefaults`.  
**Unknown slug fallback:** `RepairOrderStatus::fromSlug()` returns `Draft` when `tryFrom` fails (`RepairOrderStatus.php:22-26`). Custom statuses are stored as slugs and wrapped by `RepairOrderWorkflowStatus`, not by the enum.

### System statuses

Current default board lanes below are **current behavior**, not the recommended four-column production board.

| Slug | Default label | Default board lane | Terminal | Notes |
| --- | --- | --- | --- | --- |
| `draft` | Draft | Estimates | no | Create default. Advisor board includes Draft (`operationalQueueValues` fallback and catalog `show_on_advisor_board`). |
| `estimate` | Building Estimate | Estimates | no | First line auto-move from Draft. |
| `waiting_approval` | Waiting Approval | Waiting Approval | no | Legacy slug `awaiting_approval` normalizes here (`RepairOrderWorkflowStatus.php:36`). |
| `approved` | Approved | Work in Progress | no | Auto target after customer authorization if not past approval. |
| `waiting_parts` | Waiting Parts | Waiting Parts | no | Manual/catalog move. Parts do **not** auto-set this RO status. |
| `ready_for_work` | Ready for Work | Work in Progress | no | Hidden from forward lifecycle menus (`RepairOrderLifecycleSelectProjection.php:22-25`). Parts-block applies here. |
| `in_progress` | In Progress | Work in Progress | no | Mileage in default. Assignment gate unless solo shop. |
| `quality_check` | Quality Check | Work in Progress | no | Mileage out default. Finished-status authorization applies. |
| `completed` | Completed | Completed | no | Mileage out default. Close source. |
| `invoiced` | Invoiced | Completed | no | Hidden from forward menus. Document truth, not a user stage. |
| `ready_pickup` | Ready for Pickup | Completed | no | Auto-attempts final invoice issue. Close source. |
| `closed` | Closed | none | yes | Requires variant. Off the board. |

Customer copy exists per catalog row (`RepairOrderStatusCatalogDefaults.php:134-146`). Portal hub currently shows `statusDisplayLabel()` plus concern-derived customer estimate status, not only that customer copy.

### Close variants

| Key | Label | Metrics | Bypass standard close rules |
| --- | --- | --- | --- |
| `paid` | Paid | yes | no |
| `on_account` | On account | yes | no |
| `lost` | Lost | no | yes |

`enforce_standard_close_rules` is true only on system Closed. Custom statuses created with `is_terminal` get `enforce_standard_close_rules = false` (`RepairOrderStatusCatalogUpdater.php:114-116`).

### Default transitions

Canonical edges are in `RepairOrderStatusCatalogDefaults::transitionDefinitions()` (`:191-234`). Notable edges:

- `draft → estimate` admin, advisor
- `estimate → in_progress` technician, admin, advisor
- `waiting_approval → in_progress` technician, admin, advisor
- `waiting_approval → closed` admin, advisor
- `invoiced → closed` admin only in the default graph
- `ready_pickup → closed` admin, advisor
- Custom statuses and shop-added edges are preserved by `deactivateNonCanonicalTransitions()`

When the catalog is empty, fallback is `RepairOrderStatus::legacyAllowedOperationalTransitions()` (`RepairOrderStatus.php:164-178`), which is a smaller graph.

### Writers of `repair_orders.status`

| Path | What it writes | Through lifecycle authority? |
| --- | --- | --- |
| `RepairOrderDraftStoreController` | `Draft` on create | create, not a move |
| `AdvisorIntakeService` | `Draft` on create | create |
| `MoveRepairOrderConcernToNewRepairOrderAction` | new RO `Draft` | create |
| `StoreRepairOrderLine` | Draft → Estimate | yes, `lifecycle->move` (`StoreRepairOrderLine.php:128-129`). Desktop `RepairOrderLineStoreController` also moves Draft → Estimate (`:135-137`). |
| `RepairOrderLifecycleController` | requested slug / close variant | yes |
| `MobileRepairOrderLifecycleController` | same | yes |
| `MarkEstimateAwaitingCustomerApprovalAction` | Draft\|Estimate → Waiting Approval | yes, if catalog allows |
| `AdvanceRepairOrderAfterCustomerAuthorizationAction` | toward Approved, then Ready for Work | yes |
| `RetreatRepairOrderAfterAuthorizationRevocationAction` | Approved/WIP family → Waiting Approval | **no**, direct `update` (`:45`). Also called from disposition change and artisan retreat. |
| `SendReviewRequestController` | optional Closed Paid | yes, `lifecycle->move` |
| `LegacyArkSmsImporter` | mapped slug, or Closed when unmapped/empty | **no**. Unmapped import Closed is not closeout (DEF-68). |
| `BackfillRepairOrderStatusCatalogCommand` | catalog slug rewrite, including `ready_for_work` → `approved` | **no**, `forceFill` (`:81`). Not scheduled (DEF-70). |
| Diagnostics fixtures | test/demo rows | not production |

`SendEstimateLinkAction` and `EstimateDocumentEmailDelivery` call the awaiting-approval marker after send. `RepairOrderEstimatePortalLinkController` mints a token and does **not** mark Waiting Approval.

### Readers (representative)

Board projection, lifecycle menus, reports, Today/technician surfaces, portal hub status label, mileage gates, posting/closeout, `estimateDocumentIsFrozen()` via `isTerminal()`, technician DVI queue, operational queues. Full matrix: [STATUS_DEPENDENCY_MATRIX.md](STATUS_DEPENDENCY_MATRIX.md).

### Manual vs derived

RO status is persisted and mostly manually selected from a catalog-constrained menu. Automatic writers: first line, estimate send (Draft/Estimate only), customer authorization advance, authorization revocation retreat. Parts, timers, and production do not write RO status.

### Financial / portal / reporting effects

- Terminal Closed freezes living estimate document refresh (`RepairOrder::estimateDocumentIsFrozen()`, `:341-344`). Estimate send and portal view are not that freeze.
- Closed Paid posts when ready. If posting is blocked, close still commits and `posted_at` stays null.
- Closed On account posts AR inside the close transaction. Unfinished-work acknowledgment is paid-close only.
- Ready Pickup stamps `closed_at` and attempts invoice issue. Ordinary issue failure is swallowed; I0 `ValidationException` is not.
- Payment recording does not post. Explicit post after close is allowed.
- Waiting Approval does not by itself hide or reveal portal content.
- Reports use status slugs for waiting-approval queues and for “completed” date windows. Sales use `posted_at`, not payment date.
- Home board status badges are read-only links. Queue/workboard chips PATCH lifecycle. Close from chips requires RO confirmation. Close menus use a cache path that omits the close variant.

### Shop setting that is stored but unused on create

`shop_settings.default_estimate_state` defaults to `estimate` and is fillable (`ShopSettings.php:92`, `:792`). No application create path reads it. Create always persists Draft. Tests still persist the setting (`ShopSettingsTest.php`).

## 2. Concern disposition

**Field:** `repair_order_concerns.disposition`, default `'draft'` (`create_repair_order_concerns_table.php:20`; later migration set default to `draft` after an intervening `recommended` default).  
**Enum:** `RepairOrderConcernDisposition` — `draft`, `recommended`, `approved`, `deferred`, `declined`.

| Disposition | Customer visible | Counts toward current estimate total | Tracks production |
| --- | --- | --- | --- |
| Draft | no | no | yes |
| Recommended | yes | yes until any concern is Approved, then no | yes |
| Approved | yes | yes | yes |
| Deferred | yes | no | no |
| Declined | yes | no | no |

`visibleToCustomer()` equals `showsInScopeHeader()`, which is “not Draft” (`RepairOrderConcernDisposition.php:85-93`). Declined and Deferred remain customer-visible.

**Create:** `RepairOrderConcernStoreController` writes Draft (`:91-95`).  
**Worksheet/mobile writer:** `UpdateConcernDispositionAction` — disposition, production reset only when leaving the production path, `ConcernDispositionChanged` with `new_disposition`, totals, retreat if no approved invoiceable work remains, invoice refresh, `ApprovedWorkScope`. Desktop and mobile both require manage. This path does **not** call I0 `assertConcernReadyForAuthorization`.

**Portal/staff Record-approval writer:** `RecordCustomerAuthorizationAction` — I0 before Approved, disposition-only update, `ApprovalEvent`, `ApprovedWorkScope`, lifecycle advance/retreat. No `ConcernDispositionChanged`. Production status is unchanged.

**Revoke writer:** `RevokeCustomerAuthorizationAction` — revert disposition only; no production reset; no disposition event.

**Other writers:** concern create (Draft), Testing Package (Recommended + staff `WorkAuthorization`).

Staff Record-approval promotes remaining Recommended concerns only when no concern is already Approved (`RepairOrderAuthorizationStoreController.php:153-173`).

Customer portal authorization is per Recommended concern (`PortalEstimateAuthorization::authorizationMode`). Unified timeline mapper headlines read `disposition`; the writer stores `new_disposition` (DEF-56).

## 3. Concern production status

**Field:** `repair_order_concerns.production_status`, default `'pending'` (`2026_06_24_100000_add_production_status_to_repair_order_concerns.php:12`).  
**Enum:** `ScopeProductionStatus` — `pending`, `in_progress`, `waiting_parts`, `completed`.

Writers:

- `UpdateConcernProductionStatusAction` (desktop + mobile controllers). Completing a concern checks `WorkCompletionAuthorization`. Flag recognition then attributes the RO assignee.
- `ScopeProductionStatusFromPartsSync` — may set Waiting Parts or clear Waiting Parts back to Pending; does not invent In Progress. Called only from `PartProcurementTransition`.
- Worksheet/mobile disposition change resets to Pending when Deferred/Declined. Portal authorize and revoke do not reset production.

Draft and Recommended **do** track production so diagnosis can start before authorization (`RepairOrderConcern.php:230-238`). Flag recognition requires Approved (`earnsFlagRecognition()`).

## 4. Repair Actions (work groups)

**Table:** `repair_order_work_groups`. Domain name in UI is Repair Action. Model `RepairOrderWorkGroup`.  
**Status field:** `status`, default `'pending'` (`2026_08_04_010000_add_repair_action_status_and_latest_update.php:12`).  
**Enum:** `RepairActionStatus` — `pending`, `in_progress`, `waiting_parts`, `waiting_approval`, `complete`.

This enum duplicates RO authorization, concern production, and parts blockers. Writer: `UpdateRepairActionCommunicationAction` sets status and/or Latest Update independently of concern production. Setting `complete` does not run work-completion authorization. Route requires manage.

Ownership: `owner_type` / `owner_user_id`. In Progress gate accepts RO `assigned_technician_id` **or** a Repair Action owner (`RepairOrderLifecycleTransition.php:107-115`). Mobile work list uses Repair Action owner. Mobile RO view uses RO assignee.

Lines may belong to a work group (`repair_order_lines.repair_order_work_group_id`). Destroying a Repair Action nulls that foreign key and keeps the lines.

## 5. Work authorization packages

**Table:** `work_authorizations`.  
**Enum:** `WorkAuthorizationStatus` — `authorized`, `in_progress`, `completed`, `cancelled`.  
These are bay/package records, not customer authorization. Customer authorization is `ApprovalEvent` + concern disposition. Testing Package create writes `authorized` while the concern remains Recommended. `in_progress` and `escalates_to_authorization_id` have no application writer. Outcome recording writes `completed`.

## 6. Line / parts / fitment

Part lines carry `PartProcurementState`: `none`, `sourcing`, `ordered`, `partial`, `received`, `backordered`, `installed`, `canceled`, `awaiting_customer`.  
`PartLineSource`: `shop_supplied` / `customer_supplied`. Customer-supplied labels differ (`PartProcurementState.php:17-43`). Resolved states are Received, Installed, Canceled (`PartProcurementState.php:104-117`). `partial` is a whole-line state, not a received-quantity field.

Procurement PATCH is graph-gated (`PartProcurementTransitions`) and is the only `ScopeProductionStatusFromPartsSync` caller. Line update can rewrite customer-supplied procurement from posture without that graph. Line delete does not resync concern production. Default technicians lack manage, so they cannot PATCH procurement.

Unresolved for approved parts: `RepairOrder::hasUnresolvedApprovedParts()` (`RepairOrder.php:851-855`). This blocks Ready for Work only, not In Progress (`RepairOrderLifecycleTransition.php:123-135`). `partsPressure()` is derived from approved part lines and does not write RO status. Waiting Parts is therefore both a manual RO slug and a derived pressure/concern-production fact. Execution posture can say “Blocked by parts” unless the RO is already In Progress (`RepairOrder.php:527-530`).

`FitmentStatus::RequiredUnresolved` blocks customer-facing sell (`FitmentStatus.php:16-19`).

I0 on main: `BillableWorkReadiness` gates customer estimate pages, portal/staff Record-approval, and final invoice/posting. Worksheet Approved does not call that concern check. Desktop line create omits readiness columns; null bases do not block. Mobile line create writes readiness through `StoreRepairOrderLine`. Package lines are excluded from customer billable scope.

## 7. Estimates and invoices

`estimate_documents` types include estimate and invoice. `EstimateDocumentService::contractualSnapshotIsFrozen` treats a document as frozen when it is a legacy import, an issued invoice, `customer_presented_at` is set, or `issued_at` is set (`:157-168`). `markPresentedToCustomer()` currently applies to invoices only (`EstimateDocument.php:131-139`). Estimate send, portal view, token mint, and hub existence do not set estimate `customer_presented_at` and are not contractual estimate freezing.

Living estimate PDFs refresh until the RO is terminal (`resolveForRepairOrder`, `:302-316`). Issued invoice PDFs are not rebuilt by open. Closed-RO stored estimate PDFs can still be served from the stored file.

Invoice commercial status enum: `InvoiceStatus` issued / partially_paid / paid / voided.

## 8. Payments and AR

`RepairOrderPaymentStatus` unpaid / paid is a projection, not the lifecycle slug. Ledger entries, deposits, refunds, and voids are financial records. Terminal ROs with unpaid issued invoices remain collectible unless Lost (`RepairOrder::allowsAccountsReceivableCollection()`, `:827-840`).

Posting (`RepairOrderPosting`) requires issued invoice, zero balance, not Lost, and on main I0 approved-scope readiness (`RepairOrderPosting.php:21-59`).

## 9. Appointments

`AppointmentStatus`: scheduled, confirmed, arrived (label “Checked in”), no_show, completed, canceled. `ApplyAppointmentStatus` never mutates RO workflow. Intake that links an appointment writes `repair_order_id` only (`AdvisorIntakeService.php:151-153`). Arrival without an RO still needs Check In (`VisitCheckInAction.php:86-93`). Check-in / intake creates an RO in Draft; it does not complete the appointment automatically in the lifecycle transition class. Creating an appointment may attach an existing RO; it does not create one.

## 10. Inspections

Checklist item status is observational (`good` / `monitor` / `needs_attention` / `failed` / `na`), not an RO lifecycle. Portal inspection is available on `/r/{code}/inspection` when findings exist (`RepairPortalHubProjection.php:68-93`). Inspection share uses inspection access tokens, separate from estimate tokens. Share/send of those tokens requires `GuardInspectionCustomerPublication`. Hub, authenticated vehicle inspection, and staff print QR require findings only.

## 11. Technician time

`TechnicianTimeSessionStatus`: open, closed, needs_resolution, deleted. Clock-in/out is shop attendance (`ClockInTechnicianAction`), not bound to a repair order or Repair Action. There is no job-clock entity in `app/Ark/Operations/Labor`. Stopping a clock must not complete a repair; starting a clock must not authorize work. Neither currently writes RO or concern production status.

## 12. Shop Board configuration

`job_board_lanes`: key, name, color, sort_order, active, is_system. Defaults in `app/Ark/Operations/Workboard/JobBoardLaneCatalogDefaults.php`. Home columns are active lanes sorted by `sort_order` (`JobBoardLaneCatalog.php:45-58`). Settings route `PATCH /app/settings/shop/job-board-lanes` behind `settings.manage`. Custom statuses may create an own lane (`RepairOrderStatusCatalogUpdater::ensureOwnLane`). Closed / inactive / `show_on_advisor_board = false` statuses return no column. `JobBoardLaneCatalogDefaults::sync` rewrites system lane name, sort, and active on catalog sync. Technician board is `/app/workboard`. Advisor `/app/workboard` redirects to Shop Board. There is no lane-move route.

Status catalog settings can rename, recolor, relane, toggle board flags, create custom statuses including terminal, and edit transitions/roles. Custom statuses cannot close: `canTransitionSlug` requires a built-in from-enum for `closed`. Settings never archives a status; `active` is written on create and not updated later.

## 13. Portal access objects

| Object | Table | Purpose |
| --- | --- | --- |
| Estimate access token | `estimate_access_tokens` | `/portal/estimates/{token}` |
| Repair portal access | `repair_order_portal_accesses` | durable `/r/{code}` hub |
| Inspection access token | `inspection_access_tokens` | inspection share |
| Portal short link | communications short links | SMS estimate URLs |

`EstimateAccessToken::isUsable()` checks `revoked_at` and `expires_at`. Customer token create sets `expires_at` only when `expiresInDays` is passed; send/copy paths do not pass it, so `expires_at` is null (`CreateOrReuseEstimateAccessTokenAction.php:41-45`). Tests set estimate-token `revoked_at`; no staff estimate-unshare writer was found. Token create always inserts a new row; the reuse flag means an earlier active token still exists (`:38-48`). Older customer tokens remain usable unless expired or revoked outside the send path.

Hub access can be minted by inspection print (`RepairOrderInspectionPrintController.php:67`) and portal advertisement (`RepairPortalAdvertisementProjection.php:38`). `DocumentPdfPresenter::prepareForCustomer` attaches that advertisement, so a living estimate or hub snapshot can mint the code. `revokeAndReplace` exists for compromise but has no staff route in this review.

Authenticated portal is a fourth doorway. `CustomerVehicleDetailProjection` lists Draft/open visits, prints the first concern summary, mints estimate tokens for Recommended work, lists generated estimate/invoice PDFs, and offers inspection URLs when findings exist. Staff can open that portal as the customer via `portal-session`.

Documents library share (`documents.customer_visible`, default false) and RO evidence visibility are separate customer-share controls. They do not gate estimate concern presentation.

## 14. Notifications vs availability

`RecordPortalEstimateViewAction` records first customer open. Communication type `EstimateSent` records outbound send. `last_viewed_at` is token-level. Send success does not set viewed. Waiting Approval move is a send-side effect on Draft/Estimate only; WIP send toasts “Estimate sent. Status stayed …”.

## 15. Permissions

Capabilities in `ArkCapability`. Role defaults in `config/ark-permissions.php`. Details: [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md).

## 16. Background / observers

Lifecycle events go through `OperationalEventRecorder` (`RepairOrderLifecycleChanged`, concern disposition, production, part procurement event names). This investigation did not find a queued job that rewrites RO status. Status writes are request-path actions listed above.

## 17. Tests covering current semantics

Representative: `SendEstimateLinkTest`, `RepairOrderAuthorizationRetreatTest`, `RemoteSellWorkflowTest`, lifecycle/closeout feature tests, I0 portal integrity tests on main. This packet did not re-run the full suite.
