# Primary lifecycle

## Recommendation

User-facing primary states:

1. **Estimates**
2. **Work in Progress**
3. **Completed**
4. **Closed**

Internal persistence state: **Draft** (or an equivalent `unreleased` flag). Staff do not select it. Board, lifecycle menus, and reports that are user-facing treat Draft as Estimates with a “not ready” internal marker, or hide empty Draft ROs from the board if the shop prefers. Default: show intake Drafts in Estimates so a checked-in vehicle is not invisible.

Do not rename the existing twelve-value enum in place. Introduce a primary-state projection (and later a persisted primary field if projection from legacy slugs is insufficient) and keep historical slugs.

## What each current state actually controls

See inventory. Mapping proposal for **new operational projection**, not a data wipe:

| Current slug | Proposed primary | Proposed secondary / derived |
| --- | --- | --- |
| `draft` | Estimates (internal draft) | none |
| `estimate` | Estimates | Building Estimate optional label |
| `waiting_approval` | Estimates | Waiting Approval derived from released unapproved work, or optional label |
| `approved` | Work in Progress | Ready for Work derived |
| `waiting_parts` | Work in Progress | Waiting Parts derived from approved unresolved parts |
| `ready_for_work` | Work in Progress | Ready for Work derived |
| `in_progress` | Work in Progress | Repairing derived from production |
| `quality_check` | Work in Progress | QC optional/configured |
| `completed` | Completed | optional Final Review |
| `invoiced` | Completed | invoice document event, not a stage |
| `ready_pickup` | Completed | Ready for Pickup derived or optional |
| `closed` | Closed | close variant remains |

Closed variants stay: Paid, On account, Lost. Lost is a closure reason family, not a fifth primary state.

## Internal Draft

Draft is necessary today:

- Create controllers persist it before lines exist.
- First line is the current signal that an estimate exists.
- `requiresEstimateLines()` allows Draft and Estimate without lines; later statuses require lines.
- `fromSlug` unknown → Draft is a separate bug; do not overload Draft as the unknown-status sink after migration.

Keep Draft (or replace with `primary=estimates` + `estimate_started=false`) for:

- RO row existence before priced lines
- Document generation that must not present an empty customer estimate
- Accidental-create cleanup before commercial activity

Do not expose Draft in lifecycle menus, board chips, or customer copy.

## Estimates

Entry: RO created. Vehicle intake, inspection, diagnostics, estimate building, customer communication, waiting for authorization all live here.

Exit to Work in Progress: at least one concern/package is customer-authorized **or** staff records equivalent authorization, and transition authority accepts the move. Shop policy may auto-advance (recommended default, matching current `AdvanceRepairOrderAfterCustomerAuthorizationAction` and Tekmetric). Manual Start Work remains available when authorization exists.

Diagnostics-only: diagnostic concern can be authorized while remaining in Estimates or moving to WIP depending on shop policy. Recommended default: authorized diagnostic work may enter WIP because a technician is performing authorized work. Owner decision D-04.

All recommendations declined: stay in Estimates until staff close Lost / no-work, or record declined dispositions and close. Do not invent Declined as a primary state.

## Work in Progress

Authorized work is being managed: parts, assignment, repair, additional recommendations, sublet, QC, road test.

Additional unreleased or pending recommendations **do not** return the RO to Estimates. Waiting Approval may appear as a derived blocker or optional label while primary state stays WIP. This matches current `AdvanceRepairOrderAfterCustomerAuthorizationAction::PAST_APPROVAL`.

Exit to Completed: all authorized Repair Actions/concerns that the shop requires are complete, QC policy satisfied if enabled, and finished-status authorization checks pass. Declined/deferred recommendations do not block Completed if authorized work is done. Open Recommended work: recommended default is Completed allowed, with a visible unresolved-recommendation blocker; Closed may require explicit disposition. Owner decision D-08 / D-09.

## Completed

Applicable repair work is done. Remaining operational/admin steps:

| Condition | Treatment |
| --- | --- |
| Ready for pickup | Derived or optional secondary; default board Completed column |
| Awaiting payment | Derived from balance due; not a primary state |
| Awaiting delivery | Optional label or appointment/commitment, not a required status |
| Final review | Optional QC/advisor review label |
| Customer notification | Communication event, not a status |
| Vehicle release | Event / pickup timestamp; may be required by shop policy before Closed |

Ready for Pickup today auto-attempts invoice issue. Keep invoice issue as a financial action, not as a synonym for Completed. Owner decision D-11.

## Closed

Visit is commercially finalized according to close variant and closeout authority.

Closed does **not** require zero balance. On-account / fleet / commercial AR already exists. Paid close requires zero balance and then posts when ready. Lost close is a documented non-sale close with reason.

Reopen: no current reopen path (`ensureOpenForEditing` aborts terminal). Corrections after close need an explicit reopen or a new RO / credit document. Owner decision D-14. Until reopen exists, comebacks are new ROs.

## Transition rules that must remain system-controlled

- Authorization before finished statuses (extend to Start Work / In Progress — current Estimate→In Progress edge is too loose).
- I0 pricing readiness before customer presentation and authorization.
- Closeout authority, invoice integrity, posting, AR.
- Tenant isolation.
- Audit events for lifecycle, disposition, production, payments.
- Card/board movement cannot skip those checks.

## Solo / mobile mechanic

Solo shop already skips technician-assignment gate (`SoloShopOperations::requiresTechnicianAssignment`) when no active Advisor exists. Solo Shop / Mobile Mechanic profiles do not skip that gate by themselves. Primary states still apply. Secondary labels default off. One person uses contextual actions: Start estimate, Request approval, Start work, Complete, Close.
