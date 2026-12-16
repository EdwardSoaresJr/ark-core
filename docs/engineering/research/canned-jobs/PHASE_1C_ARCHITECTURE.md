# Phase 1c architecture — selection, preview, and application

**Status:** Proposed for independent review. Not implemented.  
**Baseline:** `635e4d4f6e18b61f2415096ce10554bc60142c13`  
**Preserve:** apply-and-detach, I0, Phase 1a authorization, Phase 1b categories as organization only.  
**Open decisions:** [PHASE_1C_OWNER_DECISIONS.md](PHASE_1C_OWNER_DECISIONS.md).

## Objective

Reduce estimate preparation time without giving up financial accuracy, authorization integrity, or advisor control. A Canned Job is a starting point. Application writes independent repair order records.

## Recommended advisor workflow

This is a recommendation. It is not an accepted owner decision where [PHASE_1C_OWNER_DECISIONS.md](PHASE_1C_OWNER_DECISIONS.md) is still open.

1. From Add Work, or from a concern footer, open Canned Job.
2. Search or filter. Results are a page, not the whole library.
3. Select a job. The picker shows a preview. The repair order is unchanged.
4. Review labor, parts, fees, notes, historical labor if present, and incomplete pricing.
5. Apply, or cancel.
6. Edit the applied work on the worksheet with the existing line editors.

Do not apply on selection. Do not combine concerns. Do not add a second labor line for the same template labor unless the advisor deliberately applies again.

## Desktop wireframe

Keep the existing workspace modal. Do not add a full-page picker.

```
+------------------------------------------------------------------+
| Canned Job                                                    [x] |
| Search  [ front brake pad................................ ]       |
| Category [ All v ]   Uncategorized   Brakes   Maintenance         |
|                                                                  |
| Front brake inspection                                           |
| Brake pad replacement                          Brakes            |
| Cooling system pressure test                   Cooling System    |
| Shop supplies                                  Uncategorized     |
|                                                                  |
| Preview                                                          |
| Brake pad replacement                                            |
| Adds a Repair Action. Concern: Customer concern / new concern.   |
| Labor   Replace pads                         1.20 hr             |
| Part    Front pad set                        1                   |
| Fee     Shop supplies                        1                   |
| Cost or sell incomplete: Front pad set                           |
| Historical labor: 1.10 hr   [ ] Use suggested hours              |
|                                                                  |
|                                      [ Cancel ]  [ Apply ]       |
+------------------------------------------------------------------+
```

Keyboard: search is focused on open. Arrow keys move the result. Enter selects. Tab reaches Apply and Cancel. Escape cancels.

## Mobile wireframe

Same modal, stacked. Category is a select, not a wide chip row. Results stay a single column. Preview follows the selected job. Apply and Cancel stay visible at the bottom of the modal.

```
+---------------------------+
| Canned Job            [x] |
| [ Search canned jobs    ] |
| Category [ All        v ] |
| Front brake inspection    |
| Brake pad replacement     |
| Cooling pressure test     |
|                           |
| Brake pad replacement     |
| Labor 1.20 hr             |
| Front pad set             |
| Price incomplete          |
| [ Cancel ] [ Apply ]      |
+---------------------------+
```

## Selection contract

- Capability: `repair_orders.manage`.
- Active templates only.
- Page size remains bounded. Start from the current limit of 25 and add next-page retrieval. Do not raise the first response to the full library.
- Search fields: title, description, internal note, line descriptions. Escape `%` and `_`.
- Filters: `all`, `uncategorized`, or an existing category key. Unknown category key is treated as all, matching the library.
- Archived categories remain filterable when they still contain active jobs. The row label includes `(Archived)`.
- Retired jobs are excluded.
- Result rows show title and category label. They do not show cost.
- Recently used and frequently used lists stay out unless D1c-6 is accepted.

## Preview contract

Preview is read-only.

Always show:

- title and customer-facing description
- destination: existing concern name, or new concern
- labor descriptions and hours
- parts, quantities, fees, and notes
- incomplete cost or sell, using I0 language
- historical recall when the existing recall endpoint returns a match

If D1c-2 accepts financial preview, show resolved sell, hours after current labor authority, and incomplete money. Label the figures as the current repair-order quote. Do not show part cost or margin to an actor who cannot already see those values on the repair order.

Preview does not write lines, change status, or dirty a presented revision.

## Application contract

Retain `ApplyWorkTemplateAction` as the writer.

Phase 1c may change the picker, search, preview, copy, stale-template check, and duplicate warning. It should not replace the writer.

Apply remains one template per request unless D1c-4 accepts multi-job apply. A multi-job design, if later accepted, must be one transaction and must not merge the jobs into one concern silently.

Cancel does not submit.

After apply, the advisor edits ordinary repair order lines. Library manage is not required.

## Financial contract

Reuse:

- `RepairOrderLinePricing`
- `LaborAuthority`
- `EstimateTotalsCalculator`
- existing tax and shop-fee profiles on the repair order
- I0 acquisition-cost and selling-price bases

Rules:

- Blank catalog labor rate resolves at apply time from the repair order labor authority.
- Catalog labor rate remains a menu rate on the applied line.
- Part matrix pricing runs only when sell is blank and the concern posture uses matrix pricing.
- Explicit template sell remains an override.
- Unknown cost stays unknown. Genuine zero stays zero.
- Fees copy the template fee amount through existing line pricing.
- Sublet is not authored from a Phase 1 template.
- Discounts are not created by apply.
- Totals come from the existing calculator after the lines exist.
- Currency rounding stays on the existing line and labor rounding authorities.

If preview shows money, apply must re-resolve. If the applied total differs from the previewed total, the success state must say the repair order price changed and show the applied total. Do not silently keep the preview number.

Live labor minima remain current Core behavior until CJ-007 is independently accepted. Preview and apply must use the same current authority.

## Permissions

| Action | Capability |
| --- | --- |
| Open picker, search, preview, recall, apply | `repair_orders.manage` |
| See catalog cost or catalog sell in the library | existing catalog pricing rules |
| See RO cost, margin, or override RO price after apply | existing RO financial authorities |
| Change the Canned Job definition | `canned_jobs.manage` |

Do not require `canned_jobs.manage` to apply. Do not expose private costs in search results.

## Transaction and concurrency

- Keep the repair order row lock and `opened_estimate_version` check.
- Keep worksheet idempotency for double submit.
- Apply stays one transaction. A failure writes no concern, Repair Action, or line.
- If D1c-8 is accepted, preview returns `lock_version` and `updated_at`. Apply rejects a mismatch before writing.
- Retired or missing templates fail validation and write nothing.
- Concurrent library edits after apply do not change the repair order.
- Tenant isolation remains one database per shop. Search and apply use the current shop connection only.
- Audit attribution stays the existing operational event on each applied line, with `from_work_template_id` and the acting user.

Partial failure recovery is the transaction rollback. The advisor retries from a fresh preview. Do not add a second apply log.

## Repair order lifecycle

PR [#386](https://github.com/EdwardSoaresJr/ark-core/pull/386) and Slice I-A define presentation and authorization boundaries. Slice I-A is not on canonical main at this baseline. Phase 1c must not modify that branch.

Applying a Canned Job must not:

- present work to a customer
- request approval
- authorize work
- start production
- mint a customer-access token
- send a communication
- modify an immutable presented commercial revision

New or changed work stays internal until the deliberate presentation action.

Current main apply already moves a Draft repair order to Estimate and marks non-frozen estimate documents dirty. D1c-7 asks whether that Draft transition stays. Phase 1c must not add any further lifecycle change.

Sequencing:

- Phase 1c architecture review can proceed now.
- Phase 1c implementation must read the Slice I-A presentation rules that are actually on the implementation baseline. If I-A has merged, apply must leave new work unpresented.
- Hosted release of Phase 1c is a later authorized step and is separate from this packet.
- Phase 1c does not wait for Shop Board, Needs Attention, or Issue #388.

## Performance

Requirements, not measured results from this packet:

- Do not load every template and every line into the repair order page.
- Search returns a bounded page of summary rows.
- Preview loads one template’s lines on selection.
- Category filter uses the existing category key or id, not a client-side scan of the full library.
- Acceptance measurement covers about 100, 1,000, and 5,000 jobs: query count, response size, and time for search and preview.
- Loading, empty, no-match, error, and stale states are explicit. A failed search shows no results and does not apply.

## Implementation slices, if later authorized

1. Picker copy, category filter, and library-equivalent search, still apply-and-detach.
2. Preview contents and stale-template token, according to accepted decisions.
3. Financial preview only if D1c-2 is accepted, using existing authorities.
4. Duplicate warning, cancel behavior, keyboard and mobile states.
5. Regression: I0, historical recall, permissions, lifecycle non-presentation, and performance measurement.

No slice implements save-as, packages, or Staff remediation.

## Terminology

Staff copy uses Canned Job if D1c-1 is accepted. Do not use Common Job, saved work, or template in advisor-facing picker copy after that decision. Do not add instructional marketing text.
