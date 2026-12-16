# Phase 1c owner decisions

**Status:** RECOMMENDED for owner review. Not accepted.  
**Baseline:** `635e4d4f6e18b61f2415096ce10554bc60142c13`  
**Rule:** Implementation must not treat a recommendation as accepted until Edward explicitly approves it.

| ID | Decision | Recommendation | Alternative | Tradeoff |
| --- | --- | --- | --- | --- |
| D1c-1 | Advisor-facing copy | Use Canned Job throughout Add Work, concern footers, search, empty states, and apply status. | Keep Common Job on the repair order until a later language pass. | Matching accepted Phase 1 library language avoids two names for the same shop definition. Keeping Common Job avoids a copy change before approval. |
| D1c-2 | Preview before apply | Deliver a complete structural preview first: concern destination, title, customer-facing description, labor, hours, parts, quantities, fees, notes, incomplete cost or sell, and historical labor when present. Defer resolved financial-dollar preview until the same authoritative pricing path can support a read-only preview without misleading totals or side effects. | Show resolved repair-order dollars now, labeled as the current quote. | Structural preview tells the advisor what will be added without promising a total that apply may resolve differently. Dollar preview is useful, but current apply resolves labor rate, matrix sell, tax, and shop fees only after lines exist. A preview calculator would be a second pricing path. |
| D1c-3 | Edit before apply | Apply, then edit through the existing worksheet line editors. | Allow quantity, hours, and descriptions to be edited in the preview and submitted with apply. | Worksheet editing already exists and keeps one write path. Preview editing would create a second authoring surface and a larger apply contract. Historical labor confirmation stays on the current apply form because that choice is already server-authoritative. It is not a general preview editor. |
| D1c-4 | Jobs per request | One Canned Job per application request. | Multi-select apply in one atomic request. | One job matches the current writer, idempotency key, and concern destination. Multi-job apply needs a combined transaction, separate concern outcomes, and a larger stale-preview check. |
| D1c-5 | Duplicate operation | Warn when this repair order still has a Repair Action created from the same Canned Job. Allow a deliberate second apply after explicit confirmation. | Allow a second apply with no warning. Do not silently block. | Advisors sometimes repeat the same job on purpose, for example a second axle. An accidental second click should not silently add another copy. Blocking would prevent legitimate reuse. |
| D1c-6 | Recently used and frequently used lists | Defer both. | Derive recently applied jobs from `created_from_template_id`. | That column is durable provenance, not a usage index. A shop-wide rank can be wrong after deleted or moved work, and it is not required to select a job. |
| D1c-7 | Draft to Estimate on apply | Preserve the existing Draft-to-Estimate transition temporarily, subject to the separately approved RO lifecycle architecture. | Stop changing primary status on apply and leave that to a later lifecycle slice. | Current apply already moves Draft to Estimate. Changing that now would be a lifecycle change inside a selection slice. Preserving it keeps current shop behavior until the lifecycle architecture decides otherwise. |
| D1c-8 | Stale template | Reject a stale preview before application, including template line changes. Use a preview fingerprint of the fields previewed and applied. Do not rely on `lock_version` alone. | Keep current apply, which reloads the template at submit and does not compare the preview. | Current apply can write contents the advisor did not preview. `lock_version` alone misses retirement, restore, category label changes, and any line write outside the catalog writer. |
| D1c-9 | Unwired Dragon Assist request | Remove the unwired assist POST, status poll, and picker copy from the RO picker. | Leave the dead call until a later cleanup. | The picker posts to routes that are not registered. Removing the dead call while the picker is already changing avoids a failed request on every historical match. This is not a Dragon feature. |

## Additional recommendation, not a numbered owner decision

Unknown, invalid, or stale category filters must not silently broaden the advisor's search to All. Return an explicit invalid or unavailable filter state. Keep active jobs that are already assigned to an archived category visible and selectable under that archived category, and under All, labeled with the archived category name.

This differs from the current library index, which rewrites an unknown category query to All. The picker must not copy that fallback.

## Not Phase 1c decisions

Fixed-price packages, save-as, sublet templates, financial-dollar preview, Staff Management remediation, Shop Board, Needs Attention, and unrelated repair order lifecycle changes.
