# Phase 1b acceptance, tests, performance, and open decisions

**Status:** Proposed for independent architecture review and owner approval. Not an implementation authorization.  
**Preserved 1a rows:** P7–P11, P17–P23, P25–P30 remain mandatory.

## Acceptance criteria

| ID | Case |
| --- | --- |
| B1 | Records → Canned Jobs remains the first-class destination. Catalog-only authors can open it without Settings or RO manage. |
| B2 | Library search matches title, description, internal note, and line description. `%` and `_` are literal. |
| B3 | Category filter supports All, Uncategorized, and each shop category key. |
| B4 | Default status is Active. Retired and All are manage-only. |
| B5 | Library is paginated and sortable. It does not render the full catalog in one response. |
| B6 | Create, edit, duplicate, retire, and restore remain permission-aware on desktop and mobile. |
| B7 | Empty catalog, empty category, and no-match states name the condition and a recovery action. |
| B8 | Twelve default categories exist after migrate on a fresh install and on an upgrade. Re-running migrate does not duplicate them or overwrite shop edits. |
| B9 | Existing canned jobs remain Uncategorized and remain usable in the library, Settings aliases, picker, and apply. |
| B10 | Upgrade does not assign categories from titles or other guessed classifications. |
| B11 | Manage may create, rename, reorder, archive, and restore categories. Keys stay stable. |
| B12 | Duplicate category names are rejected, including collisions with archived names. |
| B13 | Empty categories are allowed. |
| B14 | Archiving a category leaves assigned jobs usable and still assigned. |
| B15 | Manage may move a job between categories and back to Uncategorized. |
| B16 | Category edits do not change labor rates, matrices, tax, reports, recommendation intent, or catalog/RO money. |
| B17 | Create-only users still review before first save and receive no post-create editor. |
| B18 | Duplicate still requires create; without pricing the copy stores blank money. Category copies with structure. |
| B19 | Identity-safe updates, lock version, atomic review consume, strict money, and unknown-versus-zero rules remain intact when category is part of the write. |
| B20 | RO picker and apply still require `repair_orders.manage` and still work if category schema is absent during a rolling upgrade. |
| B21 | Settings saved-work routes remain capability-gated and do not fall back to `settings.manage`-only. |
| B22 | Tenant A categories and assignments are invisible to tenant B. |
| B23 | Desktop and mobile library use existing Tabler Records components. |
| B24 | Oil Service and Testing Package remain separate. |

P1, P2, P5, P14, and P15 from the Phase 1 matrix are covered by B1, B8, B9, and B16.

## Adversarial authorization test plan

HTTP feature tests. UI omission is not sufficient.

| ID | Attack | Expected |
| --- | --- | --- |
| A1 | User with none of the browse capabilities GET `/app/canned-jobs` or a job | 403 |
| A2 | Create-only GET categories page or POST a category | 403 |
| A3 | Pricing-only or RO-only POST category create/rename/archive/reorder | 403 |
| A4 | `settings.manage` without `canned_jobs.manage` POST category or move job | 403 |
| A5 | Create-only PUT job with `category_id` | 403, no write |
| A6 | Create-only POST create with `category_id` | Follow the owner decision. If create assignment is not approved: ignore or 403, store null. |
| A7 | Manage without pricing move category and also change a stored price | 403, no category write, no money write |
| A8 | `pricing.override` without catalog caps mutate category or catalog money | 403 |
| A9 | Forge `status=retired` as create-only or RO-only | 403 |
| A10 | GET retired job id as non-manage | 403 |
| A11 | Duplicate as create-only; source category copies; money blank without pricing | 302/review, stored money null |
| A12 | Stale `lock_version` on a category-only update | conflict, no write |
| A13 | Cross-tenant category id on a job update | 404/validation failure, no assignment |
| A14 | Replay a consumed create-review token after a category-bearing draft | 403, one definition |
| A15 | Direct Settings alias POST with create-only | same gates as library |
| A16 | Apply or picker with catalog caps and without RO manage | 403 |
| A17 | Revoked `canned_jobs.manage` after a later additive sync | category CRUD still 403 |
| A18 | Category rename payload that also posts labor rate fields | category write ignores or rejects extra financial fields; rates unchanged |

Existing Phase 1a authorization, remediation, staff-delegation, MySQL backfill, and review-token suites stay green.

## Performance considerations

- Paginate the library. 50 rows is the recommended page size. Do not eager-load all lines for index rows.
- Category labels come from a small shop-local table. Load active categories once per request for the filter. Include the current archived category when filtering or displaying assigned jobs.
- Search `LIKE` on title, description, note, and line descriptions is acceptable for hundreds to low thousands of jobs per shop. Measure before adding full-text search or a search engine.
- If line search needs a join or `whereHas`, keep the query paginated and indexed by `work_template_id`.
- Settings Workflow must stop loading every template with lines if that page remains a daily editor. The recommended pointer page loads no catalog rows.
- Picker remains limit 25. 1b must not make picker search unbounded.
- Category reorder writes a small position list in one transaction.
- Seed twelve rows. Do not scan or rewrite templates during seed.

## Implementation sequence

Only after owner approval and independent architecture review:

1. Additive migration, idempotent default seed, models, `SchemaPresence` fallback.
2. Category authorization and CRUD, including rename, reorder, archive, restore, uniqueness.
3. Writer/create/update/duplicate category persistence under the approved assignment rule, with lock version and review fingerprint updates.
4. Library query: search, filters, sort, pagination.
5. Library and category UI using existing Tabler collection components. Desktop and mobile.
6. Settings compatibility: pointer or dual editor per owner decision. Keep aliases.
7. Adversarial and financial-isolation tests. Extend WorkTemplates, navigation, and 1a suites.
8. Independent implementation review. No deploy. No pin.

Do not start 1c preview/apply or 1d save-as in the same implementation PR unless a later owner request expands the slice.

## Open architectural decisions requiring owner approval

Recommendations are not approvals.

| ID | Decision | Recommendation | Alternative |
| --- | --- | --- | --- |
| D1b-1 | Settings saved-work editor | Replace the Settings create/list/edit UI with a library link in 1b. Keep POST aliases. | Keep the Settings editor as a second UI through 1b and retire it later. Higher drift risk. |
| D1b-2 | Template category column | Nullable `category_id` FK plus immutable category `key`. URL filters use `key`. | Store `category_key` on templates as the earlier packet illustration. |
| D1b-3 | Create-only category on first save | Keep the accepted matrix: create-only jobs save Uncategorized; manage files them later. | Allow category choice on the reviewed create draft so advisors can file a new job once. Later recategorize still requires manage. |
| D1b-4 | Name uniqueness | Case-insensitive unique among active and archived categories. | Allow archived names to be reused. Restore then needs a rename step. |
| D1b-5 | Completeness / price columns | Defer to 1c. 1b columns are name, category, status, updated, actions. | Show non-financial line counts only. |
| D1b-6 | Picker category filter | Leave picker unchanged in 1b. | Add category filter to the RO picker in 1b. That starts application UX early. |
| D1b-7 | Job reorder chrome | Keep stored `position` and sortable shop order. No drag-and-drop in 1b. | Add manage-only job reorder in 1b. |
| D1b-8 | Bulk move | Single-job move on the edit form. | Bulk select and move on the library. |
| D1b-9 | Page size | 50 | 24, matching Customers/ROs. |
| D1b-10 | Category hard delete | Archive only. No hard delete in 1b. | Allow delete only when job count is zero. |
| D1b-11 | Default sort | Shop order, then title. | Alphabetical title. |
| D1b-12 | System category archive | Allow archive of a seeded category, including Other. | Pin Other as non-archivable. |

## Risks and unresolved questions

| Risk | Mitigation |
| --- | --- |
| Settings/library drift | One writer. Owner decision D1b-1. |
| Labor-category reuse | Dedicated table. Isolation tests. |
| Guessed legacy classification | Null assignments. Explicit test B10. |
| Rolling hosted code before tenant migrate | `SchemaPresence` fallback. Jobs remain usable. |
| Search cost at thousands of jobs | Pagination and later measurement. |
| Create-only filing gap if D1b-3 stays manage-only | Document the extra manage step. Do not silently grant assignment. |
| Review fingerprint drift if category is added after review | Include category in the reviewed payload when assignment is allowed. |
| Packet headers still say implementation unauthorized | Treat merge SHAs in PHASE_1A_CLOSURE as current 1a truth. |

Unresolved until owner approval: D1b-1 through D1b-12.

Stop after discovery. Independent architecture review and owner approval are required before implementation.
