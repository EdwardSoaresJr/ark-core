# Confirmed existing defects

Ranked by severity. These are current-code findings on Core `4e41b9f8` unless noted. They are independent of whether Alternative C is approved.

## High

### DEF-01 Customer visibility is not an intentional release

Recommended concerns are customer-visible (`RepairOrderConcernDisposition::visibleToCustomer`). Estimate show/authorize do not check Waiting Approval. Portal-link copy mints a token without moving status (`RepairOrderEstimatePortalLinkController`). Unpublished in the owner sense is not enforced.

### DEF-02 Living links expose later recommendations

`PortalEstimateSnapshot` resolves the living document. New Recommended concerns appear on existing tokens and hub pages. Additional-work scenario 10 fails confidentiality.

### DEF-03 Repair hub skips I0 readiness and authorization gate

`RepairPortalShowController` renders living snapshot totals/concerns with only public-code resolution. No `BillableWorkReadiness` re-check. Hub is not the authorize POST, but it discloses estimate content. On main, token pages re-check I0; hub does not.

### DEF-04 Hosted pin/production lack I0

Pin `800d0e79` token create does not call `BillableWorkReadiness` (class absent). Documented production Core is that pin. Unresolved prices can reach customers on hosted shops until I0 is pinned and deployed.

### DEF-05 Custom terminal statuses skip closeout

`canTransitionSlug` applies close rules only when target is `closed`. Catalog updater allows custom `is_terminal`. `move()` still freezes documents for any terminal slug. A custom terminal can skip invoice/balance/paid/on-account rules.

## Medium-high

### DEF-06 Authorization retreat bypasses lifecycle authority

`RetreatRepairOrderAfterAuthorizationRevocationAction` writes `waiting_approval` directly. Skips catalog role checks, assignment/parts/mileage/closeout gates, and the normal move path. Can rewind In Progress.

### DEF-07 Estimate/Waiting Approval → In Progress without authorization

Default catalog allows technician/admin/advisor `estimate → in_progress` and `waiting_approval → in_progress`. `WorkCompletionAuthorization::lifecycleBlockedReason` applies only to quality_check, completed, invoiced, ready_pickup, closed. Bay work can start before customer authorization.

### DEF-08 Close via lifecycle PATCH does not require `repair_orders.closeout`

Route allows manage or lifecycle. Posting route requires closeout. Close is a commercial finalization. Latent for custom grants; advisor defaults include both capabilities.

## Medium

### DEF-09 `closedBetween` treats unfinished close as completed

`completedStatuses()` includes ReadyPickup, Invoiced, and Completed. `closedAtSql` falls back to `updated_at` for those statuses. Cycle-time and “closed” windows can include cars still in the shop.

### DEF-10 Ready Pickup auto-invoice failure is silent

`issueFinalInvoiceIfEligible` catches `RuntimeException` and logs. Status still becomes Ready Pickup. Later close blocks on missing invoice.

### DEF-11 Estimate tokens stay live; no staff unshare

Customer estimate tokens are created with null `expires_at` unless a caller passes `expiresInDays`. Send/copy do not. `revoked_at` is honored if set, but no staff estimate-token revoke action was found. Hub `revokeAndReplace` exists without a staff route. Documents/evidence share toggles do not revoke estimate URLs. Combined with DEF-01/02, a leaked estimate or hub URL stays live.

### DEF-12 Repair Action status duplicates production/parts/approval

Manual RA status can contradict concern production and procurement. Board and finance ignore it, but advisors can be misled.

### DEF-13 `default_estimate_state` unused on create

Setting persists; create paths always Draft. Shop configuration implies a start state that the application ignores.

### DEF-14 Unknown status slug falls back to Draft

`RepairOrderStatus::fromSlug` returns Draft. Custom slugs are handled by `RepairOrderWorkflowStatus`, but enum helpers that call `fromSlug` can misclassify unknown values as Draft.

### DEF-15 Desktop vs mobile lifecycle permission split

Technicians default to lifecycle without manage. Mobile blocks them. Desktop route allows lifecycle. Catalog still role-gates edges, including several technician In Progress moves.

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

## Not claimed

- No live DB audit of invalid status values.
- No performance measurement of board projection.
- No proof that production host currently serves `800d0e79` beyond Stancl PR #558 documentation.
