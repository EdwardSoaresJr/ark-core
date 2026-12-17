# Phase 1b closure

**Recorded:** 2026-12-16  
**Scope:** Architecture PR [#385](https://github.com/EdwardSoaresJr/ark-core/pull/385) and Phase 1b implementation PR [#387](https://github.com/EdwardSoaresJr/ark-core/pull/387).  
**This record is closure evidence.** It does not authorize production deploy, staging deploy, hosted image publication, live tenant migration, or a SaaS Core pin.

Canonical Core completion is not hosted availability. `lugsnplugs.arksms.com` is unchanged by this closure. `lnp.arksms.com` is an older deployment.

## Independent acceptance

| Artifact | Accepted SHA | Independent disposition |
| --- | --- | --- |
| Architecture packet | `a7c488c5593ba18b0184da7eee9ddd60072e609e` | PASS. Independent final acceptance review. |
| Phase 1b implementation | `1bd04d2c77cc6dc8e8450bf46db006bab7074a8c` | PASS. Independent final acceptance review of the corrected candidate. |

The independent acceptance review accepted those exact HEADs. It did not itself authorize merge. Merge authorization was the owner request to merge the independently accepted architecture and implementation.

## Merge order and canonical main

Architecture first, then the accepted implementation.

| Step | Result |
| --- | --- |
| Merge #385 | 2026-12-16T20:29:26Z. Merge commit `818b4601b9a2568fe912e79ed2a69ec5683e5df8`. Parents: `4e41b9f8556b8cb542117fe6db16113bbc85d9c0` and accepted architecture `a7c488c5`. |
| Merge #387 | 2026-12-16T20:29:40Z. Merge commit `635e4d4f6e18b61f2415096ce10554bc60142c13`. Parents: `818b4601` and accepted implementation `1bd04d2c`. |
| Canonical `origin/main` tip | `635e4d4f6e18b61f2415096ce10554bc60142c13` — `Merge pull request #387`. |

Both accepted SHAs are ancestors of that tip. After #385 merged, the ten overlapping architecture documents remained identical to the accepted implementation HEAD. The resulting main tree matches the accepted implementation for application, migration, route, view, and test files.

## Post-merge verification

Performed on canonical main `635e4d4f`:

| Check | Result |
| --- | --- |
| Focused post-merge suite | 183 passed, 1 skipped, 1160 assertions |
| Communications boundary script | exit 0, baseline 1934 |
| `CommunicationsBoundaryTest` | 41 passed, 84 assertions |
| Main Tests workflow | lint, security, targeted, focused, and communications-boundary succeeded |

The focused suite covers category create, rename, reorder, archive, and restore; manage and create-only duplication; explicit category assignment; bulk assignment atomicity; pricing isolation; and Phase 1a / I0 / WorkTemplate integrity. The skip is the disposable MySQL category test without `ARK_TEST_MYSQL`. That suite passed independently on the accepted implementation HEAD before merge: 1 test, 26 assertions.

## What main now contains in source

Phase 1b source is on canonical main: organizational Canned Job categories, library search and filters, category assignment, bulk category moves, archive and restore, and the Records Canned Jobs destination. Categories remain organizational. They do not control labor rates, matrices, tax, or reporting. The RO Add Work picker was not redesigned in Phase 1b.

Hosted shops are not running this source until a later authorized deploy and pin.

## Migration inventory

Fresh install, upgrade, and supported recovery run these additive migrations in order:

1. `2026_12_16_230000_canned_jobs_phase_1b_categories`
2. `2026_12_17_010000_canned_jobs_phase_1b_category_recovery`

Existing jobs stay Uncategorized. Seed inserts missing default keys only. Recovery stops on orphan `category_id` values and does not null them automatically. Details: [PHASE_1B_RECOVERY.md](PHASE_1B_RECOVERY.md).

This closure does not authorize a live migrate.

## Supported operational rollback

Data-preserving operational rollback:

1. Leave `work_template_categories` and `work_templates.category_id` in place.
2. Roll the application code back to the previous release.
3. Do not run `migrate:rollback` for the category migrations on a shop that has category rows or assignments.

The original category migration `down` removes category assignments and category definitions. Template rows and catalog money survive. That schema rollback is destructive. Recovery `down` only drops the unique position index. Do not use `migrate:fresh` on a shop.

## Remaining hosted release prerequisites

- `Prepare this for release` and a recorded artifact.
- Core image publish only from a commit reachable from `origin/main`.
- Shop `pin` set to the approved Core SHA.
- Hosted cutover only through Landlord `host/shop-release/shop-release.sh` and the `cursor-release` key, naming `lugsnplugs.arksms.com`.
- The two additive tenant migrations after a verified backup.
- The data-preserving rollback above if the application must return to the previous release.

Merging Core does not move the SaaS pin. The pin at closure remains `1b63d6d046afb95b0176d54bcd171b80dfe0b644` until a later authorized Shop change.

## Staff Management security obligation

The Staff Management administrator authorization vulnerability remains a separate restricted workstream under draft advisory [GHSA-j4f2-v95h-xcjj](https://github.com/EdwardSoaresJr/ark-core/security/advisories/GHSA-j4f2-v95h-xcjj). Phase 1b did not change Staff controllers or Staff routes. This merge does not resolve that finding. It remains a separate production-release restriction on administrator Staff writes.

## Explicit non-actions

- No production or staging deployment.
- No hosted image publication.
- No SaaS Core pin advancement.
- No live tenant migration.
- No Phase 1c application implementation.
- No freeze, unfreeze, worker stop, or host restart.

## Remaining historical packet language

Several Phase 1b packet files still describe the pre-merge review or implementation state. Those headers are historical. This closure record and the merge SHAs above are the post-merge truth for Phase 1b. Phase 1c discovery treats the merged library as current state.
