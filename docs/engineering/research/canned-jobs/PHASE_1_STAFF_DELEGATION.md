# Phase 1 Staff Additional Permissions

**Status:** Guardrail revision after independent CONDITIONAL PASS at `1803acba`. Not implemented.  
**Surface:** existing Staff settings (`StaffMemberController`, `resources/views/operations/settings/partials/staff.blade.php`).  
**Store:** Spatie direct user permissions (`model_has_permissions`).  
**Phase 1a exposed controls:** individual canned-job extras only.

No custom roles. No competing ACL. Role-default editing is **deferred** from Phase 1a.

## Two operations

| Operation | What it changes | Phase 1a |
| --- | --- | --- |
| Individual delegation | Direct canned-job grants on one employee | In scope |
| Role-wide policy | Permissions inherited by every member of Admin, Advisor, or Technician | Deferred |

Holding `staff.manage` plus a canned-job capability is enough to grant that same extra to **another** employee. It is not enough to reshape a role.

## Current Staff authority and escalation paths

| Fact | Evidence |
| --- | --- |
| Staff mutations require `settings.manage` then `staff.manage` | `routes/operations/settings.php` |
| Default `staff.manage` belongs only to Admin | `StaffMemberManagementTest` “staff manage capability belongs only to admin” |
| Staff UI assigns roles with `syncRoles` | `StaffMemberController::store` / `update` |
| Invite and update accept any `ArkRole::staffAssignable()` value, including Admin | `StaffMemberController` validation `Rule::in($this->staffRoleValues())`; `staff.blade.php` role checkboxes |
| `store()` calls `syncRoles` and does **not** call `guardRoleChange` | `StaffMemberController::store` |
| `guardRoleChange` only runs on update, and only blocks demoting master admin, last admin, or self-demotion from Admin | `guardRoleChange` |
| Anyone who can POST Staff update can currently promote another user to Admin | no actor-is-admin check |
| Actor can edit their own roles except the self-demotion-from-Admin case | `update` has no general self-role lock |
| Direct `staff.manage` on a non-admin is possible at the Spatie layer even though the default map does not grant it | tests use `givePermissionTo` |
| No capability checkboxes today | `staff.blade.php` |
| Master admin must keep the admin role | `StaffMemberController::guardRoleChange` |
| Actor cannot remove admin from self without another admin | same |
| Direct grants exist in tests (`givePermissionTo`) and survive additive sync | `AdditiveAuthorizationSyncTest` |
| Additive sync never revokes and never `syncPermissions` | `AdditiveAuthorizationSynchronizer` |
| Role-level durable removals | `ark_role_permission_denies` |
| `isMasterAdmin()` / owner workspace do not bypass Staff or template middleware | route `permission:` checks |
| `syncRoles` does not clear direct permissions | Spatie model permissions are independent of roles |

Today an employee cannot grant canned-job extras because the UI does not exist. Direct grants can still be written by tinker, seeders, or tests. Phase 1a must make the Staff path the only shop UI for these grants, and must reject forged Staff POSTs.

Phase 1a Additional Permissions must be assessed together with this role-assignment endpoint. A canned-job extra must not become a path to Admin.

Current default Staff maps keep `staff.manage` on Admin, so a default advisor cannot open Staff. The threat remains: a later direct `staff.manage` grant, or any future map change, would currently let a non-admin invite or promote Admin.

## Individual delegation (Phase 1a)

On each **other** staff member’s edit form, after Roles:

```
Roles
[x] Advisor

Inherited from roles (read-only)
- Repair orders manage (Advisor)
- Pricing override (Advisor)
- Canned jobs: none from role

Additional permissions
[ ] Create canned jobs
[ ] Manage existing canned jobs
[ ] Manage canned job pricing
```

Rules:

- Inherited chips list capabilities the user already has through any assigned role (`permissionsViaRoles` / role `hasPermissionTo`). Mixed roles union their inherited caps.
- Additional checkboxes toggle **direct** grants only.
- If a capability is already inherited, the extra checkbox is disabled and labeled “Included with role”. Unchecking extra must not strip a role grant.
- Saving roles uses existing `syncRoles`, plus the Admin-assignment guards below. Direct canned-job grants are applied afterward with `givePermissionTo` / `revokePermissionTo`.
- A later role change does not delete a still-valid direct grant.
- Actor cannot change their own Additional Permissions.

## Reusable assignment component

Proposed class, namespaced with existing authorization:

`App\Ark\Runtime\Authorization\StaffCapabilityDelegation`

Phase 1a responsibilities:

- Allowlist of delegable capabilities (Phase 1: the three canned-job caps).
- Read model for one user: inherited vs direct vs effective (`User::can`).
- Grant/revoke direct permission if and only if the actor may delegate that capability.

Staff controller and blade call this component. Future phases can widen the allowlist without a second ACL.

Phase 1a does **not** put role-default writes on this component. Role-default grant/revoke, including deny-row writes, stays out until a later owner/admin-authorized slice.

## Grant / revoke and escalation

Individual delegation authority in Phase 1a:

1. Actor must pass existing Staff gates: `settings.manage` and `staff.manage`.
2. Actor may delegate only allowlisted capabilities.
3. Actor may grant a capability only if the actor **holds** it effectively (`$actor->can($capability)`). An advisor who somehow received `staff.manage` still cannot grant `canned_jobs.pricing` unless they hold it.
4. Actor may revoke a **direct** grant they are allowed to delegate. They cannot use this UI to strip inherited role grants.
5. Actor cannot change their own Additional Permissions. Self-escalation is rejected with 403.
6. Actor cannot grant `settings.manage`, `staff.manage`, `pricing.override`, Admin, or any non-allowlisted capability through this section.
7. Forged POST of a non-allowlisted permission name is 403 and writes nothing.
8. Granting a capability the target already inherits is a no-op for access and must not be required.

`isMasterAdmin()` is not a bypass. A master admin who holds admin + `staff.manage` uses the same rules. Dev role pretend must not enlarge delegation.

## Role assignment hardening required in 1a

These checks belong on `StaffMemberController::store` and `update`, not only on the new extras UI:

1. Only an actor who currently has the **Admin role** may add the Admin role to anyone, including a new invite.
2. Only an Admin-role actor may remove Admin from another user. Existing last-admin / master-admin / self-demotion guards stay.
3. A non-admin actor with `staff.manage` (direct grant or future map change) may manage Advisor/Technician staff, and may not assign or remove Admin.
4. An actor may not add Admin to their own account.
5. `isMasterAdmin()` and owner workspace do not bypass these checks.

Without this, individual canned-job delegation sits next to an Admin-promotion hole. `store()` currently has no `guardRoleChange` at all.

## Deferred role-default editor

Phase 1a does **not** ship Admin/Advisor/Technician canned-job default checkboxes. A Staff manager must not be able to grant or revoke a capability for every member of a role merely by holding that capability.

If a later slice adds that editor, it requires all of:

- Actor has the Admin role.
- Actor has `staff.manage` and `settings.manage`.
- Actor holds the capability being added to a role, or is changing a default they are allowed to govern as owner/admin policy.
- Removal writes `ark_role_permission_denies` in the same transaction as `revokePermissionTo`.
- Restore deletes the deny row, then grants the role permission.
- Tests prove a Staff manager who is not Admin cannot change role defaults even if they hold `canned_jobs.create`.
- Tests prove role-default removal survives a second additive sync.

Until that authorization is implemented and tested, role defaults stay at the approved deploy map: Admin has the three capabilities; Advisor and Technician have none. Owners configure shop access by individual extras.

Deploy additive sync may still grant missing Admin defaults when no deny row exists. That is deploy policy, not a shop Staff role-default editor.

## Mixed roles

A user with Advisor + Technician inherits the union. Canned-job defaults remain empty unless Admin is also assigned. Additional Permissions can still grant create without manage, or pricing without create.

Removing Admin from a mixed user removes inherited canned-job caps that came only from Admin. Direct grants remain. Only an Admin-role actor may perform that removal.

## Additive sync interaction

| Event | Next `ark:authorization-sync-additive` |
| --- | --- |
| New capability rows missing | Created |
| Admin default missing and no deny row | Re-granted to admin role |
| Admin default revoked **with** deny row | Skipped |
| User direct grant present | Untouched |
| User direct grant revoked | Untouched; sync does not restore user grants |
| Advisor has no canned-job defaults | Sync adds nothing |

Without a deny row, revoking a **role default** is undone by the next sync. A later role-default editor must write the deny row in the same transaction as `revokePermissionTo`. Phase 1a does not expose that editor.

## Owner / master-admin access

Owner workspace and master-admin flags continue to gate owner reports and platform screens. Catalog and Staff authorization stay on capabilities. Master admin keeps the admin role, so after migration they inherit the three catalog capabilities unless a deny row removed them from admin.

## Tests required in 1a

- Advisor without Staff authority: extras POST 403; Staff role POST redirects/403.
- Staff manager grants create only; advisor can POST create and cannot PUT update.
- Staff manager without `canned_jobs.pricing` cannot grant pricing.
- Actor cannot grant self extra caps.
- Forged `settings.manage` or `staff.manage` in Additional Permissions is 403.
- Inherited admin caps cannot be removed via the extra-permission checkboxes.
- Direct `settings.manage` holder from upgrade keeps catalog access; later revoke of their direct canned-job grants is not restored by sync.
- Non-admin with `staff.manage` cannot invite or promote anyone to Admin.
- Non-admin cannot add Admin to self.
- Admin can still invite a second Admin.
- Last Admin and master Admin still cannot lose Admin.
- Role-default POST, if probed in 1a, is 404/403. No role permission row changes.
- A deny row already present is still honored by additive sync.
