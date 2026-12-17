# Confirmed existing defects

Ranked by severity. These are current-code findings on Core `4e41b9f8` unless noted. They are independent of whether Alternative C is approved.

## High

### DEF-01 Customer visibility is not an intentional release

Recommended concerns are customer-visible (`RepairOrderConcernDisposition::visibleToCustomer`). Estimate show/authorize do not check Waiting Approval. Portal-link copy mints a token without moving status (`RepairOrderEstimatePortalLinkController`). A logged-in vehicle page also mints an authorize-capable token whenever the customer-facing label is `Awaiting your approval` (`CustomerVehicleDetailProjection.php:136-144`). Unpublished in the owner sense is not enforced.

### DEF-02 Living links expose later recommendations

`PortalEstimateSnapshot` resolves the living document. New Recommended concerns appear on existing tokens and hub pages. Additional-work scenario 10 fails confidentiality.

### DEF-03 Repair hub skips I0 readiness and authorization gate

`RepairPortalShowController` renders living snapshot totals/concerns with only public-code resolution. No `BillableWorkReadiness` re-check. Hub is not the authorize POST, but it discloses estimate content. On main, token pages re-check I0 and hide totals when blocked (`PortalEstimatePage.php:106-116`); hub does not. Opening a living estimate snapshot also mints hub access through `prepareForCustomer` → Repair Portal advertisement (`PortalEstimateSnapshot.php:22-28`, `DocumentPdfPresenter.php:32,43-46,125-139`).

### DEF-04 Hosted pin/production lack I0

Pin `800d0e79` token create does not call `BillableWorkReadiness` (class absent). Documented production Core is that pin. Unresolved prices can reach customers on hosted shops until I0 is pinned and deployed.

### DEF-05 Custom terminal statuses skip closeout

`canTransitionSlug` applies close rules only when target is `closed`. Catalog updater allows custom `is_terminal`. `move()` still freezes documents for any terminal slug. A custom terminal can skip invoice/balance/paid/on-account rules.

## Medium-high

### DEF-06 Authorization retreat bypasses lifecycle authority

`RetreatRepairOrderAfterAuthorizationRevocationAction` writes `waiting_approval` directly. Skips catalog role checks, assignment/parts/mileage/closeout gates, and the normal move path. Can rewind In Progress. Callers include disposition change (`UpdateConcernDispositionAction.php:67-71`), authorization with no remaining approved work (`RecordCustomerAuthorizationAction.php:93-97`), and artisan `ark:repair-orders:retreat-without-approved-work` (`RetreatRepairOrdersWithoutApprovedWorkCommand.php`).

### DEF-07 Estimate/Waiting Approval → In Progress without authorization

Default catalog allows technician/admin/advisor `estimate → in_progress` and `waiting_approval → in_progress`. `WorkCompletionAuthorization::lifecycleBlockedReason` applies only to quality_check, completed, invoiced, ready_pickup, closed. Bay work can start before customer authorization.

### DEF-08 Close via lifecycle PATCH does not require `repair_orders.closeout`

Route allows manage or lifecycle. Posting route requires closeout. Close is a commercial finalization. Latent for custom grants; advisor defaults include both capabilities.

## Medium

### DEF-09 `closedBetween` treats unfinished close as completed

`completedStatuses()` includes ReadyPickup, Invoiced, and Completed. `closedAtSql` falls back to `updated_at` for those statuses. Ready Pickup also stamps `closed_at` (`RepairOrderLifecycleTransition.php:317-319`, `RepairOrderOperationalDates.php:23-32,61-63`). Cycle-time and “closed” windows can include cars still in the shop, using the pickup timestamp as the close date.

### DEF-10 Ready Pickup auto-invoice failure is silent or uncaught

Ready Pickup is not terminal, so `move()` runs outside a transaction (`RepairOrderLifecycleTransition.php:367-369`). The status write and `closed_at` stamp happen before invoice issue (`:317-323`). `issueFinalInvoiceIfEligible` catches only `RuntimeException` and logs (`:399-408`). I0 final-invoice readiness throws `ValidationException` (`BillableWorkReadiness.php:144-150`, called from `GenerateInvoiceSnapshotAction.php:31`). That exception is not swallowed. The RO can already be Ready Pickup with `closed_at` set when the request fails. Ordinary generation failures stay Ready Pickup without an invoice; later close then blocks on missing invoice. `RepairOrderLifecycleController.php:110-122` reports issue success only after the fact.

### DEF-11 Estimate tokens stay live; no staff unshare

Customer estimate tokens are created with null `expires_at` unless a caller passes `expiresInDays`. Send/copy do not. `revoked_at` is honored if set, but no staff estimate-token revoke action was found. Resend creates a new token and leaves the previous token usable (`SendEstimateLinkTest.php:128-141`). Hub `revokeAndReplace` exists without a staff route. Documents/evidence share toggles do not revoke estimate URLs. Inspection tokens likewise have no Core revoke writer and null customer expiry. Short links redirect without a presentation check. Combined with DEF-01/02, a leaked estimate, hub, inspection, or short URL stays live.

### DEF-12 Repair Action status duplicates production/parts/approval

Manual RA status can contradict concern production and procurement. Board and finance ignore it, but advisors can be misled.

### DEF-13 `default_estimate_state` unused on create

Setting persists; create paths always Draft. Shop configuration implies a start state that the application ignores.

### DEF-14 Unknown status slug falls back to Draft

`RepairOrderStatus::fromSlug` returns Draft. Custom slugs are handled by `RepairOrderWorkflowStatus`, but enum helpers that call `fromSlug` can misclassify unknown values as Draft.

### DEF-15 Desktop vs mobile lifecycle permission split

Technicians default to lifecycle without manage. Mobile blocks them. Desktop route allows lifecycle and does not check assignment. Catalog still role-gates edges, including several technician In Progress moves. Desktop show/index/PDF and production-status writes are likewise unscoped for technicians; mobile view and production require assignment.

### DEF-16 Board hide can drop open ROs

`show_on_advisor_board=false` or inactive status yields no column. Open work can disappear from the Shop Board without closing.

## Low / design debt

### DEF-17 Twelve statuses mix lifecycle, authorization, parts, QC, invoice, pickup

Not a runtime crash. It is the product defect this packet addresses.

### DEF-18 No reopen after Closed

Corrections have no first-class path. Documented limitation; severity depends on shop correction volume.

### DEF-19 Lost close bypasses standard close rules

Intentional in catalog (`bypass_standard_close_rules`). Remains a risk if Lost is used to skip invoice on a visit that should have been a sale. Requires reason; still needs audit review.

### DEF-20 Clock is not job-scoped

Not a defect if documented. Becomes a defect if later automation treats clock-out as repair complete.

## Closeout and ledger defects found after the first packet

These were verified against Core `4e41b9f8` after the first architecture PR. They do not change the recommended four-state architecture. They do change Slice 0 integrity work.

### DEF-21 Close menus ignore the selected close variant

Lifecycle select and board menus pass a `RepairOrderLifecycleSelectCache` into `blockingReason`. For non-lost close, that path uses `selectCache->standardCloseBlockingReason()` (`RepairOrderLifecycleTransition.php:68-69`), which calls `RepairOrderCloseoutAuthority::blockingReason()` **without** the variant (`RepairOrderLifecycleSelectCache.php:73-79`). Paid blocking then applies to On account:

- Remaining balance disables Closed - On account in the dropdown/chip menu, even though server PATCH would allow it.
- Zero balance can leave Closed - On account enabled; PATCH still rejects it (`RepairOrderCloseoutAuthority.php:54-59`).

`RepairOrderLifecycleController` does not pass the cache (`RepairOrderLifecycleController.php:43-49`). Server close still uses the real variant. This is a UI/server split, not a silent financial bypass. Surfaces: RO lifecycle select (`repair-order-lifecycle-select.blade.php`), workboard/queue cards, intake qualification cards, conversation context menus.

### DEF-22 On-account close skips unfinished-work acknowledgment

Paid and on-account close both run unauthorized-work hard blocks (`RepairOrderLifecycleTransition.php:80-84`). Operational unfinished-work acknowledgment applies to Closed only when the variant is `paid` (`RepairOrderOperationalOutstandingWork.php:39-47`). On-account close can skip the finish/pickup unfinished-work challenge that paid close still requires. Unauthorized unapproved work remains blocked. Added lines on an already Approved concern still follow the temporary `blocksWork()` policy (DEF-27).

### DEF-23 Paid close can leave Closed, paid, and unposted

Paid close calls `RepairOrderPosting::postWhenReady` inside the close transaction (`RepairOrderLifecycleTransition.php:333-335`). If posting is blocked, including I0 finalization unreadiness (`RepairOrderPosting.php:51-57`), `postWhenReady` returns the RO unchanged (`:77-83`). Close still commits. Sales reports key off `posted_at` (`OperationalReportDateScope.php:209-221`). Result: Closed + zero balance + issued invoice, missing from posted sales, until someone uses the explicit post route.

`postWhenReady` is documented as “soft auto-post after payment” (`RepairOrderPosting.php:73-75`). `RecordLedgerEntryAction::recordPayment` does not call posting (`:44-108`). The only Core caller of `postWhenReady` is paid close (`RepairOrderLifecycleTransition.php:334`). Recording the final payment does not post.

### DEF-24 Lost close can abandon an unpaid issued invoice

Lost bypasses standard close rules (`RepairOrderCloseoutAuthority.php:28-30`). Lost is excluded from posted sales (`OperationalReportDateScope.php:214-218`) and from AR collection (`RepairOrder.php:833-834`). An issued unpaid invoice can remain on a Lost RO while collection and sales treat the visit as not collectible and not a sale. Intentional for true no-work Lost. Hazardous if Lost is used to close a visit that should have been Paid or On account. Keep Lost explicit and audited (DEF-19).

### DEF-25 Catalog close-role fallbacks ignore removed close edges

If the catalog has statuses but no matching Closed transition role for the actor:

- Paid / on-account close still succeeds for admin or advisor from Ready Pickup, Completed, or Invoiced (`RepairOrderStatusCatalog.php:420-438`, `:706-720`).
- Lost close falls back to admin or advisor from any from-status (`:684-704`).

Removing a close edge in settings does not fully revoke those roles’ close ability. Combined with DEF-08, close permission is catalog-plus-fallback, not `repair_orders.closeout`.

### DEF-26 Waive copy claims a reopen that does not exist

`WaiveRepairOrderBalanceAction.php:36-38` rejects a terminal RO with “Reopen financial closeout before waiving a balance.” No reopen writer was found. Closed financial corrections have no first-class path (DEF-18). The message implies a recovery action staff cannot take.

### DEF-27 Added work on an Approved concern does not block finish

Temporary policy (`docs/operations/approved-scope-coverage.md`, `WorkCompletionAuthorization.php:657-669`): labor or a part added after approval stays out of approved dollars and the invoice, but `blocksWork()` returns false when the concern is Approved. Install, completion, and finished RO status can proceed. The extra work is not represented as previously authorized. Documented temporary policy, still an integrity limitation for completion and close.

### DEF-28 Invoice refunds are not capped to collected money

Staff refund routes validate `amount` min `0.01` and max `999999.99` (`RepairOrderLedgerRefundController.php:22-24`, mobile equivalent). `recordRefund` requires an issued invoice (`RecordLedgerEntryAction.php:111-124`). `record()` rejects amounts `<= 0` (`:478-479`). Invoice refunds are not capped to payments plus deposits collected. Pre-invoice deposit refunds **are** capped to unapplied deposits (`:143-147`). Balance math adds refunds back (`BalanceDueCalculator.php:151`). An oversized refund increases remaining due instead of being rejected.

### DEF-29 `InvoiceStatus::Voided` is modeled and read, not written

Readers exclude or return Voided invoices (`BalanceDueCalculator.php:43,69,98,173`, report totals, PDF refresh, customer show). No Core application writer of invoice `voided` was found. Invoice correction after issue has no void action. Combined with no reopen, issued-invoice correction is incomplete.

### DEF-30 Explicit post is allowed after close and does not require an open RO

`RepairOrderPostController` posts without `ensureOpenForEditing`. `RepairOrderPosting::post` still requires closeout capability (`routes/web.php:1684-1686`) and I0/invoice/balance/lost gates. This is the recovery path for DEF-23. It is not a second close. Architecture work must keep post after Closed available when Paid close left the RO unposted, and must not treat Closed as forbidding a still-valid post.

### DEF-31 Workboard status chips are lifecycle writers

Home Shop Board cards are a read projection: status is a badge link to the RO (`home-board-card.blade.php:85-88`). Queue/technician workboard cards, intake qualification cards, and conversation context menus use `lifecycle-status-menu`. Non-close moves, including Ready Pickup, POST the same lifecycle PATCH (`lifecycle-status-menu.blade.php:62-69`, `card.blade.php:20-38`). Close options require RO confirmation (`RepairOrderLifecycleSelectProjection.php:222-241`). A chip move to Ready Pickup can stamp `closed_at` and attempt invoice issue without opening the RO. There is still no drag-and-drop writer. Chips are not a second engine, but they are a status-move surface with financial side effects.

### DEF-32 Lifecycle finish checks omit I0 invoice readiness

`blockingReason` for lifecycle moves does not call `BillableWorkReadiness`. I0 is enforced at invoice generate and at posting. Ready Pickup can therefore be selected while I0 would refuse the auto-issue. Combined with DEF-10, I0 failure can occur after the status/`closed_at` write.

### DEF-33 Warranty coverage is hardcoded to zero

`FinancialPositionCalculator.php:24` sets `$coverageCents = 0` with comment `F7 - keep interface; return zero`. Customer responsibility and remaining customer balance ignore warranty/insurance coverage in financial position. Mixed warranty and customer-pay visits cannot rely on that projection for the warranty-pay portion.

## Customer-doorway defects found after the closeout pass

Verified on Core `4e41b9f8`. These extend DEF-01/03/11. They do not change Alternative C. Release must cover every customer surface, not only the estimate token page.

### DEF-34 Login portal shows Draft visit titles

`CustomerVehicleDetailProjection::visitSummary` uses the first concern by position with no disposition filter (`:189-198`). Home and vehicle pages print that summary (`home.blade.php:94`, `vehicles/show.blade.php:58`). Active visits include Draft when that slug is on the advisor board (`:64-67`, `RepairOrderStatus.php:121-126`). Estimate cards hide Draft; login summaries currently do not.

### DEF-35 Login portal mints estimate tokens for Recommended work

When `labelForRepairOrder` is `Awaiting your approval`, vehicle detail mints a customer estimate token and exposes Review estimate (`CustomerVehicleDetailProjection.php:136-144`, `:234-241`). Home builds cards through the same projection. Test: Recommended work on an In Progress RO produces `/portal/estimates/` (`PortalVehicleDetailTest.php:100-155`). No send or Waiting Approval is required.

### DEF-36 Portal home/vehicle can 422 on unresolved Recommended pricing

That mint calls `CreateOrReuseEstimateAccessTokenAction`, which asserts I0 customer-estimate readiness and throws `ValidationException` (`:35`, `BillableWorkReadiness.php:121-128`). Controllers do not catch it. A logged-in customer opening home or vehicle during unfinished pricing can fail the page instead of seeing the visit without Review estimate. Estimate HTML catches the same exception and sets `customerFacingBlocked`.

### DEF-37 Inspection publication gate is share/send only

`GuardInspectionCustomerPublication` runs on inspection portal-link copy and inspection SMS send. Hub, `/r/{code}/inspection`, authenticated vehicle inspection, and staff inspection print/QR show recorded findings without that gate. Print also mints hub access (`RepairOrderInspectionPrintController.php:65-69`). Share-link publication can be bypassed once any of those URLs exists.

### DEF-38 Vehicle records expose generated estimate PDFs

Authenticated document lists include any EstimateDocument with `generated_at` and a viewable PDF, including estimates (`CustomerVehicleDetailProjection.php:210-223`). `PortalVehicleDocumentAccess` checks ownership, vehicle, `generated_at`, and PDF presence only (`:16-27`). Staff opening an estimate PDF can set `generated_at`. No send or presentation check.

### DEF-39 Staff invoice PDF open marks the invoice presented

Non-preview staff invoice PDF open calls `markPresentedToCustomer` (`EstimateDocumentPdfController.php:17-20`). That is invoice-only and freezes silent living invoice refresh even if the customer never received the file. It is not an estimate release control. Later invoice-release work must not treat staff PDF open as customer presentation unless the owner chooses that.

## Permission, catalog, and reporting defects found after the portal pass

Verified on Core `4e41b9f8`. These do not change Alternative C. Slice 0/4/5 must not assume current reports or custom-status close already work.

### DEF-40 Mobile authorization exception HTTP is view-gated; the action still refuses technicians

Desktop exception store requires `repair_orders.manage` (`routes/web.php:1941-1943`). Mobile `MobileAuthorizationExceptionController` requires only `canViewRepairOrder` (`:25`). `RecordAuthorizationExceptionAction::actorMayRecord` still requires admin or advisor (`:19-24`, `:37-40`). An assigned technician is refused with `AccessDenied`. The HTTP edge is weaker than desktop and the action; it is not a working technician privilege hole. Align the mobile controller with manage, and keep the action check.

### DEF-41 Waiting-parts counts are always zero on two reports

`OperationalIntelligence.php:322` and `AdvisorQueuePressure.php:33` compare `workboardLaneStatus() === RepairOrderStatus::WaitingParts`. The method returns `RepairOrderWorkflowStatus`. Sibling reports use `->is(...)` and work. Waiting-parts pressure is currently under-reported on those two surfaces.

### DEF-42 Custom statuses cannot close

`canTransitionSlug` requires a built-in enum from-status when the target is `closed` (`RepairOrderStatusCatalog.php:343-347`). Settings can add a custom → closed edge, and paid close still requires pickup/invoiced/completed unless the variant bypasses rules (`RepairOrderCloseoutAuthority.php:32-38`). Custom “ready” statuses cannot paid-close.

### DEF-43 Custom slugs fall out of scoreboard buckets and can crash stalled drilldown

Scoreboard classifies with `status->enum()`, which is null for custom slugs (`ShopOperatingScoreboard.php:258`, `:886`). Custom open ROs still count as open (`:998-1001`) but miss WIP/parts/QC/pickup buckets. Stalled drilldown passes that null into `isActiveProduction(RepairOrderStatus $status)` (`:895`, `:1034`). If a stall age is configured and a custom-status RO is old enough, that is a TypeError.

### DEF-44 Inventory and dashboard filters drop custom slugs

RO index status filter uses `RepairOrderStatus::tryFrom` (`RepairOrderIndexController.php:25`). Dashboard `statusRow` does the same (`ShopDashboardProjectionBuilder.php:215`) and then builds inventory URLs from the enum or null (`:231`). Custom rows appear; drill-down opens the unfiltered open queue.

### DEF-45 Technician workboard lanes drop custom technician-board statuses

Technician lane resolution maps slugs through `RepairOrderStatus::tryFrom` and drops nulls (`RepairOrderStatusCatalog.php:213-216`). Advisor lanes keep slug strings.

### DEF-46 Open-count definitions disagree

Scoreboard open = not closed and not terminal. Shop pulse open = not closed, including custom terminals. Ops report open queue = advisor-board slugs. Lifecycle work must pick one open definition before renaming slugs, or dashboards will move for unrelated reasons.

### DEF-47 Status archive is not shipped

Catalog reads `ro_statuses.active`. Settings create statuses as active and never write `active` afterward (`RepairOrderStatusCatalogUpdater.php:117`, update path `:220-296`). There is no archive/deactivate/delete status action. Lane `active` is the only archive-like control. The proposed archive-status behavior does not exist yet.

### DEF-48 Finished-status authorization is a hardcoded slug list

`WorkCompletionAuthorization::FINISHED_STATUSES` is quality_check, completed, invoiced, ready_pickup, closed (`:30-37`). A custom finished or terminal slug skips that unauthorized-work lifecycle check. Combined with DEF-05, custom terminals can skip both closeout and finished-status authorization.

## Concern, Repair Action, and authorization-writer defects

Verified on Core `4e41b9f8` after the permission/catalog pass. Alternative C still holds. Slice 0/1/3 must not assume every Approved write already ran I0, recorded a disposition event, or synchronized parts production.

### DEF-49 Worksheet and mobile Approved skip I0 concern readiness

Portal and staff Record-approval call `BillableWorkReadiness::assertConcernReadyForAuthorization` before Approved (`RecordCustomerAuthorizationAction.php:127-129`). Desktop `RepairOrderConcernDispositionController` and mobile `MobileConcernDispositionController` call `UpdateConcernDispositionAction`, which does not. An advisor with manage can mark a concern Approved while sell, fitment, or unknown cost is unresolved. Later customer presentation and invoice generation still re-check I0; the Approved write itself does not.

### DEF-50 Portal/staff authorization and revoke skip disposition events and production reset

Worksheet `UpdateConcernDispositionAction` writes disposition, resets production when the concern leaves the production path, and records `ConcernDispositionChanged` with `new_disposition` (`:41-60`). `RecordCustomerAuthorizationAction::applyConcernDispositions` writes disposition only (`:127-131`). `RevokeCustomerAuthorizationAction` writes the revert disposition only (`:102-104`). Revoke to Deferred leaves production Completed/In Progress. Coverage fallback treats every labor/part on an Approved concern as covered when there is no `ApprovedWorkScope` and no disposition event (`WorkCompletionAuthorization.php:706-711`, `:737-746`). Portal authorize currently records `ApprovedWorkScope`. Legacy Approved concerns that have neither scope nor event are treated as fully covered.

### DEF-51 Staff Record-approval will not authorize later Recommended concerns

`RepairOrderAuthorizationStoreController::presentedRecommendedDispositions` returns an empty map when any concern is already Approved (`:153-161`). After the first approval, additional Recommended work is not promoted by Record-approval. The remaining staff path is worksheet/mobile disposition, which skips I0 (DEF-49) and still records the disposition event and `ApprovedWorkScope`.

### DEF-52 Desktop line create omits I0 readiness columns

Mobile `StoreRepairOrderLine` writes `SyncLinePricingReadiness` attributes (`:78-93`). Desktop `RepairOrderLineStoreController` creates the line without `acquisition_cost_basis`, `selling_price_basis`, or `fitment_status` (`:80-124`). Those columns are nullable with no default (`2026_12_15_000100_add_line_pricing_readiness_to_repair_order_lines.php:20-27`). `BillableWorkReadiness` blocks only when the enum is present and unresolved (`:30-47`). Null bases therefore pass customer estimate, authorization, and invoice readiness until a later update writes the columns. Desktop line update does write readiness (`RepairOrderLineUpdateController.php:63-87`).

### DEF-53 Parts production sync runs only on the procurement PATCH

`ScopeProductionStatusFromPartsSync` is called only from `PartProcurementTransition::move` (`:63-71`). Desktop and mobile line create write `procurement_state` without that sync. `RepairOrderLineUpdateController` can persist a new procurement state from the editor (`:123`) and does not sync concern production. `DestroyRepairOrderLine` deletes the line without that sync (`:43-46`). Concern Waiting Parts is derived from every part line on a production-tracked concern (`ScopeProductionStatusFromPartsSync.php:69-76`, `:107-110`). RO Ready-for-Work blocks unresolved Approved parts only (`RepairOrder.php:851-855`). Concern production and RO parts gates can disagree after create/edit/delete.

### DEF-54 Testing Package is staff-authorized while the concern stays Recommended

`AuthorizeTestingPackageAction` creates a Recommended diagnostic concern, a Repair Action, a $0 package line, and `WorkAuthorization` status `authorized` (`:47-54`, `:89-93`). Package lines are excluded from I0 customer billable scope (`BillableWorkReadiness.php:184-187`). Approved invoice totals include non-labor/non-part lines on Approved concerns without labor/part coverage (`EstimateTotalsCalculator.php:195-199`). `WorkAuthorizationStatus::InProgress` and `escalates_to_authorization_id` have no writer.

### DEF-55 Repair Action complete skips work-completion authorization

Concern Completed checks `WorkCompletionAuthorization::completionBlockedReason` (`UpdateConcernProductionStatusAction.php:40-47`). `UpdateRepairActionCommunicationAction` writes `complete` with no coverage check (`:55-59`). Route requires manage (`routes/web.php:2000-2002`). Repair Action `complete` and concern `completed` are different tokens on different fields. Destroying a Repair Action nulls `repair_order_work_group_id` and keeps the lines (`RepairOrderWorkGroupDestroyController.php:27-36`).

### DEF-56 Unified timeline mapper reads the wrong disposition key

`UpdateConcernDispositionAction` records `new_disposition` (`:58-59`). `OperationalTimeline::concernDispositionTitle` uses that key (`:173`). `OperationalEventEntryMapper::dispositionHeadline` reads `payload['disposition']` (`:193-197`). Unified/customer timelines and mobile intelligence therefore headline “Concern disposition changed” even when the event stored Approved/Declined/Deferred.

### DEF-57 Flag recognition attributes the RO assignee, not Repair Action owners

On concern Completed, `RecognizeConcernFlagProductionAction` credits `repair_orders.assigned_technician_id` (`:64-66`, `:112-119`). Missing assignee defers recognition. Multiple Repair Action owners on one concern do not split flag hours.

### DEF-58 Mobile work list and mobile RO view use different assignment units

Technician work list includes ROs that have a Repair Action owned by that user (`MobileWorkProjection.php:60-66`). Mobile RO view requires `assigned_technician_id` (`MobileStaffAccess.php:88-89`). A technician can see a car on the work list and be refused the RO, or open an assigned RO that is absent from the work list.

### DEF-59 Competing disposition writers

There is no single concern-disposition authority. Worksheet/mobile use `UpdateConcernDispositionAction`. Portal authorize and staff Record-approval use `RecordCustomerAuthorizationAction`. Revoke uses `RevokeCustomerAuthorizationAction`. Testing Package and concern create write Recommended/Draft directly. Later lifecycle work must keep one contractual write path, or explicitly dual-write events, production reset, I0, and `ApprovedWorkScope`.

## Shop Board, technician membership, and parts-writer defects

Verified on Core `4e41b9f8` after the concern/Repair Action pass. Alternative C still holds. Home Shop Board remains a status projection with no drag writer. These findings change Slice 4/5 membership and parts-sync work.

### DEF-60 Technician In Progress board membership ignores Primary Technician

`WorkboardLens::filterRepairOrders` keeps an In Progress RO only when the technician owns a Repair Action (`:150`, `:160-167`). Lifecycle In Progress still accepts `assigned_technician_id` or a Repair Action owner (`RepairOrderLifecycleTransition.php:107-116`). An In Progress RO with only Primary Technician and no Repair Action owner is therefore startable and absent from technician My Bay. Today technician sections start from that same lens (`TodayOperationalComposer.php:61-66`). Waiting Parts and Quality Check use `default => true`, so every technician sees those cars.

### DEF-61 Today Assigned work drops Repair Action owners who are not Primary Technician

After the RA-owner lens, `TodayOperationalComposer::technicianActions` skips an In Progress RO when `assigned_technician_id` is set and is not the current user (`:359-362`). A technician who owns a Repair Action on another person’s Primary Technician RO can be on My Bay and still missing from Today Assigned work.

### DEF-62 Shop Board technician filter matches only the first owned Repair Action

`JobBoardListPageBuilder::matchesTech` takes the first owned work group, then falls back to `assigned_technician_id` (`:329-339`). A second Repair Action owner on a split job does not match `?tech=` unless that user is also the first owner or the RO assignee. Scenario 7’s current board filter is not “either owner.”

### DEF-63 Customer-supplied line edit bypasses the procurement graph

Procurement PATCH is graph-gated (`PartProcurementTransition.php:27-30`) and then syncs concern production. Line update can write `Received` or `AwaitingCustomer` from customer posture (`RepairOrderLinePartMetadata.php:85-87`, `RepairOrderLineUpdateController.php:50,123`) without that graph and without `ScopeProductionStatusFromPartsSync`.

### DEF-64 Status-catalog sync rewrites system Shop Board lanes

`JobBoardLaneCatalogDefaults::sync` fills existing system lanes from defaults, including `active => true`, `name`, and `sort_order`, and preserves only color (`:120-134`). Sync runs from `RepairOrderStatusCatalogDefaults::sync` (`:379-380`) and from `repair-orders:sync-status-catalog`. A shop that deactivated, renamed, or reordered a system lane can have that lane restored by catalog sync.

### DEF-65 Today “Parts received” is Ready to start, not parts receipt

Technician Today section `parts_received` is titled “Parts received” and lists Approved / Ready for Work with copy “Ready to start” (`TodayOperationalComposer.php:108-123`). The section is a dispatch queue, not a receipt event.

### DEF-66 Default technicians cannot change part procurement or Repair Action communication

Web procurement PATCH and Repair Action communication require `repair_orders.manage` (`routes/web.php:2084-2086`, `:2000-2002`). Default technicians have view, production, and lifecycle, not manage (`config/ark-permissions.php:82-88`). They can change concern production. Parts receipt and Repair Action Latest Update/status remain advisor/manage work unless a shop adds manage.

## Additional source-verified defects from the delayed lifecycle, portal, permission, concern, and Shop Board audits

Verified on Core `4e41b9f8` after the delayed audits. Alternative C still holds. These are current-code findings, not architecture changes.

### DEF-67 Blade identity checks never match catalog-backed RO status

`$repairOrder->status` is `RepairOrderWorkflowStatus` (`RepairOrderStatusCast.php:11-16`). Several views compare that object to a `RepairOrderStatus` enum with `===`:

- Waiting Parts helper copy on the parts rail (`repair-order-rail-tab-parts.blade.php:58`)
- Waiting Parts helper copy on the lifecycle panel (`repair-order-lifecycle-panel.blade.php:95`)
- Ready Pickup closeout-blocking warning on the financial rail (`financial-rail.blade.php:368`)

Those conditions are always false. The Ready Pickup closeout warning is therefore hidden even when `closeoutBlockingReason` is set. This is the same class of type mismatch as DEF-41. `->is(...)` or `status->value` is the working comparison. `RepairOrderOrientationEngine` already uses `status->enum()`, so those orientation labels still match system slugs (`RepairOrderOrientationEngine.php:85-114`).

### DEF-68 Legacy import maps unmapped statuses to Closed without closeout

`LegacyArkSmsValueMapper::mapRepairOrderStatus` returns `RepairOrderStatus::Closed` when the legacy status is empty or absent from `config('legacy-arksms-import.status_map')` (`:155-167`). The importer then persists that slug (`LegacyArkSmsImporter.php:264-288`). That write does not run `RepairOrderLifecycleTransition`, closeout authority, invoice, or posting. A later status project must not treat imported Closed rows as verified commercial close.

### DEF-69 Shop-floor open query omits custom statuses

`ShopFloorWorkProjection::openStatusSlugs` lists system enum cases that are not terminal (`:352-360`). Custom non-terminal slugs are not queried. Station/shop-floor surfaces can therefore hide custom open ROs even when the advisor board still shows them. This is another custom-slug dropout beside DEF-43 through DEF-45.

### DEF-70 Status-catalog backfill rewrites slugs without lifecycle authority

`BackfillRepairOrderStatusCatalogCommand` `forceFill`s status (`:81`) and maps `ready_for_work` → `approved` (`:25`). It is not scheduled. If run, it bypasses catalog gates, events from `move()`, and closeout. Architecture migration must not reuse this command as the four-state writer.

### DEF-71 Technician finding notes can request Draft → Estimate without the catalog role

Mobile concern notes require `canRecordFinding`, which is `InspectionCaptureLinks::canRecord` (`MobileConcernNoteStoreController.php:25-26`, `MobileStaffAccess.php:95-97`). That allows manage **or** lifecycle (`InspectionCaptureLinks.php:31-41`). `StoreRepairOrderConcernNoteLine` writes the note first, then moves a Draft RO to Estimate through `lifecycle->move` with the actor (`:36-52`). Default `draft → estimate` roles are admin and advisor (`RepairOrderStatusCatalogDefaults.php:192`). A default technician can therefore pass the finding HTTP gate, persist the note, and then receive a 422 from `move()` (`RepairOrderLifecycleTransition.php:256-267`) because the technician lacks the catalog role. This is a gate mismatch and a partial-write hazard, not a silent Draft→Estimate bypass.

## Not claimed

- No live DB audit of invalid status values.
- No performance measurement of board projection.
- No proof that production host currently serves `800d0e79` beyond Stancl PR #558 documentation.
