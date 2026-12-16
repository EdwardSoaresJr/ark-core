# Historical Work Recall — review

**Status:** keep and improve; do not replace with AI or scraped OEM data.  
**Code:** `ResolveHistoricalWorkRecall`, `HistoricalMatchTier`, `HistoricalDrivetrainKey`, `HistoricalWorkRecallProjection`, controllers + tests.

## Purpose

Observational **shop sold-labor guidance** for a selected WorkTemplate on a vehicle. Never presented as OEM / factory / book time.

## Eligibility (verified from resolver)

Candidate labor lines must:

- Belong to work groups with `created_from_template_id =` this template  
- Be labor type with quantity > 0  
- Belong to other ROs (exclude current)  
- RO `posted_at` not null  
- Not `close_variant_key = lost`  
- Concern disposition **Approved**  
- Limit 100 most recent by posted_at  

Declined / unapproved concerns excluded via Approved filter. Refunded nuance beyond lost-close **not** fully modeled — mark as future review.

## Matching

Requires same make+model. Then year delta, engine key, drivetrain key → Exact / Likely / Possible.

| Tier | mayPrepareLabor | Notes |
| --- | --- | --- |
| Exact | Yes | Year 0 + engine same + drive same |
| Likely | Yes (requires confirm on apply) | Nearby year / incomplete config |
| Possible | No auto-prepare | Engine/drive differ or weak year proof |
| None | — | No candidates |

Statistic: **median** hours in best non-empty tier; also min/max/sample list.

## Labor meaning

Uses **sold line quantity** (billed hours), not technician clock time. Do not conflate with tech compensation hours.

## Template default hours

`templateLaborHours()` returns quantity of the **first** labor line only — weak for multi-labor templates.

## Verified defect — multi-labor override duplication

`ApplyWorkTemplateAction` applies the same `laborOverride['hours']` to **every** labor blueprint.

Experiment: template Labor A 1.0 + Labor B 0.5; override Exact 3.25 → both lines 3.25 (**sum 6.50**).

**Classification:** confirmed defect. Must define allocation before expanding recall UX (e.g. scale proportionally, apply only to primary labor, or require single-labor templates for auto-prepare).

## Differentiation opportunity

Shop-owned historical medians are a credible differentiator without PartsTech/OEM licenses. Pair with clear confidence UI and never overclaim fitment.

## Recommendations (proposed)

1. Fix multi-line allocation before Phase 3 “intelligent reuse” marketing.  
2. Optionally aggregate sold hours **per work group** then allocate.  
3. Keep provenance requirement (template id) — do not match arbitrary similar job titles.  
4. Preserve advisor confirmation for Likely.  
5. Continue excluding non-approved / lost.
