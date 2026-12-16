# Authorization and estimate release

## Current authorization unit

Concern disposition Recommended is the pending customer decision. Portal `canAuthorize` is true when the RO is not terminal and at least one Recommended concern exists (`PortalEstimateAuthorization.php:33-48`). Waiting Approval is irrelevant. A logged-in vehicle page mints that same authorize-capable token when the customer-facing label is `Awaiting your approval` (`CustomerVehicleDetailProjection.php:136-144`). Authorize POST then covers whatever Recommended concerns are pending now, including work added after the original link.

Staff Record-approval (`RepairOrderAuthorizationStoreController`) also calls `RecordCustomerAuthorizationAction`. That path checks `assertConcernReadyForAuthorization` before Approved. Worksheet and mobile disposition use `UpdateConcernDispositionAction` and skip that I0 check (DEF-49). After any concern is already Approved, staff Record-approval does not promote later Recommended concerns (`:153-161`). Additional-work staff authorization is therefore the worksheet disposition path today.

Portal and staff Record-approval write concern disposition without `ConcernDispositionChanged` and without production reset. Coverage fallback can treat an Approved concern with no scope and no disposition event as fully covered (DEF-50).

Testing Package records staff `WorkAuthorization` Authorized while the concern stays Recommended. That permission is diagnosis bay work, not customer Approved.

After authorization, `AdvanceRepairOrderAfterCustomerAuthorizationAction` moves toward Approved / Ready for Work only if the RO is not already past approval. WIP ROs stay in WIP when additional work is later approved. That part already matches owner intent.

If the last approved invoiceable work is removed, retreat writes Waiting Approval directly and can pull an In Progress RO backward.

## Edit after presentation or approval

`approvedWorkAwaitingApproval` lists lines added or raised after customer approval. Those amounts require a new authorization. Previous approval events remain. Living snapshot shows current lines.

Risk: if an approved concern’s price is edited before the customer re-approves, the living page can show the new price while historical approval still records the old amount. I0 and approved-scope work authorization exist to stop performing/invoicing unauthorized increases. The portal must present the previously authorized amount as still authorized and the increase as pending. Do not treat the new total as already approved.

## Proposed release model

Do **not** add a Publish button unless owner decision D-06 chooses it. Prefer a release action that can be the same motion as moving to Waiting Approval **for the first estimate**, and a concern-level present action for additional work. Existing document and evidence “Show to Customer” toggles must not be reused as estimate release; they share files, not concern pricing.

### Release object

Release at **presented concern / work package**, not the whole RO, not each line, not the token alone.

Persist, for each concern:

- `presented_at` / `presented_by` / `presentation_revision` (or a presentation row)
- customer visibility requires disposition ≠ Draft **and** presentation exists (or disposition already Approved/Declined/Deferred from a prior presentation)

Draft remains unpresented. Recommended + unpresented = internal recommendation. Recommended + presented = customer can see and authorize.

### First estimate

Default workflow:

1. RO in Estimates. Concerns Draft or unpresented Recommended.
2. Advisor finishes pricing. I0 readiness must pass for presented lines.
3. **Request approval** (candidate name): present eligible Recommended concerns, mint or reuse token, optionally send SMS/email.
4. If primary state is Estimates, move secondary/board to Waiting Approval. Delivery failure still leaves work presented and available; toast distinguishes send vs availability.
5. Customer or staff authorization of presented work. Authorized work may proceed independently of later recommendations.

Copying a link is a release if the owner wants copy-link to mean “I am giving the customer this estimate.” Recommended: copy-link presents the same eligible work as Request approval, so availability and release cannot diverge. Owner decision D-07.

### Additional recommendation during WIP

Brake job authorized. RO in WIP. Technician finds axle seal.

1. Advisor adds a new concern. It starts Draft (current create). Pricing happens internally.
2. Advisor marks it Recommended. Still unpresented. Customer hub/token must **not** show it.
3. Advisor presents that concern. Customer can approve/decline/defer it.
4. RO stays WIP. Approved brakes continue.
5. Previously authorized scope, amounts, deposits, and approval history stay intact.

If the customer already has a living token, the token remains valid, but the snapshot filters unpresented concerns.

### SMS / email

Send is notification. Release is presentation. Order:

1. I0 readiness for work being presented.
2. Present concerns.
3. Mint token.
4. Attempt delivery.
5. Record EstimateSent on success.
6. If Estimates, set Waiting Approval label/column.
7. If WIP, do not change primary state.

If delivery fails after present+token, customer availability exists if the customer already had the prior URL; a new URL exists in the failed-send response only if the action returns it to staff. Do not mark viewed.

### Waiting Approval as release?

Waiting Approval can be the **Estimates-stage name** for “presented and awaiting decision.” It cannot be the only release mechanism, because WIP additional work must release without returning to Estimates. Owner decision D-05.

### Failed delivery vs viewed

Keep first-open as view. Surface send failure on the RO. Waiting Approval may still be set if release succeeded, with a delivery-failed chip. Alternative: Waiting Approval only after successful send. Recommended: release and Waiting Approval follow presentation, not carrier success. Owner decision D-12.

## Authorization concurrency

Scenario 27: advisor edits while customer authorizes.

- Authorization must snapshot the presented revision. If the revision changed, reject authorization and reload.
- Current code authorizes current concern lines, not a frozen presentation revision. That is a defect for living estimates.
- Estimate version / concurrency already exists on RO mutations (`RepairOrderConcurrency` on lifecycle). Portal authorize does not use that staff concurrency token. Recommend a presented-revision check.
- Worksheet Approved of unresolved I0 work must fail the same way Record-approval fails. Desktop line create must write readiness columns so null bases cannot grandfather a later Approved write.

## Previously authorized work

Never rewrite ApprovalEvent amounts to match later edits. New approval is a new event. Declined additional work stays declined and visible as history if it was presented.
