# Phase 1b library, search, bulk assignment, and category management

**Status:** Approved Phase 1b library UX. The library is merged on canonical main. See [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md).  
**Copy:** Staff UI uses **Canned Jobs**. Accessibility target WCAG 2.2 AA. Do not claim conformance without evidence.  
**Chrome:** Existing Tabler Records language. No new visual system.

The library is the catalog. It is not the RO Add Canned Job picker. Apply stays on the repair order. Picker UX is unchanged until Phase 1c.

## Navigation

Keep Records → **Canned Jobs**.

Page actions:

- **New canned job** with `canned_jobs.create`.
- **Categories** with `canned_jobs.manage`.

Settings → Workflow is a library link only. Category management lives with the library.

Mobile uses the same Records destination and sidebar hamburger.

## Library information design

Records collection. Not a card wall.

| Column | Content |
| --- | --- |
| Select | Checkbox, manage-only, for bulk category assignment. |
| Name | Title. Truncated description only when present. |
| Category | Display name, or Uncategorized. Archived assignment shows the name and Archived. |
| Status | Active, or Retired when manage users view retired jobs. One badge maximum. |
| Updated | Shop-local date. |
| Actions | Open. Duplicate if create. Retire/Restore if manage. |

No completeness, subtotal, or pricing columns in 1b. Do not load every line onto the index.

Default status is Active. Manage users may choose Retired or All. Forged retired/all by a non-manage actor returns 403.

Default sort is title ascending, then id ascending. Alternative sorts: category, updated, shop order. Invalid sort falls back to title.

Page size is 50. Pagination preserves the query string. Secondary sort is always `id` so pages do not duplicate or drop records.

## Desktop library wireframe

```
Records / Canned Jobs                         [Categories] [New canned job]

[ Search title, description, note, or line text ] [Search] [Clear]
Category [ All v ]   Status [ Active v ]

2 selected   [Move to category v] [Assign] [Clear selection]
[ ] Select this page     Select every result is not offered.

Showing 1–50 of 186

[ ] Name                         Category            Status    Updated      Actions
[ ] Coolant flush                Cooling System      Active    08 Dec 2026  Open  ···
[ ] Front Brake Service          Brakes              Active    12 Dec 2026  Open  ···
[ ] Used-car inspection          Uncategorized       Active    02 Dec 2026  Open  ···

[< 1 2 3 4 >]
```

Confirm bulk assign:

```
Move 2 canned jobs to Brakes?
Line identities, prices, and notes stay unchanged.
[Cancel] [Move jobs]
```

Empty catalog:

```
No canned jobs yet.
[New canned job]
```

No matches:

```
No canned jobs match these filters.
[Clear filters]
```

Do not repeat the page title as a second heading.

## Mobile library wireframe

```
Canned Jobs                          [+]
[ Search canned jobs            ] [Search]
[ Filters ]
2 selected  [Move to…] [Assign]

[ ] Front Brake Service
    Brakes · Active
    Open

Showing 1–50 of 186
[< Previous  Next >]
```

Stacked hybrid records. 44px row actions. Keyboard users can search, filter, select, assign, and paginate.

## Category-management wireframe

```
Canned Jobs / Categories                         [New category]

Name                      Jobs    Status     Actions
Brakes                    9       Active     Rename  Move up  Move down  Archive
Cooling System            0       Active     Rename  Move up  Move down  Archive
Other                     3       Active     Rename  Move up  Move down  Archive
Courtesy inspections      2       Archived   Restore

New category
Name [________________]  [Save]
```

Move up / move down are the ordering controls. Drag-and-drop is not used.

Archive copy: “Archive Cooling System? Assigned canned jobs stay in this category and remain usable.”

Any category, including seeded categories and Other, may be archived.

## Search and filtering

GET form. Bookmarkable.

| Parameter | Behavior |
| --- | --- |
| `q` | Trimmed. Search title, description, internal note, and line descriptions. Escape `%` and `_`. |
| `category` | `all` (default), `uncategorized`, or a category `key`. Reserved keys cannot be shop category keys. Unknown key is treated as all. |
| `status` | `active` (default), `retired`, `all`. Retired and all require manage. Forged values return 403. |
| `sort` / `dir` | Allowlist: name, category, updated, shop_order. Default name asc. |
| `page` | Page size 50. Out-of-range page shows empty pagination, not 404. |

Search does not include recommendation intent, priority, prices, or labor-category names.

Retired jobs never appear for non-manage browsers, including search, filters, and direct URLs.

## Bulk selection rules

- Manage-only.
- Selection is the current page unless the actor explicitly selects additional rows already on screen.
- “Select this page” selects the visible page only.
- There is no “select every search result” operation in this phase.
- Changing filters, search, sort, or page clears selection. The UI must not keep hidden ids from a previous page.
- Page scope is the library selection UI. It is not a separate server authorization boundary. A manage-authorized write may include explicit eligible job ids that pass authorization, validation, stale-version, and atomicity checks.
- Confirmation shows the selected count and destination.
- Cancel clears the pending assignment. Clear selection clears checkboxes.
- Destinations: an active category, or Uncategorized.

## Actions by actor

| Actor | Library | Job page |
| --- | --- | --- |
| RO manage only | Browse active jobs. Open read-only. | No edit, duplicate, retire, bulk, or categories. |
| Create only | Browse active jobs. New. Duplicate. Choose an active category during create/duplicate review. | Read-only after save. No recategorize. |
| Manage, no pricing | Edit structure and category. Bulk assign. Retire/restore. Categories page. | Price fields stay non-mutable per 1a. |
| Pricing without manage | Browse. Stored prices follow current show rules. | No structural edit, bulk assign, or category CRUD. |
| Create + manage | Full catalog authoring except money without pricing. | Edit form plus category. |

Create-only review remains mandatory.

## Settings pointer

```
Canned Jobs
Reusable shop jobs are managed in the Canned Jobs library.
[Open Canned Jobs]
```

No create form, card stack, or inline editor. Do not load the catalog to render this pointer. The pointer does not show create, edit, or category actions the Settings viewer cannot use. Catalog-only authors do not use Settings.

Legacy mutation routes remain. Success redirects to the Canned Jobs show page when the actor can browse, otherwise to the library if browse is allowed. They do not redirect to Settings Workflow.

## Visual constraints

- Tabler `page`, `page-action`, `search-filters`, `hybrid-records`, `empty-state`, `collection-summary`, Bootstrap pagination.
- Compact controls. No card grid, nested panels, badge clusters, or instructional essays.
- One status badge at most.
- No AI-sounding copy.
- Light and dark themes both use the existing Tabler shell.
