# Phase 1b acceptance, tests, performance, and sequence

**Status:** Approved Phase 1b acceptance. Independent acceptance passed and the implementation is merged. Hosted release is a later authorized step. See [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md).  
**Preserved 1a rows:** P7–P11, P17–P23, P25–P30 remain mandatory.  
**Decisions:** D1b-1 through D1b-12 are approved and are not open.

## Acceptance criteria

| ID | Case |
| --- | --- |
| B1 | Records → Canned Jobs remains the first-class destination. Catalog-only authors can open it without Settings or RO manage. |
| B2 | Library search matches title, description, internal note, and line description. `%` and `_` are literal. |
| B3 | Category filter supports All, Uncategorized, and each shop category key. |
| B4 | Default status is Active. Retired and All are manage-only. Forged retired/all returns 403. |
| B5 | Library paginates at 50, sorts alphabetically by title by default, and uses a stable secondary sort. Category, updated, and shop order remain available. |
| B6 | Create, edit, duplicate, retire, and restore remain permission-aware on desktop and mobile. |
| B7 | Empty catalog, empty category, and no-match states name the condition and a recovery action. |
| B8 | Twelve default categories exist after migrate on a fresh install and on an upgrade. Re-running migrate does not duplicate them or overwrite renamed, reordered, or archived defaults. |
| B9 | Existing canned jobs remain Uncategorized and remain usable in the library, Settings aliases, picker, and apply. |
| B10 | Upgrade does not assign categories from titles or other guessed classifications. |
| B11 | Manage may create, rename, reorder, archive, and restore categories. Keys stay stable. Seeded categories and Other may be archived. |
| B12 | Duplicate category names are rejected case-insensitively, including collisions with archived names. Uniqueness is enforced by the database. |
| B13 | Empty categories are allowed. |
| B14 | Archiving a category leaves assigned jobs usable, editable, and still assigned. Jobs remain applicable. |
| B15 | Manage may move a job between categories and back to Uncategorized, including leaving an existing archived assignment in place. |
| B16 | Category edits and bulk assignment do not change labor rates, matrices, tax, fees, reports, recommendation intent, or catalog/RO money. |
| B17 | Create-only users still review before first save and receive no post-create editor. |
| B18 | Duplicate still requires create. Without pricing the copy stores blank money. Active source category may be preselected. Archived source category defaults to Uncategorized. |
| B19 | Identity-safe updates, lock version, atomic review consume, strict money, and unknown-versus-zero rules remain intact when category is part of the write. |
| B20 | RO picker and apply still require `repair_orders.manage` and still work if category schema is absent during a rolling upgrade. |
| B21 | Settings saved-work editor is replaced by a library pointer. Legacy aliases stay capability-gated and redirect to a Canned Jobs destination. |
| B22 | Tenant A categories and assignments are invisible to tenant B, including overlapping numeric ids. |
| B23 | Desktop and mobile library use existing Tabler Records components. |
| B24 | Oil Service and Testing Package remain separate. |
| B25 | Create-only users may assign an existing active category during create and reviewed duplicate. They cannot recategorize an existing definition. |
| B26 | Review fingerprint includes category. Changing category after review invalidates confirmation. |
| B27 | If the selected category is archived between review and confirmation, no definition is created. |
| B28 | Manage bulk assignment is atomic and category-only. Page-scoped selection is a library UI behavior, not an additional authorization boundary. A manage-authorized actor may submit explicit eligible job ids. Stale or invalid selection fails with no partial write. |
| B29 | Missing category table and missing `category_id` column are handled independently. A reviewed category is not silently discarded. |
| B30 | Reserved keys `all` and `uncategorized` cannot be used as category keys. |

## Adversarial authorization test plan

HTTP feature tests. UI omission is not sufficient.

| ID | Attack | Expected |
| --- | --- | --- |
| A1 | User with none of the browse capabilities GET `/app/canned-jobs` or a job | 403 |
| A2 | Create-only GET categories page or POST a category | 403 |
| A3 | Pricing-only or RO-only POST category create/rename/archive/reorder | 403 |
| A4 | `settings.manage` without `canned_jobs.manage` POST category, recategorize, or bulk assign | 403 |
| A5 | Create-only PUT job with `category_id` | 403, no write |
| A6 | Create-only POST create with an active `category_id` after review | Allowed. Stored assignment matches the reviewed category. |
| A7 | Manage without pricing move category and also change a stored price | 403, no category write, no money write |
| A8 | `pricing.override` without catalog caps mutate category or catalog money | 403 |
| A9 | Forge `status=retired` as create-only or RO-only | 403 |
| A10 | GET retired job id as non-manage | 403 |
| A11 | Duplicate as create-only from an active category; money blank without pricing | Review required. Stored money null. Reviewed category stored. |
| A12 | Stale `lock_version` on a category-only or bulk update | Conflict, no write |
| A13 | Cross-tenant category id on a job update | 404/validation failure, no assignment |
| A14 | Replay a consumed create-review token after a category-bearing draft | 403, one definition |
| A15 | Direct Settings alias POST with create-only | Same gates as library. Redirect stays on a Canned Jobs destination. |
| A16 | Apply or picker with catalog caps and without RO manage | 403 |
| A17 | Revoked `canned_jobs.manage` after a later additive sync | Category CRUD and bulk assign still 403 |
| A18 | Category rename payload that also posts labor rate fields | Rates unchanged |
| A19 | Create-only posts an archived category on create or duplicate | Rejected. No definition, or review required with a valid selection. |
| A20 | Category changed after review, then confirmation posted | 403. No definition. |
| A21 | Category archived between review and confirmation | No definition created. |
| A22 | Duplicate from an archived source category | Copy is Uncategorized unless an active category is reviewed. |
| A23 | Simultaneous archive and new assignment on MySQL | Assignment either commits before archive or is rejected. No new assignment to a category that is archived at commit. |
| A24 | Concurrent category creates with names that differ only by case | One row. Unique `name_normalized`. |
| A25 | Bulk selection with a forged, duplicate, or unknown id | Entire operation fails. No partial assignment. |
| A26 | Bulk selection includes a stale version | Entire operation fails. No partial assignment. |
| A27 | Bulk assignment without manage | 403. No write. |
| A28 | Bulk assignment changes a line price, quantity, or recommendation field | Forbidden by construction. Those columns remain unchanged. |
| A29 | Category assignment without pricing authority changes catalog money | Money unchanged. |
| A30 | Missing table only; missing column only | Jobs remain readable as Uncategorized. Category mutation fails safely. Reviewed category is not dropped. |
| A31 | Two tenant databases with the same numeric category and template ids | Each shop sees only its own rows. |
| A32 | Legacy Settings alias success | Redirects to Canned Jobs, not Settings Workflow. |
| A33 | Pagination across two pages of equally titled jobs | No duplicate or missing ids. Filters survive. |
| A34 | Search for a literal `%` or `_` | Matches the literal characters only. |
| A35 | Retired definition through search, filter, or direct URL without manage | Not visible / 403. |

Existing Phase 1a authorization, remediation, staff-delegation, MySQL backfill, review-token, WorkTemplates, navigation, and I0 suites stay green.

## Performance considerations

- Page size 50. Do not eager-load all lines for index rows.
- Load categories once per request for filters and labels.
- Search `LIKE` on title, description, note, and line descriptions. Measure catalogs of about 100, 1,000, and 5,000 definitions. Report query counts, timings, memory, and N+1 observations from actual runs.
- Settings pointer loads no catalog rows.
- Picker remains limit 25.
- Category reorder moves one category up or down in one transaction.
- Seed twelve rows. Do not scan or rewrite templates during seed.

## Implementation sequence

1. Additive migration, idempotent default seed, models, independent `SchemaPresence` checks.
2. Category authorization and CRUD, including reserved keys and case-insensitive uniqueness.
3. Writer, review fingerprint, duplicate category rules, and locking.
4. Bulk category-only assignment.
5. Library query and Tabler UI, including bulk selection.
6. Settings pointer and legacy alias redirects.
7. Acceptance, adversarial, MySQL concurrency, isolation, and performance measurement.
8. Browser evidence. Independent implementation review. No merge, deploy, or pin from the implementation session.

## Staff management audit obligation

Phase 1b must audit Staff protections for a non-admin actor changing an administrator’s credentials, email, PIN, activation, or invitations. The confirmed Staff privilege finding remains a separate restricted remediation workstream, recorded by this acceptance obligation. Phase 1b does not silently expand into a Staff security rewrite and does not change Staff controllers or Staff routes.

## Remaining risks

| Risk | Mitigation |
| --- | --- |
| Settings/library drift | Settings pointer. One writer. |
| Labor-category reuse | Dedicated table. Isolation tests. |
| Guessed legacy classification | Null assignments. B10. |
| Rolling hosted code before tenant migrate | Independent schema checks. Jobs remain usable. |
| Search cost at thousands of jobs | Pagination and measured evidence. |
| Archive/assignment races | Shared lock order. MySQL tests. |
| Bulk selection leaking across pages | Select this page selects only the visible page. Changing search, filters, sort, or page remounts the library and clears selection. There is no select-all-results action. The write authority validates explicit ids and does not require pagination state. |

No D1b decision remains open.

Independent implementation acceptance is required before release. Do not merge, deploy, or advance the SaaS Core pin from the implementation PR.
