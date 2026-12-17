# Status dependency matrix

Core `4e41b9f8`. Paths are repository-relative. “Write” means the code stores the field. “Read” means behavior branches on it.

## Repair order `status`

| Concern | Source |
| --- | --- |
| Representation | `repair_orders.status` default `draft` (`2026_05_31_210820_create_repair_orders_table.php:15`); catalog tables `ro_statuses*` |
| Cast / fallback | `RepairOrderStatusCast.php:11-14`; `RepairOrderStatus::fromSlug` Draft fallback `:22-26` |
| Labels / lanes | `RepairOrderStatusCatalogDefaults.php:132-147` |
| Transitions | `RepairOrderStatusCatalog.php:329-374`; defaults `:191-234` |
| Who may move | Catalog transition roles; desktop route `permission:repair_orders.manage\|repair_orders.lifecycle` (`routes/web.php:1688-1690`); mobile `MobileStaffAccess::canChangeRepairOrderLifecycle` requires `repair_orders.manage` (`MobileStaffAccess.php:121-130`) |
| Central writer | `RepairOrderLifecycleTransition::move` `:239-379` |
| Direct writer | `RetreatRepairOrderAfterAuthorizationRevocationAction.php:45`; also import unmapped Closed (`LegacyArkSmsValueMapper.php:164`) and backfill `forceFill` (`BackfillRepairOrderStatusCatalogCommand.php:81`) |
| Create writers | `RepairOrderDraftStoreController.php:41-48`; `AdvisorIntakeService.php:75-81`; `MoveRepairOrderConcernToNewRepairOrderAction.php:50` |
| Auto writers | `StoreRepairOrderLine.php:128-129`; `MarkEstimateAwaitingCustomerApprovalAction.php:58-82`; `AdvanceRepairOrderAfterCustomerAuthorizationAction.php:47-67` |
| Manual vs derived | Manual except the auto writers above |
| Financial | Close variants and posting in `move()` `:281-346`; `RepairOrderCloseoutAuthority.php` (Financial namespace) `:21-61`; `RepairOrderPosting.php:21-84`. Ready Pickup also `applyClose` `:317-319`. Select-cache close check omits variant `:68-69`. Paid `postWhenReady` can no-op `:333-335`. |
| Customer visibility | Hub `status_detail` `RepairPortalHubProjection.php:78`; customer-facing estimate status is concern-derived `CustomerFacingEstimateStatus.php:11-19` |
| Reporting | `OperationalReportDateScope.php:93-154`; waiting-approval queues `OperationalReportController.php:80`, `OperationalIntelligence.php:46`, `ShopBehaviorPulse.php:22`, `AdvisorQueuePressure.php:31`. Waiting-parts `===` bug `OperationalIntelligence.php:322`, `AdvisorQueuePressure.php:33`. Scoreboard `status->enum()` `ShopOperatingScoreboard.php:258`. |
| Technician | Assignment gate `:109-116`; technician board slugs in `RepairOrderStatusCatalogDefaults.php:96-126`; Today lens `TodayOperationalComposer.php` |
| Notifications | Send paths record `EstimateSent`; status change is not itself a customer notification |
| Audit | `OperationalEventName::RepairOrderLifecycleChanged` in `move()` `:348-358` and retreat `:48-56` |

### Per-status control summary

| Slug | Controls | Does not control |
| --- | --- | --- |
| `draft` | Create/empty visit; first-line auto-advance; send may jump to Waiting Approval | Customer-visible concern content (Draft concerns hidden) |
| `estimate` | Building estimate; send may move to Waiting Approval | Portal gate |
| `waiting_approval` | Board lane; waiting-approval reports; send toast | Authorization eligibility |
| `approved` | Past-approval membership for later authorization advance; board WIP | Customer authorization record |
| `waiting_parts` | Board Waiting Parts; technician board | Part procurement truth |
| `ready_for_work` | Parts-block target; hidden from menus | Board column (maps to WIP) |
| `in_progress` | Assignment + mileage in; technician “My Bay” | Timer / production complete |
| `quality_check` | Finished-status authorization; mileage out | QC pass record (no separate QC enum found) |
| `completed` | Close source; operational outstanding acknowledgment on some finished moves | Invoice issued |
| `invoiced` | Hidden menu; close source | Invoice status enum |
| `ready_pickup` | Auto invoice attempt; pickup board; close source; stamps `closed_at` | Payment; sales posting |
| `closed` | Terminal freeze; AR collection rule; metrics via variant; paid `postWhenReady` | Zero balance, except Paid variant; Lost AR collection |

## Close variant `close_variant_key`

| | |
| --- | --- |
| Write | `RepairOrderLifecycleTransition::move` when target is `closed` `:281-296` |
| Read | Closeout authority, posting, lost metrics `closeCountsInSalesMetrics()` `RepairOrder.php:330-338`, AR `allowsAccountsReceivableCollection()` |
| Lost reasons | `RepairOrderLostReason` required by lifecycle controllers |

## Concern `disposition`

| | |
| --- | --- |
| Representation | `repair_order_concerns.disposition` default `draft` |
| Create | `RepairOrderConcernStoreController.php:91-95` |
| Worksheet/mobile update | `UpdateConcernDispositionAction.php:33-82` — I0 skipped; event `new_disposition`; production reset on Deferred/Declined |
| Portal / staff Record-approval | `RecordCustomerAuthorizationAction.php:108-132` — I0 before Approved; disposition-only write; no disposition event; no production reset |
| Staff Record-approval map | `RepairOrderAuthorizationStoreController.php:153-173` — later Recommended concerns ignored if any concern is already Approved |
| Revoke | `RevokeCustomerAuthorizationAction.php:102-104` — disposition only |
| Other writes | Concern create Draft; Testing Package Recommended (`AuthorizeTestingPackageAction.php:47-54`) |
| Customer visibility | `visibleToCustomer()` excludes Draft only |
| Totals | `countsTowardEstimateTotal()` |
| Production path | `tracksProductionPath()` true for Draft/Recommended/Approved |
| Flag hours | Approved only; attributed to RO `assigned_technician_id` |
| Retreat | After worksheet disposition change, or Record-approval with no remaining approved work |
| Coverage fallback | No scope and no disposition event → every labor/part on Approved concern is covered (`WorkCompletionAuthorization.php:706-711`) |
| Timeline | Worksheet timeline uses `new_disposition`; unified mapper reads `disposition` |

## Concern `production_status`

| | |
| --- | --- |
| Default | `pending` |
| Manual | `RepairOrderConcernProductionStatusController`, `MobileConcernProductionStatusController` → `UpdateConcernProductionStatusAction` |
| Derived | `ScopeProductionStatusFromPartsSync` from `PartProcurementTransition` only |
| Completion gate | Completing a concern checks `WorkCompletionAuthorization::completionBlockedReason` (`UpdateConcernProductionStatusAction.php:40-47`) |
| Flag attribution | `RecognizeConcernFlagProductionAction.php:64-66`, `:112-119` |
| RO lifecycle | Does not automatically move RO status |

## Repair Action `status`

| | |
| --- | --- |
| Default | `pending` |
| Writer | `UpdateRepairActionCommunicationAction` via manage route |
| Complete | No `WorkCompletionAuthorization` check |
| Destroy | Nulls line `repair_order_work_group_id`; lines remain |
| Duplicates | RO waiting approval, concern production, parts waiting |
| Board | Not a Shop Board column source. Board uses RO status lane. |
| Mobile work list | Repair Action `owner_user_id` (`MobileWorkProjection.php:60-66`) |

## Part procurement state

| | |
| --- | --- |
| Representation | Part line procurement fields / `PartProcurementState` |
| RO Waiting Parts | Not auto-written from procurement |
| Concern Waiting Parts | Derived by `ScopeProductionStatusFromPartsSync` after procurement PATCH only |
| Line create/update | Can write `procurement_state` without concern sync. Customer-supplied posture can jump to Received / AwaitingCustomer without the procurement graph |
| Line delete | `DestroyRepairOrderLine` does not resync concern production |
| Parts pressure | `RepairOrder::partsPressure()` derived; does not write RO status or board column |
| Ready for Work | Blocked while Approved parts unresolved |
| In Progress | Not blocked by unresolved parts |
| Who may PATCH | `repair_orders.manage` (`routes/web.php:2084-2086`); default technicians cannot |

## Estimate tokens and portal access

| Object | Writers | Readers | Gate |
| --- | --- | --- | --- |
| Estimate token | `CreateOrReuseEstimateAccessTokenAction` from send, email, portal-link copy, **and** login vehicle/home Review estimate | `ResolveEstimateAccessTokenAction`, show/pdf/authorize/deposit | Token usable; null expiry unless caller passes days; main I0 readiness on create and live page. Login mint can 422 the page. No staff revoke writer found. Resend leaves prior tokens usable. |
| Repair hub access | `CreateOrReuseRepairOrderPortalAccessAction` from inspection print, advertisement / `prepareForCustomer` | `RepairPortalShowController`, hub inspection | Active public code; **no** I0 re-check in hub controller. `revokeAndReplace` has no staff route found. |
| Inspection token | inspection portal-link controller / inspection send, after `GuardInspectionCustomerPublication` | inspection portal show | Token usable. Show does not re-check publication. No Core revoke writer found. |
| Portal login session | customer challenge; staff `portal-session` | home, vehicle, documents, inspection | Ownership. Draft visit summaries. Review estimate mint. Vehicle PDFs by `generated_at`. |
| Short link | `CreatePortalShortLinkAction` | `/go/{code}` redirect | Unexpired destination. No presentation check. |
| Document `customer_visible` | `SetDocumentVisibilityAction` | customer document lists | Default false; file share, not estimate release |
| Evidence visibility | `RepairOrderEvidenceVisibilityController` | customer evidence projection | Shared evidence only |

## Invoice / payment / posting

| Field | Write | Read |
| --- | --- | --- |
| Invoice document issued | Ready Pickup attempt; explicit invoice actions; close refresh | Closeout, posting, AR |
| `posted_at` | `RepairOrderPosting::applyPost` from explicit post or paid-close `postWhenReady` | Already-posted block; sales `posted_at` window |
| `posted_to_receivables_at` | `PostRepairOrderToReceivablesAction` on on-account close | On-account close success |
| Ledger / balance | Payment, deposit, refund actions. No invoice-void writer found. | Closeout, posting, payment status projection. Voided status is read if present. |
| `closed_at` | `RepairOrderOperationalDates::applyClose` on Ready Pickup or any terminal slug | `closedBetween` via `closedAtSql` |

## Shop Board columns

| | |
| --- | --- |
| Columns | Active `job_board_lanes` (`JobBoardLaneCatalog.php:45-58`) |
| Card placement | Status `advisor_lane_key`; hide terminal/inactive/hidden-from-board |
| Writers | None on the home board. Queue chips PATCH lifecycle |
| Tech filter | First owned Repair Action, then RO assignee (`JobBoardListPageBuilder.php:329-339`) |
| Technician My Bay | Repair Action owner for In Progress (`WorkboardLens.php:150`) |
| Catalog sync | `app/Ark/Operations/Workboard/JobBoardLaneCatalogDefaults.php` `sync` rewrites system lane active/name/sort |

## Appointment / inspection / clock

These statuses are real and operational, but they are not RO lifecycle slugs. Appointment Arrived does not persist RO In Progress. Intake linking sets `repair_order_id` only. Inspection ratings do not persist RO Completed. Clock Open does not persist concern In Progress.

## Competing writers

1. `RepairOrderLifecycleTransition::move` — intended authority.
2. `RetreatRepairOrderAfterAuthorizationRevocationAction` — direct status write, including disposition and artisan callers.
3. Create controllers — initial Draft, acceptable if later moves go through authority.
4. Repair Action status dropdown — operational, not RO lifecycle, but advisors can make it contradict production.
5. Portal authorization advance uses `actor = null` and therefore skips catalog role checks. That is customer-path, not a second staff writer.
6. Concern disposition has three staff/customer writers: worksheet action, Record-approval action, revoke action. Testing Package and create write disposition without those actions.

## Catalog configuration writers

`RepairOrderStatusCatalogSettingsController` → `RepairOrderStatusCatalogUpdater` (`settings.manage`). Can rename statuses, toggle board flags, add custom statuses (including terminal), add transitions, change transition roles. Does not archive statuses (`active` is create-only). Custom from-status cannot close (`RepairOrderStatusCatalog.php:343-347`). `JobBoardLaneSettingsController` → lane name/color/order/active. `repair-orders:sync-status-catalog` rewrites system lane name, sort, and active through `app/Ark/Operations/Workboard/JobBoardLaneCatalogDefaults.php` `sync`.

## SaaS overlay

Stancl pin does not replace Core lifecycle classes; it consumes them through `vendor/ark/core`. Overlay differences that matter: communications send transport, hosted mail, payments. Workflow authority remains Core. Pin `800d0e79` lacks I0 readiness on token create and live estimate pages.
