# Phase 1a identity-safe catalog line updates

**Status:** Required 1a design. Not implemented.  
**Problem:** `WorkTemplateSettingsController::update` deletes every `work_template_lines` row and recreates them (`syncLines`). Line IDs die on every save. Price preservation “by surviving line identity” is impossible on that path.

`WorkTemplateLine` already has a primary key `id`. Updates must keep that identity.

`pricing.override` does not authorize these catalog writes. Catalog money authority is `canned_jobs.pricing` only. Do not call `PricingAuthority`.

## Transaction

One database transaction:

1. Authorize `canned_jobs.manage` for structural edits. Money mutations additionally require `canned_jobs.pricing`.
2. `lockForUpdate` the template and its current lines.
3. Compare the submitted concurrency token to `work_templates.updated_at` (or an explicit lock version if 1a adds one). Mismatch: 409/422, no write.
4. Reconcile submitted lines against locked rows.
5. If any authorization or identity check fails, throw. The transaction rolls back header fields and lines together.

No partial write. A title change plus a forged price is one failed request. Authorization failure mid-reconcile leaves no inserted or deleted lines.

## Stable identity rules

Submitted lines are an ordered list. The editor must submit existing `id` values.

| Submitted line | Server rule |
| --- | --- |
| `id` present | Must belong to **this** template. Else 403/422. |
| Duplicate `id` in one payload | 422. |
| `id` omitted | Insert a new line. |
| Existing `id` omitted from payload | Delete that line. |
| `id` from another template | 403/422. Never move or copy money across templates. |

Money stays on the line `id` it already belongs to. Reorder changes `position` only. Prices do not follow list index.

## Type, add, delete

- Description, quantity/hours, recommendation fields, and position may change with manage only.
- New lines without pricing store null money. Non-blank money on a new line without pricing is 403.
- Deleting a line deletes that line’s money with it. That is a structural removal, not a price edit of another line.
- Changing `type` on an existing id without pricing:
  - Allowed only when stored money fields remain valid for the new type **and** submitted money is omitted or identical to stored values.
  - Part → labor cannot keep `part_cost_cents` on a labor line. Without pricing this is 403, because preserving or clearing that cost is a financial mutation.
  - Labor/fee/part sell stays on the same id when the new type still uses `unit_price_cents`.
- With pricing, type change may set the new type’s money under normal pricing rules.

## Money fields without `canned_jobs.pricing`

| Payload | Result |
| --- | --- |
| Money omitted | Preserve stored cents for that id |
| Money blank on an existing priced line | **403**. Blank clear is a pricing mutation. |
| Money identical to stored on that id | Allowed |
| Money different, including explicit zero | 403, full rollback |
| Money copied from another line id | Treated as a change on the target id. 403 unless it equals that id’s stored value |
| `pricing.override` only | 403 |

Blank money on **create** or on a **new** unpriced line stores null. That is not a clear of existing catalog money.

## With `canned_jobs.pricing`

The same identity and concurrency rules apply. Pricing authority may change, clear, or set intentional zero on a specific line id. It still cannot attach another line’s money by index after a reorder.

## Create and duplicate

Create and duplicate insert new line rows. They do not reuse source line ids. Duplicate without pricing copies structure onto new ids and stores null money.

## Adversarial tests

- Manage-only reorder of two priced lines keeps each id’s original sell/cost.
- Manage-only hour change keeps unit price.
- Forged price on one id with a title change: 403, title unchanged, both line prices unchanged.
- Omitted money: prices unchanged.
- Blank money on an existing priced line without pricing: 403, prices unchanged.
- Duplicate line ids: 422, no write.
- Foreign or unknown line id: 403/422, no write.
- Stale `updated_at`: conflict, no write.
- Concurrent second save after first commit: conflict.
- Part-to-labor type change without pricing: 403, original part line intact.
- `pricing.override` manage-equivalent forged update: 403.
- Authorization failure mid-reconcile leaves no inserted or deleted lines.
- Money from line A submitted on line B after reorder: 403 unless B already stored those cents.
