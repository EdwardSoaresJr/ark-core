# Phase 1c inventory — current Core source

**Baseline:** `635e4d4f6e18b61f2415096ce10554bc60142c13`  
**Method:** source inspection of canonical main. This inventory does not assume the current picker must be replaced.

## What already works

The current path is usable. An advisor with `repair_orders.manage` can open Add Work, choose Common Job, search active templates, preview title, labor hours, and part descriptions, optionally accept historical labor, and apply one template. Apply creates a Repair Action, copies ordinary lines, detaches from the library, and recalculates the repair order through existing financial authorities.

Oil Service and Testing Package remain separate Add Work choices.

## Entry points

| Surface | Source | Current behavior |
| --- | --- | --- |
| Add Work chooser | `resources/views/operations/repair-orders/partials/workspace-modal/host.blade.php` lines 85–115 | Radio list. Common Job is one choice. Hint still says “shop template”. |
| Concern footer | `resources/views/operations/repair-orders/partials/repair-order-concern-work-section.blade.php` lines 200–227 and 280–285 | `+ Common Job` opens the same picker with `concernId`. |
| Workspace modal | `resources/js/ark-workspace-modal.js` lines 50, 82, 1112–1126 | Task label remains Common Job. Submit requires a selected id. Historical review requires confirmation. |
| Picker client | `resources/js/ark-saved-work-picker.js` | Debounced search, selection, historical recall, unwired Dragon Assist POST. |
| Search route | `routes/web.php` lines 1561–1563 | `GET /app/work-templates/search`, `repair_orders.manage`. |
| Recall route | `routes/web.php` lines 1565–1567 | `GET .../historical-recall`, `repair_orders.manage`. |
| Apply route | `routes/web.php` lines 1569–1571 | `POST .../work-templates/apply`, `repair_orders.manage`. |

Desktop and mobile use the same workspace modal host. There is no separate mobile picker destination.

## Search and preview

`WorkTemplateSearchController` returns at most 25 active templates, ordered by position then title, with lines eager-loaded.

`WorkTemplate::scopeSearch()` matches title and description only. It does not search internal notes or line descriptions. Library search already does that through `scopeLibrarySearch()`.

The picker does not filter by Phase 1b category, Uncategorized, or archived category. Search results show titles only. The list height is capped at `10rem`.

`previewPayload()` returns title, description, internal note, recommendation fields, and line type, description, quantity, and labor hours. It does not return sell price, cost, labor category, tax, or a resolved RO quote. The picker does not display catalog money. That keeps catalog prices out of the current apply preview, including for actors who can manage the RO.

Selecting a job does not apply it. Application requires the form submit.

## Application

`ApplyWorkTemplateController` and `ApplyWorkTemplateAction` are the write path.

Retained behavior:

- Terminal or otherwise non-editable repair orders are rejected by `ensureOpenForEditing()`.
- Retired templates are rejected.
- Empty templates are rejected.
- Templates may author labor, part, fee, and note lines only. Sublet is not a template line type on this path.
- If `repair_order_concern_id` is present, the new Repair Action is attached to that concern. Existing concern recommendation status is not rewritten.
- If no concern is supplied, a new Recommended concern is created from the template title and recommendation fields, unless the advisor overrides posture.
- Apply always creates a new Repair Action. It does not append lines onto an existing Repair Action.
- Provenance is stored as `repair_order_work_groups.created_from_template_id`. Later template edits do not rewrite RO lines. `WorkTemplatesTest` covers detach and retirement.
- Labor with a blank catalog rate resolves through `RepairOrderLinePricing` and shop labor defaults for the concern billing posture.
- Labor with a catalog rate is stored as a menu/package rate override.
- Part cost null stays unknown. Explicit zero cost stays intentional zero. Explicit sell becomes a manual override. Blank sell stays unresolved.
- Fees use the template unit price, or zero when the template fee price is null.
- Template notes are customer-visible. The template internal note is copied as a staff-only note.
- Historical labor, when requested, is re-resolved on the server. Stale client hours or tier are rejected.
- The whole apply runs in one database transaction, then estimate totals are recalculated.
- `WorksheetMutationIdempotency` suppresses a repeated apply for the same worksheet key for 60 seconds.
- `RepairOrderConcurrency` locks the repair order and rejects a stale `opened_estimate_version`.

Current side effects that Phase 1c must not expand:

- If the repair order status is Draft, apply calls `RepairOrderLifecycleTransition::move()` to Estimate. That is an existing primary-state change on current main.
- Apply marks non-frozen estimate documents dirty. It does not present work, mint a customer token, send a message, authorize work, or start production.
- Apply may refresh a customer invoice when the existing refresh action says the invoice needs it.

## Financial authorities to reuse

| Concern | Current authority |
| --- | --- |
| Line pricing | `RepairOrderLinePricing::attributesFor()` |
| Labor rate, rounding, live category minima | `LaborAuthority`, as documented in `PHASE_1_FINANCIAL_PREVIEW.md` |
| Totals, tax, shop fees | `EstimateTotalsCalculator::recalculateRepairOrder()` |
| Unknown cost and unresolved sell | I0 bases on the created lines; customer presentation remains gated by `BillableWorkReadiness` |
| Discounts | Not applied by canned-job apply. Existing RO discount writers remain separate. |
| Catalog pricing | Not used at apply. RO money after apply is repair-order pricing. |

There is no canned-job preview calculator today. A later financial preview must call the same apply-time authorities. It must not promise a total that apply will silently replace.

## Authorization

`CannedJobCatalogAccess` keeps library browse separate from RO apply.

| Action | Current capability |
| --- | --- |
| Picker search, historical recall, apply | `repair_orders.manage` |
| Library browse | RO manage or any canned-job catalog capability |
| Catalog price edits | `canned_jobs.pricing` |
| RO price override after apply | existing RO pricing authorities, including `pricing.override` where that authority already applies |

Library manage is not required to apply a job. Catalog-only users cannot apply.

## Tests that should be retained

- `tests/Feature/Operations/WorkTemplatesTest.php` — apply, detach, concern attach, idempotency, labor authority, retired search exclusion
- `tests/Feature/Operations/CannedJobsI0IntegrityTest.php` — unknown cost, unresolved sell, historical prepare, customer-token gates
- `tests/Feature/Operations/HistoricalWorkRecallTest.php`
- `tests/Feature/Operations/LaborRateAuthorityTest.php`
- `tests/Feature/Operations/RepairOrderBuilderWorkspaceModalTest.php` — Common Job entry
- Phase 1b library tests, for category source data the picker does not yet use

## Retain, improve, or missing

| Item | Disposition |
| --- | --- |
| Apply-and-detach writer | Retain |
| `repair_orders.manage` apply gate | Retain |
| Historical recall and server re-resolve | Retain |
| Concern attach vs new concern | Retain |
| Idempotency and RO version guard | Retain |
| I0 cost and sell bases | Retain |
| Oil and Testing separation | Retain |
| Common Job copy in the RO picker | Improve. Recommended D1c-1 uses Canned Job. Not accepted. |
| Search limited to title and description | Improve. Reuse library search fields, still paginated. |
| Search returns full line payloads for up to 25 jobs | Improve. Summary rows, then one-job preview. |
| No category filter | Missing for Phase 1b categories |
| No Uncategorized or archived-category labeling | Missing |
| Unknown library category falls back to All | Do not copy onto the picker. Invalid filter must stay explicit. |
| Preview omits fees, notes, quantities on some lines, and incomplete pricing | Improve as structural preview. Dollar preview stays deferred under recommended D1c-2. |
| No stale template token on apply | Missing. `lock_version` alone is not enough. See readiness notes below. |
| No duplicate-operation warning | Missing. Current apply allows a second copy. |
| One job per submit | Current. Recommended D1c-4 keeps one job per request. |
| Unwired assist POST | Recommended D1c-9 removes it. Not a Dragon feature. |
| Recently used jobs | Not present. Recommended D1c-6 defers this. |
| Sublet on templates | Out of Phase 1c. Phase 2. |

## Readiness reconfirmation

Source rechecked on the same baseline after the first packet.

### Writer and apply integrity

- `ApplyWorkTemplateAction` remains the only production writer from a template onto a repair order.
- Apply still creates independent repair order records and stores `created_from_template_id` on the new work group. `WorkTemplatesTest` still proves a later template edit does not rewrite applied lines.
- `ApplyWorkTemplateController` still calls `RepairOrderConcurrency::guard()` and `WorksheetMutationIdempotency` for `work_template.apply`. The workspace form still posts `opened_estimate_version`.
- Concern attach and new-concern creation remain the current branches in `ApplyWorkTemplateAction`.
- Historical hours and tier are still re-resolved in `ApplyWorkTemplateController::resolveLaborOverride()`.
- I0 unknown cost, intentional zero, and unresolved sell remain in `createLineFromBlueprint()`.
- Pricing, tax, and shop fees still run through `RepairOrderLinePricing` and `EstimateTotalsCalculator::recalculateRepairOrder()`.
- Phase 1b categories remain organizational. Apply does not read category for labor, tax, or shop fees.

### Current apply contradictions

These are current behaviors the recommended contracts must address. They are not accepted changes.

1. Apply does not compare a preview version. The controller loads the template at submit and applies whatever is current then. A preview can be silently replaced.
2. `ApplyWorkTemplateAction` loads template lines before its write transaction and does not lock the template. Retirement is checked before that transaction.
3. `WorkTemplate::retire()` and `restoreFromRetirement()` do not increment `lock_version`. `WorkTemplateSettingsController::retire()` calls `retire()` with no version check.
4. `CannedJobCatalogWriter::update()` does increment `lock_version` after reconciling lines, including line-only edits through the library save path. Category assignment through `WorkTemplateCategoryCatalog::touchTemplate()` also increments it.
5. Category rename and archive change the displayed category label without changing the template `lock_version`.
6. A direct line update, such as the detach test in `WorkTemplatesTest`, does not increment `lock_version`.
7. Search currently eager-loads lines and returns `previewPayload()` for every result, including description and internal note, with a limit of 25 and no page cursor.
8. Current preview shows labor descriptions and part descriptions. It does not show fees, notes, or incomplete cost or sell. Historical hours can be confirmed before apply.
9. The picker still says Common Job, saved work, and shop template. `RepairOrderBuilderWorkspaceModalTest` still asserts `+ Common Job`.
10. Historical match selection still posts to unregistered assist URLs from `host.blade.php` and `ark-saved-work-picker.js`.
11. Apply still moves a Draft repair order to Estimate and still marks non-frozen estimate documents through `EstimateDocumentService::markDirtyForRepairOrder()`.
12. A fee with a null template price is stored as zero by current apply. That is established zero on the repair order, not unresolved sell.
13. `RepairOrderConcurrency` skips the version comparison when `opened_estimate_version` is omitted, while still taking the repair order lock when `guard()` runs. The current modal posts the field. Phase 1c should keep posting it.

### Slice I-A baseline

Slice I-A is not on this canonical baseline. The reviewed branch is `origin/feature/slice-i-a-customer-presentation` at `c6b1cd6d6dc9fe0e35d11bc8e5977959736f94cc`. Its merge base with current main is `4e41b9f8556b8cb542117fe6db16113bbc85d9c0`, before the Phase 1b merges.

On that branch, `ApplyWorkTemplateAction` is unchanged relative to current main. Presentation is a separate action. `PresentEstimateAction` is the deliberate presentation write. Slice I-A tests require newly added recommended work to stay hidden on an existing customer token until re-presented, and require a commercial edit to keep the last presented revision. Token creation without presentation is refused.

Phase 1c implementation must use the presentation rules that are actually on its implementation baseline. If Slice I-A has merged, applied recommended work must remain unpresented until that deliberate action. This packet does not modify the Slice I-A branch.
