# Authorization and estimate release

## Current authorization unit

Concern disposition Recommended is the pending customer decision. Portal `canAuthorize` is true when the RO is not terminal and at least one Recommended concern exists (`PortalEstimateAuthorization.php:33-48`). Waiting Approval is irrelevant. A logged-in vehicle page mints that same authorize-capable token when the customer-facing label is `Awaiting your approval` (`CustomerVehicleDetailProjection.php:136-144`). Authorize POST then covers whatever Recommended concerns are pending now, including work added after the original link.

Staff Record-approval (`RepairOrderAuthorizationStoreController`) also calls `RecordCustomerAuthorizationAction`. That path checks `assertConcernReadyForAuthorization` before Approved. Worksheet and mobile disposition use `UpdateConcernDispositionAction` and skip that I0 check (DEF-49). After any concern is already Approved, staff Record-approval does not promote later Recommended concerns (`:153-161`). Additional-work staff authorization is therefore the worksheet disposition path today.

Portal and staff Record-approval write concern disposition without `ConcernDispositionChanged` and without production reset. Coverage fallback can treat an Approved concern with no scope and no disposition event as fully covered (DEF-50).

Testing Package records staff `WorkAuthorization` Authorized while the concern stays Recommended. That permission is diagnosis bay work, not customer Approved.

After authorization, `AdvanceRepairOrderAfterCustomerAuthorizationAction` moves toward Approved / Ready for Work only if the RO is not already past approval. That current advance is not the recommended four-state default. Recommended: authorization records Work approved; Start Work or production start is Work underway (D-16). WIP ROs stay in WIP when additional work is later approved. Portal authorize passes a null actor into that advance. Staff authorization must keep a real actor.

If the last approved invoiceable work is removed, retreat writes Waiting Approval directly and can pull an In Progress RO backward.

## Edit after presentation or approval

`approvedWorkAwaitingApproval` lists lines added or raised after customer approval. Those amounts require a new authorization. Previous approval events remain. Living snapshot shows current lines.

Risk: if an approved concern’s price is edited before the customer re-approves, the living page can show the new price while historical approval still records the old amount. I0 and approved-scope work authorization exist to stop performing/invoicing unauthorized increases. The portal must present the previously authorized amount as still authorized and the increase as pending. Do not treat the new total as already approved.

## Proposed release model

Do **not** add a Publish button. Owner decision D-06 is established: no Publish control. Deliberate presentation of eligible concern scope is the customer-release boundary. Initial Request Approval may place an Estimates-stage RO in Waiting Approval as a consequence of presentation. Additional recommendations during WIP remain on the WIP RO and require their own presentation. Token or hub existence is not proof that all Recommended work was presented. An existing customer URL is not presentation. Existing document and evidence “Show to Customer” toggles must not be reused as estimate release; they share files, not concern pricing.

Slice I-A persists the presented revision and enforces it on every customer doorway. Slice R later owns Estimates-workspace presentation UX. I-A confidentiality must not wait for Slice R.

### Release object

Release at **presented concern / work package**, not the whole RO, not each line, not the token alone.

Persist, for each concern:

- `presented_at` / `presented_by` / `presentation_revision` (or a presentation row)
- presented snapshot of concern identity, included lines, quantities, labor hours, and prices
- customer visibility requires disposition ≠ Draft **and** a verified presentation revision, or previously authorized / previously decided history after presentation

Draft remains unpresented. Recommended + unpresented = internal recommendation. Recommended + presented = customer can see and authorize that presented revision. Modified presented work stays at the last presented revision until re-presented. Ambiguous historical Recommended scope stays hidden until staff re-present. Staff-recorded Declined/Deferred that was never presented stays hidden.

I-A owns this persistence because a hide rule cannot distinguish newly added or modified unpresented work from verified presented scope without it.

### First estimate

Default workflow:

1. RO in Estimates. Concerns Draft or unpresented Recommended.
2. Advisor finishes pricing. I0 readiness must pass for presented lines.
3. **Request approval** (candidate name): present eligible Recommended concerns, mint or reuse token, optionally send SMS/email.
4. If primary state is Estimates, the Estimates workspace shows awaiting approval. Delivery failure still leaves work presented and available; toast distinguishes send vs availability.
5. Customer or staff authorization of presented work. Authorization records Work approved. If the availability condition is met and work can begin, production projection Ready for Work without a separate Start Work click. In Progress only after Start Work or other commencement evidence. Authorized work may proceed independently of later recommendations. Future appointments stay scheduled.

A copied customer link must never bypass presentation. If copy returns a customer-usable URL, it must first present the same eligible work as Request Approval, after I0 readiness. Staff-only estimate preview currently does not mint a token and must stay that way. Inspection and payment staff previews currently mint hour-long customer-usable tokens; those preview paths must stop minting. Owner decision D-07.

### Additional recommendation during WIP

Brake job authorized. RO in WIP. Technician finds axle seal.

1. Advisor adds a new concern. It starts Draft (current create). Pricing happens internally.
2. Advisor marks it Recommended. Still unpresented. Customer hub/token must **not** show it.
3. Advisor presents that concern. Customer can approve/decline/defer it.
4. RO stays Work in Progress. Production column stays In Progress. The additional recommendation appears in the Estimates workspace. Approved brakes continue.
5. Previously authorized scope, amounts, deposits, and approval history stay intact.

If the customer already has a living token, the token remains valid, but the snapshot filters unpresented concerns.

### SMS / email

Send is notification. Release is presentation. Order:

1. I0 readiness for work being presented.
2. Present concerns.
3. Mint token.
4. Attempt delivery.
5. Record EstimateSent on success.
6. If Estimates, set the Estimates workspace awaiting-approval queue. Do not create a production Waiting Approval column.
7. If WIP, do not change primary state or production column merely because additional work was presented.

If delivery fails after present+token, customer availability exists if the customer already had the prior URL; a new URL exists in the failed-send response only if the action returns it to staff. Do not mark viewed.

### Waiting Approval as release?

Waiting Approval can be the Estimates-workspace name for “presented and awaiting decision.” It is not a default production column, not the portal gate, and not the only release mechanism. WIP additional work releases without returning to Estimates. Existing customer links must not expose subsequently added unpresented recommendations. Owner decision D-05.

### Failed delivery vs viewed

Keep first-open as view. Surface send failure on the RO. Waiting Approval may still be set if release succeeded, with a delivery-failed chip. Alternative: Waiting Approval only after successful send. Recommended: release and Waiting Approval follow presentation, not carrier success. Owner decision D-12.

## Authorization concurrency

Scenario 27: advisor edits while customer authorizes.

- Authorization must snapshot the presented revision. If the revision changed, reject authorization and reload.
- Current code authorizes current concern lines, not a frozen presentation revision. That is a defect for living estimates. I-A must reject a stale presented revision.
- Estimate version / concurrency already exists on RO mutations (`RepairOrderConcurrency` on lifecycle). Portal authorize does not use that staff concurrency token. I-A requires a presented-revision check.
- Worksheet Approved of unresolved I0 work must fail the same way Record-approval fails. Desktop line create must write readiness columns so null bases cannot grandfather a later Approved write.

## Previously authorized work

Never rewrite ApprovalEvent amounts to match later edits. New approval is a new event. Declined additional work stays declined and visible as history if it was presented. Unanswered recommendations are not rewritten to Declined or Deferred in order to close. New recommendations added after a link was minted are not previously presented. Ambiguous historical Recommended work is not previously presented. Preserve valid historical approvals. Do not fabricate presentation history.

Legacy classification and in-flight recovery: [MIGRATION_STRATEGY.md](MIGRATION_STRATEGY.md).
