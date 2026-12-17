# Automation and events

## Existing writers and events

Central authority: `RepairOrderLifecycleTransition`. Events: `RepairOrderLifecycleChanged`, concern disposition/production, estimate sent/viewed, posted, part procurement event names.

No Eloquent observer or queued job was found that rewrites RO status. `OperationalEvent` listeners push/recommend; they do not move status. Parts sync updates concern production, not RO status, and only after a procurement PATCH. Clock does not update production. Portal/staff Record-approval writes disposition without `ConcernDispositionChanged`. Worksheet disposition records that event.

Automatic RO status today:

| Trigger | Result | Authority |
| --- | --- | --- |
| First estimate line, note, oil service, work template, deferred add, recommendation, RTE labor, PartsTech import, dealer quote | Draft → Estimate | lifecycle move (`StoreRepairOrderLine.php:128-129` and sibling writers). Finding notes write the note before that move; a technician actor can 422 after the note persists (DEF-71). |
| SMS/email estimate send from Draft/Estimate | Waiting Approval if allowed | `MarkEstimateAwaitingCustomerApprovalAction` after send |
| Customer/staff Record-approval with invoiceable approved work | Approved then Ready for Work if not past approval | `RecordCustomerAuthorizationAction` writes disposition without a disposition event, then `AdvanceRepairOrderAfterCustomerAuthorizationAction`. Portal authorize passes `actor = null`, which skips catalog role checks. |
| Worksheet/mobile concern Approved | Disposition, event, scope; no I0 concern check | `UpdateConcernDispositionAction`. Does not itself advance RO lifecycle except retreat when no approved invoiceable work remains. |
| Disposition change or authorization with no remaining approved work | Waiting Approval | **direct write** (`UpdateConcernDispositionAction.php:67-71`, `RetreatRepairOrderAfterAuthorizationRevocationAction.php:45`) |
| Artisan `ark:repair-orders:retreat-without-approved-work` | same retreat | same action (`RetreatRepairOrdersWithoutApprovedWorkCommand.php`) |
| Ready for pickup | stamp `closed_at`; attempt invoice issue | lifecycle `move` |
| Terminal close | final PDF; paid `postWhenReady`; on-account AR post | lifecycle `move` |
| Review request `close_paid` | Closed Paid if not terminal | `SendReviewRequestController.php:71-76` |

Solo-shop auto-assign and relaxed In Progress assignment are status-adjacent. They do not write RO status.

## Proposed automations

Each row is a recommendation, not current behavior. Distinguish deterministic board projections from automatic lifecycle transitions. Ready for Work and Waiting Parts reflect established authorization, availability, and parts-readiness facts. They do not require unnecessary manual status maintenance. Actual production commencement must be recorded. Consequential transitions use conservative Automatic / Ask advisor / Notify only defaults. Mandatory authorization, permission, completion, and financial safeguards remain non-configurable.

### Estimate presented / request approval

- Trigger: staff present eligible concerns.
- Preconditions: I0 readiness; concerns Recommended; RO not Closed.
- Result: complete presented commercial revision, fingerprint, and token. Waiting Approval is not a production Kanban column. Slice R later owns Estimates-workspace queues.
- Idempotence: re-present same fingerprint is a no-op; new customer-visible commercial revision updates presentation.
- Concurrency: presented revision identity and fingerprint under `RepairOrderConcurrency` row lock. `estimate_version` alone is insufficient.
- Audit: presentation event.
- Failure: do not mark viewed; delivery failure separate.
- Override: staff can un-present unapproved concerns.
- Notification: optional send after present.

### Customer approves applicable work

- Trigger: portal or shop authorization.
- Preconditions: presented revision matches; I0; concern still Recommended.
- Result: disposition Approved; ApprovalEvent. Record Work approved. Default: do not start In Progress. If the availability condition is met and authorized work can begin, the production projection is Ready for Work and primary Work in Progress as production management. Ready for Work does not require a separate Start Work click. If the vehicle, mobile window, or fleet unit is not available, scheduled / Awaiting Vehicle visibility; not immediately dispatchable. Future appointments stay out of Ready for Work. Diagnostic-only authorization follows D-04. Shop automation modes: Automatic / Ask advisor / Notify only for consequential transitions such as Start Work, not for the Ready for Work projection itself. Mandatory safeguards cannot be disabled.
- Must not treat payment or clock-in as this trigger.
- Portal authorize may still use a null actor. Staff HTTP must pass the authenticated actor. Null-actor transitions must not be reachable from staff HTTP.
- Idempotence: same concern already Approved is no-op.
- Concurrency: reject stale revision.
- Manual override: staff authorization with recorded method.
- Notification: staff attention, not a customer status fiction.

### Technician starts authorized work

- Trigger: start production on authorized Repair Action.
- Preconditions: concern Approved (or shop policy allows diagnostic Draft/Recommended production without billing).
- Result: production In Progress. Authorization alone does not. Primary Work in Progress is production management, not this column.
- Must not start from unauthorized billable repair.
- Clock start is not this trigger.

### Required parts received

- Trigger: procurement received/installed/customer in hand.
- Result: clear parts blocker; concern Waiting Parts → Pending if no other unresolved approved parts.
- Do not auto-set In Progress.
- RO Waiting Parts column updates by derivation.

### All authorized work completed

- Trigger: last authorized concern/RA completed.
- Preconditions: work-completion authorization.
- Result: suggest Completed; do not automatically complete the RO by default. Optional auto-complete if shop enables it. If QC is enabled, suggestion and any later automation cannot bypass required QC.
- Idempotence: already Completed is no-op.

### QC passes

- Trigger: verification passed if QC enabled.
- Result: allow Completed. Fail reopens production.

### Invoice posted

- Trigger: explicit post, or paid close `postWhenReady`. Payment does not post.
- Preconditions: issued invoice, zero balance, I0, not lost.
- Result: `posted_at`. Not a lifecycle primary change by itself. Today paid close can succeed while `postWhenReady` no-ops if posting is blocked. Future automation must make that split visible or transactional.

### Payment recorded

- Trigger: ledger payment.
- Result: balance projection; paid close still explicit unless shop enables auto-close-when-paid-and-released. Default: do not auto-close.

### Vehicle released

- Trigger: staff records release.
- Result: release event; Ready for Pickup blocker clears.
- Not payment.

## Central authority

Extend `RepairOrderLifecycleTransition`. Do not add a second engine. Retreat must call the authority. Presentation should be a document/authorization service, not a status side effect.

No event sourcing. Operational events already provide audit. Derived blockers recompute from current facts.

## Circular chains to avoid

Present → status Waiting Approval → present.
Authorization → WIP → authorization.
Authorization → Start Work → authorization.
Parts received → RO waiting_parts → parts.
Completed → invoice → Completed.
Close → post → close.

Status may follow facts; facts must not be written because a label changed, except explicit staff actions that already have their own authority (authorize, post, pay).

## Issue #388 facts

Do not build a second attention or notification engine here. Expose presentation, view, authorization, arrival, commencement, parts receipt, concern completion, invoice, payment, posting, close, and meaningful-progress timestamps. See [ISSUE_388_COORDINATION.md](ISSUE_388_COORDINATION.md).

## Competing writers to eliminate

`RetreatRepairOrderAfterAuthorizationRevocationAction` direct update. Custom terminal close skip. Any future board drop that writes `repair_orders.status` directly.
