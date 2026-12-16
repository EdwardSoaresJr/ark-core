# Phase 1b library, search, and category management

**Status:** Proposed UX for independent review. Not implemented.  
**Copy:** Staff UI uses **Canned Jobs**. Accessibility target WCAG 2.2 AA. Do not claim conformance without evidence.  
**Chrome:** Existing Tabler Records language. No new visual system.

The library is the catalog. It is not the RO Add Canned Job picker. Apply stays on the repair order.

## Navigation

Keep the Phase 1a Records item **Canned Jobs**. Do not add a second top-level destination.

Page actions, permission-aware:

- **New canned job** when the actor has `canned_jobs.create`.
- **Categories** when the actor has `canned_jobs.manage`.
- No Categories button for browse-only, create-only, pricing-only, or RO-only users.

Settings → Workflow keeps a library link. Category management lives with the library, not inside labor-rate Settings.

Mobile uses the same Records destination through the existing sidebar hamburger. No separate mobile information architecture.

## Library information design

Use a Records collection, not a card wall.

Recommended columns:

| Column | Content |
| --- | --- |
| Name | Title. Description as secondary text only when present, truncated. |
| Category | Display name, or Uncategorized. Archived category shows the name plus Archived. |
| Status | Active, or Retired for manage users viewing retired jobs. One badge maximum. |
| Updated | Shop-local date. |
| Actions | Compact menu or row links: Open. Duplicate if create. Retire/Restore if manage. |

Do not show completeness, subtotal, pricing policy, or “Ready to apply” in 1b. Those need prices and readiness rules from 1c. Do not load every line onto the index.

Default view is Active jobs. Manage users may choose Retired or All. The current `retired=1` checkbox that hides active jobs should become this status filter.

Default sort is shop order (`position`, then title), matching today’s catalog and picker. Manage users may later reorder jobs; 1b may keep position as the stored shop order without a drag-and-drop editor if the owner does not want reorder chrome yet. Title and Updated remain sortable from `CollectionSortState`.

Pagination: 50 per page, Bootstrap 5 links, query string preserved. Hundreds or thousands of definitions must not render as one unpaginated list or as one Settings card stack.

## Desktop library wireframe

```
Records / Canned Jobs                         [Categories] [New canned job]

[ Search title, description, or line text          ] [Search] [Clear]
Category [ All v ]   Status [ Active v ]   Sort is on the table headers.

Showing 1–50 of 186

Name                         Category            Status    Updated      Actions
Front Brake Service          Brakes              Active    12 Dec 2026  Open  ···
Coolant flush                Cooling System      Active    08 Dec 2026  Open  ···
Used-car inspection          Uncategorized       Active    02 Dec 2026  Open  ···
Old alignment package        Steering & Suspension  Retired 01 Nov 2026  Open  ···

[< 1 2 3 4 >]
```

Empty catalog, no filters:

```
No canned jobs yet.
[New canned job]   only if the actor can create
```

No matches:

```
No canned jobs match these filters.
[Clear filters]
```

Avoid a second “Canned Jobs” heading under the page title. `collection-summary` may say Results or Canned jobs with the count, matching Repair Orders.

## Mobile library wireframe

Same route. Sidebar hamburger. Sticky search. Filters collapse behind the existing Filters control.

```
Canned Jobs                          [+]
[ Search canned jobs            ] [Search]
[ Filters ]

Front Brake Service
Brakes · Active
Open

Coolant flush
Cooling System · Active
Open

Showing 1–50 of 186
[< Previous  Next >]
```

Row actions open a 44px overflow. Focus order is search, filters, rows, pagination. Escape closes an open action menu. Keyboard users can change category and status without a pointer.

Hybrid records already stack list rows on small screens. Use that instead of a separate mobile template, unless implementation finds a concrete gap.

## Category-management wireframe

Manage-only page. Table, not cards.

```
Canned Jobs / Categories                         [New category]

Order is the library filter order. Categories organize jobs. They do not set labor rates.

Name                      Jobs    Status     Actions
Diagnostics               14      Active     Rename  Move up  Move down  Archive
Maintenance               22      Active     ...
Brakes                    9       Active     ...
Steering & Suspension     0       Active     ...
...
Other                     3       Active     ...
Courtesy inspections      2       Archived   Restore

New category
Name [________________]  [Save]
```

Reorder may be move up / move down buttons. That is keyboard-accessible and matches a small ordered list. Drag-and-drop is optional later and must not be the only reorder path.

Archive confirms: “Archive Cooling System? Existing canned jobs stay in this category and remain usable. You can restore the category later.”

Restore is refused if the display name now collides.

Job move happens on the job form:

```
Category [ Brakes v ]
Uncategorized
Diagnostics
...
Cooling System (archived)   shown when the job already has that category
```

A create-only actor does not see this control unless the owner approves category choice on first save.

## Search and filtering behavior

GET form. Server-side. Bookmarkable query string.

| Parameter | Behavior |
| --- | --- |
| `q` | Trimmed. Empty means no text filter. Search title, description, internal note, and line descriptions. Match is case-insensitive `LIKE` with `%` and `_` escaped, same as today’s `scopeSearch`. Category display name is a separate filter, not a required text match. |
| `category` | `all` (default), `uncategorized`, or a category `key`. Unknown key is ignored and treated as all, not a 500. |
| `status` | `active` (default), `retired`, `all`. `retired` and `all` require manage. Others who forge those values receive the active list, or 403 if the implementation prefers a hard reject. Recommendation: 403 on forged retired/all so the gate is testable. |
| `sort` / `dir` | Allowlist: name, category, updated, shop_order. Invalid values fall back to shop_order asc. |
| `page` | Standard paginator. Out-of-range page shows an empty page with pagination, not a 404. |

Search does not include recommendation intent, priority, prices, or labor-category names. Those are not organizational identity.

A search with a category filter searches inside that category. Clearing filters returns to Active, All categories, empty `q`.

Retired jobs never appear for non-manage browsers, including search hits.

The RO picker search stays independent and unchanged in 1b.

## Actions and empty states

| Actor | Library | Job page |
| --- | --- | --- |
| RO manage only | Browse, search, filter active jobs. Open read-only. | No edit, duplicate, retire, or categories. |
| Create only | Browse active jobs. New. Duplicate. | Read-only. Confirmation after save. No Edit. |
| Manage, no pricing | Edit structure and category. Retire/restore. Categories page. | Price fields stay non-mutable per 1a. |
| Pricing without manage | Browse. May see stored prices per current show rules. | No structural edit or category CRUD. |
| Create + manage | Full catalog authoring except money without pricing. | Existing 1a edit form plus category. |

Create-only confirmation and review remain mandatory. 1b must not add an Edit shortcut after first save.

## Settings compatibility UX

Recommended: Settings Workflow becomes a short pointer, not a second library.

```
Canned jobs are managed in the Canned Jobs library.
[Open Canned Jobs]
```

Keep the Settings POST aliases so existing bookmarks and tests that post to Settings still work. The Settings create form and per-job cards should leave the Settings page in 1b if the owner accepts that cutover. Until then, both editors must share the same writer, validation, category field, and capability gates.

User-facing Settings copy still saying Common Jobs should be aligned to Canned Jobs in the 1b implementation PR. That is product-language alignment, not a model rename.

## Visual constraints

- Tabler `page`, `page-action`, `search-filters`, `hybrid-records`, `empty-state`, `collection-summary`, Bootstrap pagination.
- No card grid, no nested panels, no badge clusters, no explanatory essay above the table.
- One status badge at most.
- Categories button is secondary. New canned job is primary.
- Do not ship the UX_CONCEPTS mockup as-is. Completeness and subtotal columns in that mockup belong to later slices, if at all.
