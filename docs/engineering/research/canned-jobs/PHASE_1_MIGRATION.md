# Phase 1 capability migration

**Status:** Architecture plan. Not implemented.  
**Invariant:** existing authorized catalog authors keep access. Advisors and technicians do not silently gain catalog write.

## Who can edit the catalog today

Catalog CRUD is the Settings group `permission:settings.manage` around `WorkTemplateSettingsController`.

That includes:

- Users with the **admin** role (default `settings.manage`).
- Users who received `settings.manage` as a **direct** Spatie grant, including advisors used in tests (`StaffNavigationTest` “advisor with settings”).
- Any other role/user combination that currently passes `settings.manage`.

It does **not** include ordinary advisors (`repair_orders.manage` + `pricing.override`) or technicians.

## One-shot backfill (idempotent)

Phase 1a must run a dedicated backfill, not a recurring “if settings.manage then canned jobs” rule.

Suggested order on each shop database:

1. Additive sync creates the three permission rows (`ArkCapability::cases()`).
2. Grant the three capabilities to the **admin** role unless a deny row already exists.
3. For every user who **currently** has effective `settings.manage`:
   - If they inherit it from admin, step 2 already covers them.
   - Otherwise `givePermissionTo` the three canned-job capabilities as **direct** grants.
4. Record completion with an idempotent marker (migration row or `ark_authorization_backfills` key `canned_jobs.v1`). A second run does nothing.

After the marker exists:

- Later deploys still run additive sync for **missing admin role defaults**, honoring deny rows.
- Later deploys must **not** scan `settings.manage` holders again. Otherwise an owner who left Settings access in place and revoked catalog extras would get catalog access restored.

## What must not happen

| Upgrade input | Must not receive |
| --- | --- |
| Advisor with `repair_orders.manage` only | any `canned_jobs.*` |
| Advisor with `pricing.override` | `canned_jobs.pricing` or other catalog caps |
| Technician | any `canned_jobs.*` or apply |
| Customer | anything staff |

`settings.manage` after upgrade continues to mean Settings. Catalog authority is the three new capabilities. A future user who receives only `settings.manage` does not automatically receive catalog write unless an owner grants it.

## Revokes across deployments

| Revoke | Durable mechanism | Later additive sync |
| --- | --- | --- |
| Admin role loses `canned_jobs.manage` | revoke + `ark_role_permission_denies` | skipped |
| Admin role loses manage **without** deny row | none | **re-granted** (current synchronizer behavior) |
| User direct `canned_jobs.create` revoked | `revokePermissionTo` | not restored |
| User still has `settings.manage` after catalog revoke | backfill marker | not restored |

Without the one-shot marker, a settings.manage-based re-grant would undo deliberate catalog revokes. That is forbidden.

## SettingsManage audit conclusion

Migrating current SettingsManage holders is required to preserve access. The migration is safe only as a one-shot effective-permission backfill plus admin role defaults. Recurring coupling of `settings.manage` to canned-job capabilities is not acceptable.

Seed (`ArkAuthorizationSeeder::syncPermissions`) remains for fresh installs and must include the three admin defaults. Deploys stay additive.

## Schema beyond permissions

1a: permission rows + optional backfill marker. Reuse `ark_role_permission_denies`. Line identity uses existing `work_template_lines.id`. Add a concurrency token only if `updated_at` is insufficient.  
1a does not ship a Staff role-default editor. Deploy additive sync may still grant missing Admin defaults when no deny row exists.  
1b: additive category table + nullable `work_templates.category_key`.  
No rewrite of template identities or historical RO money. Identity-safe updates keep line ids; they do not recreate lines.
