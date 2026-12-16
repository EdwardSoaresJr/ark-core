# Authorization and estimate release

## Current authorization unit

Concern disposition Recommended is the pending customer decision. Portal `canAuthorize` is true when the RO is not terminal and at least one Recommended concern exists (`PortalEstimateAuthorization.php:33-48`). Waiting Approval is irrelevant. A logged-in vehicle page mints that same authorize-capable token when the customer-facing label is `Awaiting your approval` (`CustomerVehicleDetailProjection.php:136-144`). Authorize POST then covers whatever Recommended concerns are pending now, including work added after the original link.

`PortalEstimateAuthorization::presentedConcerns()` currently returns concerns whose disposition is `visibleToCustomer()` and Recommended or Approved (`:121-133`). That method is not intentional presentation authority. I-A must not reuse that name as the presentation gate.

Staff Record-approval (`RepairOrderAuthorizationStoreController`) also calls `RecordCustomerAuthorizationAction`. That path checks `assertConcernReadyForAuthorization` before Approved and checks a pending-changes fingerprint for later approved-scope increases (`:54-60`). Worksheet and mobile disposition use `UpdateConcernDispositionAction` and skip that I0 check (DEF-49). After any concern is already Approved, staff Record-approval does not promote later Recommended concerns (`:153-161`). Additional-work staff authorization is therefore the worksheet disposition path today.

Portal and staff Record-approval write concern disposition without `ConcernDispositionChanged` and without production reset. Coverage fallback can treat an Approved concern with no scope and no disposition event as fully covered (DEF-50).

Portal authorize currently:

- posts concern IDs and dispositions only (`PortalEstimateAuthorizeController.php:66-88`)
- authorizes live Recommended IDs
- records live approved totals after submit (`RecordCustomerAuthorizationAction.php:167-173`)
- stores `estimate_snapshot_reference` as the estimate document row id (`:175-187`)
- does not use `RepairOrderConcurrency`

Testing Package records staff `WorkAuthorization` Authorized while the concern stays Recommended. That permission is diagnosis bay work, not customer Approved.

After authorization, `AdvanceRepairOrderAfterCustomerAuthorizationAction` moves toward Approved / Ready for Work only if the RO is not already past approval. That current advance is not the recommended four-state default. Recommended: authorization records Work approved; Start Work or production start is Work underway (D-16). WIP ROs stay in WIP when additional work is later approved. Portal authorize passes a null actor into that advance. Staff authorization must keep a real actor.

If the last approved invoiceable work is removed, retreat writes Waiting Approval directly and can pull an In Progress RO backward.

## Edit after presentation or approval

`approvedWorkAwaitingApproval` lists lines added or raised after customer approval. Those amounts require a new authorization. Previous approval events remain. Living snapshot shows current lines.

Risk: if an approved concern’s price is edited before the customer re-approves, the living page can show the new price while historical approval still records the old amount. I0 and approved-scope work authorization exist to stop performing/invoicing unauthorized increases. The portal must present the previously authorized amount as still authorized and the increase as pending. Do not treat the new total as already approved.

`RecordApprovedWorkScopeAction` already stores labor and part `quantity`, `unit_price_cents`, `standing_discount_cents`, `shop_fee_cents`, `tax_cents`, and `total_cents` (`:37-47`). I-A authorization snapshots must be at least that complete, and must also cover fee, sublet, package, concern totals, and document totals the customer reviewed.

## Proposed release model

Do **not** add a Publish button. Owner decision D-06 is established: no Publish control. Deliberate presentation of eligible concern scope is the customer-release boundary. Initial Request Approval may place an Estimates-stage RO in Waiting Approval as a consequence of presentation. Additional recommendations during WIP remain on the WIP RO and require their own presentation. Token or hub existence is not proof that all Recommended work was presented. An existing customer URL is not presentation. Existing document and evidence “Show to Customer” toggles must not be reused as estimate release; they share files, not concern pricing.

Slice I-A persists the complete presented commercial revision and enforces it on every customer doorway. Slice R later owns Estimates-workspace presentation UX. I-A confidentiality must not wait for Slice R.

Keep staff preparation, staff preview, intentional presentation, communication delivery, customer viewing, and customer authorization distinct.

### Release object

Release at **presented concern / work package**, not the whole RO, not each line, not the token alone.

Persist one immutable presented revision containing the complete customer-visible commercial snapshot defined in [FIRST_INTEGRITY_PR.md](FIRST_INTEGRITY_PR.md):

- revision identity, timestamp, actor, and content fingerprint
- concern identity and customer-facing descriptions, recommendations, and narratives
- included line identities and types, including parts, labor, fees, sublet, and package
- customer-visible notes
- quantities, labor hours, unit selling prices, line subtotals
- discounts, shop fees, tax stamp and calculated tax, concern totals, document discounts, fees, taxes, and totals
- currency and rounding from existing financial authorities

Customer visibility requires disposition ≠ Draft **and** a verified presentation revision, or previously authorized / previously decided history.

Draft remains unpresented. Recommended + unpresented = internal recommendation. Recommended + presented = customer can see and authorize that presented revision. Modified presented work stays at the last presented revision until re-presented. Ambiguous historical Recommended scope stays hidden until staff re-present. Staff-recorded Declined/Deferred that was never presented stays hidden.

I-A owns this persistence because a hide rule cannot distinguish newly added or modified unpresented work from verified presented scope without it. Send, view, token, and hub records cannot reconstruct that revision.

### First estimate

Default workflow:

1. RO in Estimates. Concerns Draft or unpresented Recommended.
2. Advisor finishes pricing. I0 readiness must pass for presented lines. Totals come from `EstimateTotalsCalculator`.
3. **Request approval** (candidate name): present eligible Recommended concerns, persist the commercial revision, mint or reuse token, optionally send SMS/email.
4. Delivery failure still leaves work presented and available; toast distinguishes send vs availability.
5. Customer or staff authorization of the presented revision. Authorization records the presented authorized snapshot. If the availability condition is met and work can begin, production projection Ready for Work without a separate Start Work click. In Progress only after Start Work or other commencement evidence. Future appointments stay scheduled.

A copied customer link must never bypass presentation. If copy returns a customer-usable URL, it must first present the same eligible work as Request Approval, after I0 readiness. Send must present before delivery. Email attachments and queued delivery use the presented revision. Staff-only estimate preview currently does not mint a token and must stay that way. Inspection and payment staff previews currently mint hour-long customer-usable tokens; those preview paths must stop minting. Opening customer display must not present unfinished work. Owner decision D-07.

### Additional recommendation during WIP

Brake job authorized. RO in WIP. Technician finds axle seal.

1. Advisor adds a new concern. It starts Draft (current create). Pricing happens internally.
2. Advisor marks it Recommended. Still unpresented. Customer hub/token/display/email must **not** show it.
3. Advisor presents that concern as a new revision.
4. RO stays Work in Progress. Production column stays In Progress. Approved brakes continue.
5. Previously authorized scope, amounts, deposits, and approval history stay intact.

If the customer already has a living token, the token remains valid, but the snapshot filters unpresented concerns and unpresented revisions.

### SMS / email / schedule

Send is notification. Release is presentation. Order:

1. I0 readiness for work being presented.
2. Present the commercial revision.
3. Mint token.
4. Attempt delivery, or schedule delivery against that same revision.
5. Record EstimateSent on success.
6. If Estimates, awaiting approval follows presentation. Do not create a production Waiting Approval column.
7. If WIP, do not change primary state or production column merely because additional work was presented.

If delivery fails after present+token, customer availability exists if the customer already had the prior URL. Do not mark viewed. Queued or retried delivery must not attach later living work.

### Waiting Approval as release?

Waiting Approval can be the Estimates-workspace name for “presented and awaiting decision.” It is not a default production column, not the portal gate, and not the only release mechanism. WIP additional work releases without returning to Estimates. Existing customer links must not expose subsequently added unpresented recommendations. Owner decision D-05.

### Failed delivery vs viewed

Keep first-open as view. Surface send failure on the RO. Waiting Approval may still be set if release succeeded, with a delivery-failed chip. Recommended: release and Waiting Approval follow presentation, not carrier success. Owner decision D-12.

## Authorization concurrency

Scenario 27: advisor edits while customer authorizes.

- Authorization must reference the presented revision identity and fingerprint. If that revision is stale, superseded, missing, or no longer eligible, reject authorization and reload.
- Do not rely on `estimate_version` alone. Tax-profile selection can change tax and totals without incrementing that version.
- Current code authorizes current concern lines and live totals, not a frozen presentation revision. I-A must reject a stale commercial revision and record the presented authorized snapshot.
- Use `RepairOrderConcurrency` row locking. Portal authorize currently does not post `opened_estimate_version`. Missing revision information must not bypass the boundary.
- Partial approval uses existing concern dispositions and presented cents. Previously authorized amounts stay immutable.
- Replay of the same presented decision is idempotent. Concurrent authorize and re-present, or authorize and revoke, fail closed.
- A change to tax, discount, fee, quantity, labor, package allocation, customer-facing narrative, or document total cannot silently change the amount being authorized.
- Noncommercial edits listed in the I-A contract do not invalidate a revision.
- Worksheet Approved of unresolved I0 work must fail the same way Record-approval fails. Desktop line create must write readiness columns so null bases cannot grandfather a later Approved write.

## Previously authorized work

Never rewrite ApprovalEvent amounts to match later edits. New approval is a new event. Declined additional work stays declined and visible as history if it was presented. Unanswered recommendations are not rewritten to Declined or Deferred in order to close. New recommendations added after a link was minted are not previously presented. Ambiguous historical Recommended work is not previously presented. Preserve valid historical approvals and `ApprovedWorkScope`. Do not fabricate presentation history.

Re-presentation after cutover keeps previous approvals and lets the existing valid customer link show the newly presented revision. Re-presentation is not a send.

Legacy classification and in-flight recovery: [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md).
