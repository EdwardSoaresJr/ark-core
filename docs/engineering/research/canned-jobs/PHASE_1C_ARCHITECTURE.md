# Phase 1c architecture — selection, preview, and application

**Status:** Recommended for owner architecture approval. Not accepted. Not implemented.  
**Baseline:** `635e4d4f6e18b61f2415096ce10554bc60142c13`  
**Preserve:** apply-and-detach, I0, Phase 1a authorization, Phase 1b categories as organization only.  
**Open decisions:** [PHASE_1C_OWNER_DECISIONS.md](PHASE_1C_OWNER_DECISIONS.md).

## Objective

Reduce estimate preparation time without giving up financial accuracy, authorization integrity, or advisor control. A Canned Job is a starting point. Application writes independent repair order records.

## Integrity reconfirmation

The recommended work keeps the current authorities:

1. `ApplyWorkTemplateAction` remains the writer. Apply-and-detach stays mandatory.
2. Repair order concurrency and worksheet idempotency stay on the apply request.
3. Existing concern attachment and new-concern creation stay as they are today.
4. Historical labor stays server-authoritative.
5. I0 incomplete financial-value safeguards stay on the created lines.
6. Pricing, tax, and shop fees stay on `RepairOrderLinePricing`, `LaborAuthority`, and `EstimateTotalsCalculator`.
7. Phase 1b categories remain the category source of truth and stay organizational.
8. Search, selection, and preview do not mutate the repair order.
9. Apply does not present work, authorize work, mint a customer token, or send a communication.
10. If Slice I-A is on the implementation baseline, newly applied recommended work stays unpresented until the deliberate presentation action.

Code work, if later authorized, is limited to the RO picker, search, preview, application validation, and removal of the unwired assist call.

## Recommended advisor workflow

This is a recommendation. It is not an accepted owner decision.

1. From Add Work, or from a concern footer, open Canned Job.
2. Search or filter. Results are a page of summaries, not the whole library.
3. Select a job. The picker loads one structural preview. The repair order is unchanged.
4. Review destination, labor, hours, parts, quantities, fees, notes, incomplete pricing, and historical labor if present.
5. If the same job is already on this repair order, review the warning and confirm only for a deliberate second application.
6. Apply, or cancel.
7. Edit the applied work on the worksheet with the existing line editors.

Do not apply on selection. Do not combine concerns. Do not add a second labor line for the same template labor unless the advisor deliberately applies again.

Historical labor confirmation remains the existing apply-time choice. It is not a general line editor.

## Desktop wireframe

Keep the existing workspace modal. Do not add a full-page picker.

```
+------------------------------------------------------------------+
| Canned Job                                                    [x] |
| Search  [ front brake pad................................ ]       |
| Category [ All v ]                                                |
|                                                                  |
| Front brake inspection                           Maintenance     |
| Brake pad replacement                            Brakes          |
| Cooling system pressure test                     Cooling System  |
| Shop supplies                                    Uncategorized   |
| Alignment check                      Alignment (Archived)        |
|                                                                  |
| Preview                                                          |
| Brake pad replacement                                            |
| Adds a Repair Action. Concern: Customer concern / new concern.   |
| Labor   Replace pads                         1.20 hr             |
| Part    Front pad set                        1                   |
| Fee     Shop supplies                        1                   |
| Note    Inspect hardware                                         |
| Cost or sell incomplete: Front pad set                           |
| Historical labor: 1.10 hr   [ ] Use suggested hours              |
| This Canned Job is already on Front brakes.                      |
| [ ] Apply it again                                               |
|                                                                  |
|                                      [ Cancel ]  [ Apply ]       |
+------------------------------------------------------------------+
```

Keyboard: search is focused on open. Arrow keys move the result. Enter selects. Tab reaches duplicate confirmation when it is shown, then Apply and Cancel. Escape cancels.

An invalid category filter replaces the result list with the unavailable-filter state. It does not show All.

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
| Already on Front brakes   |
| [ ] Apply it again        |
| [ Cancel ] [ Apply ]      |
+---------------------------+
```

## Selection contract

- Capability: `repair_orders.manage`.
- Active templates only.
- Search returns a bounded page of summary rows. Start from the current limit of 25 and add next-page retrieval. Do not raise the first response to the full library. Do not eager-load every line into the search response.
- Search fields: title, description, internal note, line descriptions. Escape `%`, `_`, and the escape character, matching library search.
- Filters: omitted or `all`, `uncategorized`, or an existing category key from the Phase 1b category table, including archived keys.
- An unknown, malformed, stale, or unavailable category key returns an explicit invalid or unavailable filter state and an empty result set. It does not broaden to All.
- If the category schema is not ready, a category filter other than omitted or `all` is unavailable. `all` and search still work.
- Archived categories remain filterable. Active jobs already assigned to an archived category remain selectable under All and under that archived filter. The row label includes `(Archived)`.
- Retired jobs are excluded.
- Result rows show title and category label. They do not show cost or sell.
- Recently used and frequently used lists stay out under recommended D1c-6.

## Preview contract

Preview is read-only. It is loaded for the selected job only.

Always show:

- title and customer-facing description
- destination: existing concern name, or new concern
- labor descriptions and hours
- parts and quantities
- fees and quantities
- customer-visible template notes and the staff-only internal note
- incomplete cost or sell, using I0 language
- historical recall when the existing recall endpoint returns a match
- duplicate Repair Actions already on this repair order, when any remain

Do not show resolved repair-order dollars under recommended D1c-2. Do not show part cost or margin to an actor who cannot already see those values on the repair order.

Incomplete pricing:

- Unknown part cost is incomplete. It is not zero.
- Unresolved part sell is incomplete. It is not a complete price.
- A null template fee price is not labeled unresolved sell. Current apply stores that fee as zero.

Preview does not write lines, change status, or dirty a presented revision.

Preview returns the template `lock_version` and the preview fingerprint defined below.

## Stale-template strategy

`lock_version` is necessary and not sufficient.

Verified on this baseline:

| Mutation | Advances `lock_version`? | Preview or apply effect |
| --- | --- | --- |
| Library save through `CannedJobCatalogWriter::update()` | Yes, after header and line reconcile | Line changes on that path advance the version |
| Category assignment through `WorkTemplateCategoryCatalog::touchTemplate()` | Yes | Category identity changes |
| `WorkTemplate::retire()` and `restoreFromRetirement()` | No | Retired jobs must disappear from search and fail apply |
| Category rename or archive | No template version change | Displayed category label can change |
| Direct line write outside the catalog writer | No | Applied contents can change without a version bump |

Recommended authority:

1. Preview computes a SHA-256 fingerprint from a canonical payload of the locked current template.
2. The fingerprint covers every field the structural preview shows and every template field apply consumes: template id, `lock_version`, `retired_at`, title, description, internal note, recommendation intent, recommendation priority, information-only flag, category id, category name, category archived state, and each line in position and id order: id, type, description, quantity, `unit_price_cents`, `part_cost_cents`, and position.
3. Money columns are included even though dollar preview is deferred. Apply copies those values. A price-only change must invalidate the preview.
4. Apply requires the previewed fingerprint and `lock_version`.
5. Inside the repair order lock already held by `RepairOrderConcurrency`, apply locks the template row and its lines, recomputes the fingerprint from those locked rows, and rejects the request if the fingerprint or `lock_version` differs, or if the template is retired.
6. A mismatch writes nothing. The advisor refreshes the preview.
7. Apply then uses the locked current template. A matching fingerprint means that state is the previewed state.

Do not trust a client-computed hash without recomputing it on the server. Do not accept a matching `lock_version` when the fingerprint differs. Historical labor remains a separate server re-resolution after the template fingerprint matches. A changed historical projection still uses the existing stale historical rejection.

Category-label races after the locked read are display-only. Category is not copied onto the repair order. The fingerprint still includes the previewed label so a rename or archive between preview and apply asks for a fresh preview.

## Duplicate detection strategy

Use durable source provenance and the current repair order’s remaining work groups.

A duplicate exists when this repair order still has a `repair_order_work_groups` row whose concern belongs to this repair order and whose `created_from_template_id` equals the selected template.

Do not use leftover ungrouped lines. Removing a Repair Action deletes the work group and keeps the lines ungrouped. Those lines are no longer a current application of the job. Concern deletion cascades work groups. Moving a concern to another repair order removes those work groups from this repair order.

Preview lists the existing concern summary and Repair Action title.

Apply checks the same query again under the repair order lock. If a duplicate remains and the advisor has not explicitly confirmed a second application, apply writes nothing. Confirmation creates another independent Repair Action. It does not merge concerns or labor.

Worksheet idempotency stays independent:

- The same worksheet key within 60 seconds returns the first result and does not create a second Repair Action.
- That replay is not a duplicate-job confirmation path.
- A later intentional apply, after the first Repair Action still exists, uses the duplicate warning.
- Two concurrent applies serialize on the repair order lock. The second request sees the first work group and requires confirmation.

Do not add a usage index or a general duplicate framework.

## Application contract

Retain `ApplyWorkTemplateAction` as the writer.

Phase 1c may change the picker, search, preview, copy, stale-template check, and duplicate warning. It should not replace the writer.

Apply remains one template per request under recommended D1c-4.

Cancel does not submit.

After apply, the advisor edits ordinary repair order lines. Library manage is not required.

Apply success copy uses Canned Job under recommended D1c-1. Current status text still says saved work.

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
- Fees copy the template fee amount through existing line pricing. A null fee price currently becomes zero.
- Sublet is not authored from a Phase 1 template.
- Discounts are not created by apply.
- Totals come from the existing calculator after the lines exist.
- Currency rounding stays on the existing line and labor rounding authorities.

Recommended D1c-2 defers dollar preview. A later financial preview may be proposed only after the same authorities can produce a read-only quote without writing lines, changing status, or dirtying documents. Until then, preview must not promise a total.

Live labor minima remain current Core behavior until CJ-007 is independently accepted.

## Permissions

| Action | Capability |
| --- | --- |
| Open picker, search, preview, recall, apply | `repair_orders.manage` |
| See catalog cost or catalog sell in the library | existing catalog pricing rules |
| See RO cost, margin, or override RO price after apply | existing RO financial authorities |
| Change the Canned Job definition | `canned_jobs.manage` |

Do not require `canned_jobs.manage` to apply. Do not expose private costs in search results.

## Transaction and concurrency

- Keep the repair order row lock and `opened_estimate_version` check. The modal continues to post that field.
- Keep worksheet idempotency for double submit. Check it before stale-preview or duplicate rejection so a replay returns the first result.
- Lock the template and its lines inside that same repair order transaction.
- Apply stays one transaction. A failure writes no concern, Repair Action, or line.
- Retired or missing templates fail validation and write nothing.
- Concurrent library edits after a successful apply do not change the repair order.
- Tenant isolation remains one database per shop. Search, preview, and apply use the current shop connection only.
- Audit attribution stays the existing operational event on each applied line, with `from_work_template_id` and the acting user. A confirmed second apply records its own events.

Partial failure recovery is the transaction rollback. The advisor retries from a fresh preview. Do not add a second apply log.

## Repair order lifecycle

PR [#386](https://github.com/EdwardSoaresJr/ark-core/pull/386) and Slice I-A define presentation and authorization boundaries. Slice I-A is not on canonical main at this baseline. The reviewed Slice I-A head is `c6b1cd6d6dc9fe0e35d11bc8e5977959736f94cc`. Phase 1c must not modify that branch.

Applying a Canned Job must not:

- present work to a customer
- request approval
- authorize work
- start production
- mint a customer-access token
- send a communication
- modify an immutable presented commercial revision

New or changed work stays internal until the deliberate presentation action.

Current main apply already moves a Draft repair order to Estimate and marks non-frozen estimate documents dirty. Recommended D1c-7 preserves that Draft transition temporarily. Phase 1c must not add any further lifecycle change.

On the reviewed Slice I-A branch, `ApplyWorkTemplateAction` is unchanged relative to current main, and presentation is a separate action. Newly added recommended work stays hidden on an existing customer token until re-presented. A commercial edit keeps the last presented revision. Token creation without presentation is refused. Staff estimate document refresh is not customer presentation.

Sequencing:

- Phase 1c architecture review can proceed now.
- Phase 1c implementation must read the Slice I-A presentation rules that are actually on the implementation baseline. If Slice I-A has merged, apply must leave new work unpresented, and regression must include the existing-token hide-until-re-present case.
- Slice I-A currently branches from before the Phase 1b merges. Whichever lands second must be reconciled. Phase 1c does not perform that reconciliation in this packet.
- Hosted release of Phase 1c is a later authorized step and is separate from this packet.
- Phase 1c does not wait for Shop Board, Needs Attention, or Issue #388.

## Performance

Requirements, not measured results from this packet:

- Do not load every template and every line into the repair order page.
- Search returns a bounded page of summary rows.
- Preview loads one template’s lines on selection.
- Category filter uses the existing category key, not a client-side scan of the full library.
- Acceptance measurement covers about 100, 1,000, and 5,000 jobs: query count, response size, and time for search and preview.
- Loading, empty, no-match, invalid-filter, error, and stale states are explicit. A failed search shows no results and does not apply.

## Implementation slices, if later authorized

1. Picker copy, category filter with an explicit invalid state, paginated summary search, and removal of the unwired assist request. Apply-and-detach stays unchanged.
2. On-demand structural preview, preview fingerprint, template lock on apply, and stale rejection.
3. Duplicate warning and explicit confirmation under the repair order lock. Worksheet idempotency stays first and separate.
4. Desktop keyboard, mobile layout, and loading, empty, invalid-filter, error, and stale states.
5. Regression for I0, historical recall, permissions, detach, lifecycle non-presentation, Slice I-A hide-until-re-present when that baseline is present, and performance measurement.

No slice implements save-as, packages, financial-dollar preview, or Staff remediation.

## Stop conditions

Stop before implementation if owner approval is missing, if the writer would be replaced, if stale rejection would trust `lock_version` alone, if an invalid category filter would fall back to All, if preview would promise repair-order dollars, or if apply would present, authorize, mint a token, send a communication, or rewrite a presented revision.

## Terminology

Staff copy uses Canned Job under recommended D1c-1. Do not use Common Job, saved work, or template in advisor-facing picker copy after that decision. Do not add instructional marketing text.
