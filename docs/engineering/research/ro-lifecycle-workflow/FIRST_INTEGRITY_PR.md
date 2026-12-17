# First integrity remediation PR — Slice I-A

This is the bounded I-A implementation contract after independent audit CONDITIONAL PASS of `92b123cb`. This architecture session does not implement it.

The first bounded PR is **customer confidentiality, complete commercial presentation revision, authorization revision integrity, customer doorway permissions, I0 on every customer estimate doorway, intentional presentation, and token / hub revocation**.

Living customer links currently expose whatever Recommended work exists now. A hide rule cannot keep that guarantee unless I-A stores the exact commercial revision the customer reviewed. **Complete durable presentation persistence therefore belongs in I-A.** Do not ship a knowingly incomplete confidentiality boundary while describing the issue as resolved.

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
| DEF-36 | Portal home/vehicle can 422 on unresolved I0 pricing | Availability |
| DEF-37 | Inspection publication gate bypassed on hub, login, and staff print QR | Inspection confidentiality |
| DEF-38 | Vehicle records can serve generated estimate PDFs without send or presentation | Confidentiality |
| DEF-39 | Staff invoice PDF open marks the invoice presented | Invoice present is not estimate presentation |
| Related | Short links, customer display, estimate email PDFs, mobile send-estimate, stored closed-RO estimate PDFs, staff inspection/payment preview tokens, and live authorize of later totals | Same presentation authority |

DEF-04 / D-21 is a hosted pin prerequisite, not a Core application change in this PR. Hosted shops must receive I0 before this PR’s customer-surface gates ship hosted. Isolated Core development may proceed without the pin.

Out of this PR: closeout, retreat, Ready Pickup, refunds, Lost unpaid invoice, reporting `closed_at`, custom terminals, Estimate→In Progress authorization, four-state UI, Estimates workspace, Kanban, reporting redesign, Issue #388, Canned Jobs, DEF-67 through DEF-71 except where a doorway test covers a shared I0 path.

## Current authorities

| Path | Current authority |
| --- | --- |
| Estimate token show / PDF / authorize | `PortalEstimateShowController`, `PortalEstimatePdfController`, `PortalEstimateAuthorizeController`, `ResolveEstimateAccessTokenAction`, `PortalEstimateAuthorization` |
| Token mint | `CreateOrReuseEstimateAccessTokenAction`, `RepairOrderEstimatePortalLinkController`, `CustomerVehicleDetailProjection` |
| Hub | `RepairPortalShowController`, `RepairPortalHubProjection`, `CreateOrReuseRepairOrderPortalAccessAction` |
| Login portal | `PortalHomeProjection`, `PortalVehicleShowController`, `CustomerVehicleDetailProjection` |
| Vehicle documents | `PortalVehicleDocumentController`, `PortalVehicleDocumentAccess` |
| Inspection share | `GuardInspectionCustomerPublication`, inspection token controllers |
| Inspection hub / login / print | `RepairPortalInspectionController`, `PortalVehicleInspectionController`, `RepairOrderInspectionPrintController`, `PortalInspectionPage::safeShare` |
| Customer display | `RepairOrderCustomerDisplayController`, `CustomerDisplayProjection` |
| Estimate email / PDF | `EstimateDocumentEmailDelivery`, `EstimateDocumentService::attachablePdfForRepairOrder` |
| Desktop send | `SendEstimateLinkController`, conversation send, `EstimateDocumentEmailDelivery` |
| Mobile send | `POST /api/mobile/repair-orders/{id}/send-estimate` → `SendEstimateLinkController` |
| Staff previews | estimate preview tokenless; inspection and payment previews mint hour tokens |
| Short links | `PortalShortLinkRedirectController`, `CreatePortalShortLinkAction` |
| Scheduled delivery | `ScheduleOutboundEstimateAction` creates intent only; jobs own later send |
| Totals | `EstimateTotalsCalculator`, `EstimateSnapshotBuilder`, `CustomerFacingDocumentBoundary`, `CustomerEstimateTotalsPresentation` |
| I0 | `BillableWorkReadiness` |
| Staff concurrency | `RepairOrderConcurrency` on staff mutations. Portal authorize does not use it. Tax-profile selection currently does not bump `estimate_version`. |
| Permissions | copy / preview / portal-session / customer-display require `repair_orders.manage`. Web SMS send requires `operations.access`. Mobile send-estimate currently has Sanctum only. Default technicians lack manage and operations.access. |

`PortalEstimateAuthorization::presentedConcerns()` currently means visible Recommended or Approved work (`PortalEstimateAuthorization.php:121-133`). That is not intentional presentation authority.

## Complete commercial presentation revision

I-A persists one immutable customer-visible commercial revision per presentation. Reuse `EstimateTotalsCalculator`, the RO `tax_profile` stamp, `EstimateSnapshotBuilder`, `CustomerFacingDocumentBoundary`, and `CustomerEstimateTotalsPresentation`. Do not introduce a competing estimate calculator.

The snapshot must preserve both the customer-visible representation and the commercial amounts necessary for authorization.

Include:

- Presentation revision identity, timestamp, and actor
- Canonical content fingerprint of the customer-visible commercial scope
- Concern identity and customer-facing descriptions
- Customer-visible recommendations and narratives (`summary`, `customer_states`, findings, recommendation text)
- Included line identities and types
- Parts, labor, fees, sublet, and package components
- Customer-visible notes
- Quantities, labor hours, and unit selling prices
- Line subtotals
- Discounts and their allocation (`standing_discount_cents` and document discount)
- Shop fees and their allocation (`shop_fee_cents` and document fees)
- Applicable tax jurisdictions, rates, components, and calculated amounts from the stamped `TaxProfile` plus calculated line and document tax
- Concern subtotals and totals
- Document-level discounts, fees, taxes, and totals
- Currency and rounding: USD minor units, `RoundingMode::HALF_UP`, two-decimal customer display (`EstimateTotalsCalculator::unitPriceCents`, `EstimateTotals::format`)

Do not store or expose internal costs, gross profit, markup, technician compensation, labor-rate authority, or private staff notes in the customer-facing snapshot. `CustomerFacingDocumentBoundary` remains the strip authority. Hours that customers actually see, including displayed labor quantity, belong in the snapshot. Hidden labor-authority keys do not.

`estimate_version` is not the revision identity. Tax-profile selection can change tax and totals without incrementing that version (`SelectTaxProfileOnRepairOrderAction.php:86-89`).

### Revision fingerprint

The fingerprint covers the complete customer-visible commercial scope and representation. A missing fingerprint or missing presented revision cannot authorize.

Commercial or customer-visible representation changes invalidate the revision:

- Concern identity, summary, customer-visible narrative, findings, or customer-visible notes
- Line add, remove, type, description, quantity, displayed hours, unit price, subtotal, discount, shop fee, tax, or total
- Package, fee, or sublet allocation
- Tax profile, rate, components, or calculated tax
- Document discount, fees, tax, or total
- Customer-visible party, vehicle, or document identity shown on the estimate

Noncommercial edits do not invalidate the revision:

- Internal notes, labor-authority keys, cost, markup, gross profit, technician compensation
- Procurement, production status, assignment, clock, promised time
- RO status slug, board lane, or workflow label
- Staff preview opens
- Communication delivery success or failure
- Customer view timestamps

If a later live worksheet differs from the presented fingerprint, customer doorways continue to show the last presented revision. Staff must re-present before the new revision is visible or authorizable.

## Authorization revision integrity

Authorization must:

- Reference an exact presented revision identity and fingerprint
- Validate that the revision is still the current eligible presented revision
- Reject stale, superseded, missing, or mismatched revisions
- Reject concern or line identities outside the presented scope
- Preserve previously authorized amounts
- Record the actual authorized commercial snapshot from the presented revision
- Handle partial approval with existing concern-level dispositions and existing allocation and rounding
- Reject replay of an already-decided presented revision except as an idempotent no-op of the same decision
- Fail closed if two authorizations or an authorization and a re-presentation race

Do not record later live totals as though the customer approved them. Current portal authorize records live `totalsForApprovedWork()` after submit (`RecordCustomerAuthorizationAction.php:167-173`). I-A must stop that.

Use `RepairOrderConcurrency` row locking where appropriate. Do not rely on `opened_estimate_version` alone. Missing revision information must not bypass the customer authorization boundary.

Partial approval authorizes only the presented concerns the customer Approved. Declined and Deferred concerns keep presented amounts as decision history. Penny reconciliation uses the presented line and document cents. The authorized `ApprovalEvent` amount is the presented authorized total, not a later recalculation.

Deposit after authorize uses the recorded presented authorized amount. It does not re-price from the living worksheet.

## Common presentation authority

Apply one presentation authority. Controllers must not invent independent visibility rules.

Every customer-facing estimate renderer asks that authority for:

- visible concerns and lines
- customer-visible representation
- commercial amounts
- whether authorize is allowed
- which presented revision is current

Staff-only preview may show unfinished work through the same staff preview path. It must not mint customer-usable authorization tokens or expose private costs, markup, compensation, or staff notes.

## Customer doorway and permission matrix

| Doorway | Current leak / gate | I-A rule | Capability |
| --- | --- | --- | --- |
| Estimate token HTML | Living snapshot | Presented revision or authorized history only | Customer token |
| Estimate token PDF | Living PDF | Same presented revision | Customer token |
| Authorize / deposit | Live Recommended IDs and live totals | Exact presented revision | Customer token |
| Repair hub | Living totals/concerns; skips I0 | Same presentation authority and I0 | Hub code |
| Authenticated home/vehicle | Review mint; Draft titles; 422 on I0 | Filter summaries, Review CTA, I0 hide | Portal session |
| Vehicle visit summaries | First concern title unfiltered | Presented, authorized, or non-Draft customer-safe visit text. Draft titles hidden | Portal session |
| Vehicle documents | Stored estimate PDFs without presentation | Serve presented-revision PDF only. Closed-RO stored estimate PDFs follow the same rule | Portal session |
| Short links | Redirect only | Destination filter | Public code |
| Inspection links and publication | Hub/login/print skip share gate | `GuardInspectionCustomerPublication` | Token, hub, session |
| Print and QR | Staff inspection print mints hub; login inspection print mints durable inspection token; PDF footer mints hub | Publication gate. Mint is not presentation | Staff view currently; I-A still filters the customer URL |
| Front-counter customer display | Living snapshot, staff `manage` | Customer-facing. Same presentation filter. Opening display does not present | `repair_orders.manage` to launch |
| Estimate email PDF generation and attachments | Living attachable PDF | PDF generated from the exact presented revision | Present then send |
| Desktop estimate send | Web SMS `operations.access`; email also `manage` | Present first. Equivalent presentation capability | `repair_orders.manage` for present/send |
| Mobile estimate send | Sanctum only | Same as desktop send | `repair_orders.manage` |
| Staff estimate preview | Tokenless living staff view | May show unfinished work. No customer token | `repair_orders.manage` |
| Staff inspection/payment preview | Hour-long customer-usable tokens | No customer-usable token | `repair_orders.manage` |
| Copy link | Mints without presentation | Present first or refuse | `repair_orders.manage` |
| Revoke | No staff writer | Staff revoke | `repair_orders.manage` |
| Re-present changed scope | None | Intentional re-presentation | `repair_orders.manage` |

Customer authorization remains a distinct token-authorized customer action. Portal authorize may keep a null actor. Staff HTTP must pass a real actor.

Default technicians must not present, send, copy, re-present, revoke, or launch customer display merely because they can authenticate to a mobile endpoint. Direct HTTP tests are required.

Current intended grants to reuse:

- Present, send, copy, re-present, revoke, customer-display launch, staff preview: `repair_orders.manage`
- Web SMS send currently uses `operations.access`. After I-A, send establishes presentation, so send requires presentation authority. `operations.access` alone is insufficient.
- Default technician: `view`, `lifecycle`, `production.access`. No presentation authority.

## Intentional presentation and delivery

Keep these distinct:

| Act | Meaning |
| --- | --- |
| Staff preparation | Draft or unpresented Recommended. Internal. |
| Staff preview | Staff-only unfinished view. Not a customer URL. |
| Intentional presentation | Request Approval or equivalent present / re-present. Creates the presented revision. |
| Communication delivery | SMS/email of an already presented revision. |
| Customer viewing | First open / `last_viewed_at`. Not presentation. |
| Customer authorization | Token-authorized decision of an exact presented revision. |

Request Approval or another explicitly identified customer-facing presentation action establishes the presented revision. Copy that returns a customer URL must present first.

Sending an estimate must establish the appropriate presentation revision before delivery. Email attachments must be generated from that exact presented revision. Queued or retried delivery (`ScheduleOutboundEstimateAction` and later jobs) must attach the presented revision stored at schedule/present time, not a later living estimate.

Delivery failure remains visible. Do not fabricate EstimateSent or viewed. Failed send after presentation leaves the revision presented and available on an existing valid URL.

Opening customer display must not silently publish unfinished work. If the current scope is unpresented, display shows only already presented or previously authorized scope, plus an intentional present action for staff who can present.

Do not introduce a separate generic Publish button.

## Legacy cutover and advisor recovery

Existing send, view, token, and hub records generally cannot prove the exact commercial revision previously presented. Do not manufacture that evidence.

Cutover policy:

- Preserve verified historical approvals and approved commercial scope from `ApprovalEvent` and `ApprovedWorkScope`
- Preserve legitimate contractual documents
- Hide ambiguous unapproved Recommended scope until intentional re-presentation
- Do not mass-revoke valid customer links
- Do not infer presentation from token, hub, send, or view existence

Before hosted rollout, produce a read-only impact inventory of affected open repair orders. Do not run that inventory against live shops in this architecture assignment.

I-A includes a minimal advisor recovery mechanism on the existing RO. It is not the Estimates workspace and not Issue #388.

Recovery must:

- Identify affected estimates requiring presentation review
- Explain why customer visibility requires review
- Open the existing RO directly
- Review current eligible scope and commercial totals
- Intentionally re-present the selected scope
- Preserve previous approvals
- Allow the existing valid customer link to work with the newly presented revision
- Distinguish re-presentation from sending another SMS or email

Do not require advisors to rebuild estimates. Do not automatically re-present every affected estimate. Do not automatically send communications during migration or recovery.

Final acceptance of the operational cutover remains with Edward and Molly before hosted release.

## Proposed changes

1. Add nullable presentation rows and complete presented-revision snapshots in the shop database.
2. Add a common presentation authority used by every customer doorway.
3. Classify open ROs. Write presentation rows only for previously authorized work and any later verified presentation. Do not treat send/view as verified revision evidence.
4. Hide ambiguous, new, and modified unpresented Recommended scope.
5. Apply I0 on every customer estimate surface. Unresolved pricing hides prices and authorization instead of 422ing home/vehicle.
6. Stop login Review-estimate minting unless filtered presented or previously authorized scope exists.
7. Copy-link, send, and customer display present first or refuse / show only already presented scope.
8. Staff estimate preview stays tokenless. Staff inspection and payment previews mint no customer-usable token.
9. Inspection customer URLs on hub, login, print, and durable print tokens use the share publication gate.
10. Vehicle and closed-RO stored estimate PDFs serve only a presented revision. Issued invoice PDFs keep existing issued/presented rules.
11. Staff revoke for estimate tokens, inspection tokens, and hub codes. Replacement mint requires presentation.
12. Authorize the presented revision only. Record the presented authorized snapshot.
13. Desktop and mobile present/send/copy/re-present/revoke enforce `repair_orders.manage`.
14. Add the RO recovery banner and present action.

Do not add a Publish button.

## Transaction and permission boundaries

- Staff HTTP passes the authenticated actor. Null-actor transitions stay unreachable from staff HTTP.
- Present, send, copy, re-present, revoke, preview, and customer-display launch stay `repair_orders.manage`. Lifecycle permission must not present, copy, send, or revoke.
- Portal authorize remains the customer token path. It must refuse unpresented, modified-unpresented, ambiguous, stale, missing, or out-of-scope revisions.
- Presentation, snapshot, fingerprint, and token mint commit together.
- Home/vehicle reads must not throw `ValidationException` to the customer.
- Presentation tables live in the tenant shop database. No central table keyed only by `repair_order_id`.

## Migration

- No live migration in this architecture assignment.
- I-A migration adds presentation, snapshot, fingerprint, classification, and revocation fields only.
- Later lifecycle, label, and commencement migrations stay in later slices.
- Dual-read. Missing presentation rows hide uncertain Recommended scope.
- Do not treat token, hub, send, or view existence as presentation.
- Do not keep ambiguous in-flight Recommended work visible.
- Do not mass-revoke open customer links.
- Hosted: old Core keeps serving unmigrated rows. I0 must be on the pin before hosted rollout.
- Read-only hosted impact inventory before hosted release.

## Remaining Slice R after I-A

Slice R does **not** own the confidentiality boundary. After I-A, Slice R owns:

- Estimates-workspace presentation queues and advisor UX
- Follow-up records for unanswered presented recommendations
- Notification after presentation, distinct from presentation itself
- Presentation reporting and approval-duration metrics
- Shop settings for presentation copy and follow-up, not the hide rule
- Later polish of staff re-present banners. I-A already provides the RO recovery action.

## Tests

Adversarial cases: 1–10, 2a–2e, 5, 6, 10a–10v, 21, 21a–21c, 26, 27, 29a–29d, 36a–36p.

SQLite and disposable MySQL doorway, authorize, revision, revoke, email, display, mobile permission, recovery, and concurrent presentation/edit tests. Do not point tests at a live shop. Include the expanded adversarial cases in [ADVERSARIAL_TEST_PLAN.md](ADVERSARIAL_TEST_PLAN.md).

Permission tests: technician with only lifecycle cannot copy, present, send, preview-mint, or revoke. Direct mobile send-estimate HTTP from a default technician is refused.

## Hosted compatibility

- Pin `800d0e79` lacks I0. Hosted customer-surface release waits for an I0 pin.
- Stancl pin moves only after Core merge and a pin PR.
- Dual-read: old hosted code ignores new presentation columns.
- Edward and Molly accept operational cutover before hosted release.

## Rollback

A rollback must not silently restore a known customer confidentiality vulnerability.

- Revert application code only if the previous revision still hides unpresented scope, or if an emergency customer-surface restriction is enabled first.
- Emergency restriction: customer estimate doorways show visit status, previously authorized history, and previously presented contractual documents only. Uncertain Recommended scope stays hidden. Prices for uncertain scope stay hidden.
- Preserve revocation records. Do not drop `revoked_at` or presentation rows in the first rollback.
- Nullable schema may remain.
- In-flight recovery after rollback still requires verified presented or previously authorized evidence. Ambiguous scope stays hidden until re-presented.
- Do not re-enable the living snapshot that exposes current Recommended work.

## Acceptance

- Every named doorway obeys the same presentation authority.
- Existing links do not expose newly added or modified unpresented work.
- Ambiguous historical Recommended scope stays hidden until staff re-present.
- Authorize rejects a stale, missing, or superseded commercial revision and records presented amounts.
- Tax, discount, fee, sublet, package, narrative, and document-total changes cannot silently change the amount being authorized.
- Email attachments and delayed delivery use the presented revision.
- Customer display does not publish unfinished work.
- Copy and send cannot mint or deliver an unpresented customer URL or PDF.
- Staff previews mint no customer-usable token.
- Staff can revoke a leaked token or hub code.
- Home/vehicle do not 422 on unresolved I0 pricing.
- Default technicians cannot present or send through desktop or mobile HTTP.
- Recovery identifies affected estimates and re-presents selected scope without auto-send.
- Rollback cannot silently restore the living leak.
- No four-state UI, Estimates workspace, or Shop Board change is required.
- Canned Jobs Phase 1b, SaaS onboarding, VizyPay, Business Planner, and the hosted pin are untouched.
