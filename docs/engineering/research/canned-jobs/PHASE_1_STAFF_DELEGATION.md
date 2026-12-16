# Phase 1 Staff Additional Permissions

**Status:** Architecture design for independent review. Not implemented.  
**Surface:** existing Staff settings (`StaffMemberController`, `resources/views/operations/settings/partials/staff.blade.php`).  
**Store:** Spatie direct user permissions (`model_has_permissions`).  
**Phase 1 exposed controls:** `canned_jobs.create`, `canned_jobs.manage`, `canned_jobs.pricing` only.

No custom roles. No competing ACL. The assignment component is reusable later; Phase 1 does not expose other capabilities in this UI.

## Current Staff authority

| Fact | Evidence |
| --- | --- |
| Staff mutations require `settings.manage` then `staff.manage` | `routes/operations/settings.php` |
| Staff UI assigns roles with `syncRoles` | `StaffMemberController::store` / `update` |
| No capability checkboxes today | `staff.blade.php` |
| Master admin must keep the admin role | `StaffMemberController::guardRoleChange` |
| Actor cannot remove admin from self without another admin | same |
| Direct grants exist in tests (`givePermissionTo`) and survive additive sync | `AdditiveAuthorizationSyncTest` |
| Additive sync never revokes and never `syncPermissions` | `AdditiveAuthorizationSynchronizer` |
| Role-level durable removals | `ark_role_permission_denies` |
| `isMasterAdmin()` / owner workspace do not bypass Staff or template middleware | route `permission:` checks |
| `syncRoles` does not clear direct permissions | Spatie model permissions are independent of roles |

Today an employee cannot grant canned-job extras because the UI does not exist. Direct grants can still be written by tinker, seeders, or tests. Phase 1a must make the Staff path the only shop UI for these grants, and must reject forged Staff POSTs.

## Additional Permissions section

On each staff member’s edit form, after Roles:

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
- Saving roles uses existing `syncRoles`. Direct canned-job grants are applied afterward with `givePermissionTo` / `revokePermissionTo`.
- A later role change does not delete a still-valid direct grant.

Role-default configuration for the three capabilities belongs on Staff as a small Admin/`staff.manage` block: Admin / Advisor / Technician checkboxes for the three caps. Removing a default revokes it from the role **and** writes `ark_role_permission_denies`. Restoring a default deletes the deny row and grants the role permission. Phase 1 does not add a general role editor.

## Reusable assignment component

Proposed class, namespaced with existing authorization:

`App\Ark\Runtime\Authorization\StaffCapabilityDelegation`

Responsibilities:

- Allowlist of delegable capabilities (Phase 1: the three canned-job caps).
- Read model for one user: inherited vs direct vs effective (`User::can`).
- Grant/revoke direct permission if and only if the actor may delegate that capability.
- Role-default grant/revoke for allowlisted caps, including deny-row writes.

Staff controller and blade call this component. Future phases can widen the allowlist without a second ACL.

## Grant / revoke and escalation

Delegation authority in Phase 1:

1. Actor must pass existing Staff gates: `settings.manage` and `staff.manage`.
2. Actor may delegate only allowlisted capabilities.
3. Actor may grant a capability only if the actor **holds** it effectively (`$actor->can($capability)`). An advisor who somehow received `staff.manage` still cannot grant `canned_jobs.pricing` unless they hold it.
4. Actor may revoke a **direct** grant they are allowed to delegate. They cannot use this UI to strip inherited role grants.
5. Actor cannot change their own Additional Permissions. Self-escalation is rejected with 403.
6. Actor cannot grant `settings.manage`, `staff.manage`, `pricing.override`, or any non-allowlisted capability through this section.
7. Forged POST of a non-allowlisted permission name is 403 and writes nothing.
8. Granting a capability the target already inherits is a no-op for access and must not be required.

`isMasterAdmin()` is not a bypass. A master admin who holds admin + `staff.manage` uses the same rules. Dev role pretend must not enlarge delegation.

## Mixed roles

A user with Advisor + Technician inherits the union. Canned-job defaults remain empty unless Admin is also assigned. Additional Permissions can still grant create without manage, or pricing without create.

Removing Admin from a mixed user removes inherited canned-job caps that came only from Admin. Direct grants remain.

## Additive sync interaction

| Event | Next `ark:authorization-sync-additive` |
| --- | --- |
| New capability rows missing | Created |
| Admin default missing and no deny row | Re-granted to admin role |
| Admin default revoked **with** deny row | Skipped |
| User direct grant present | Untouched |
| User direct grant revoked | Untouched; sync does not restore user grants |
| Advisor has no canned-job defaults | Sync adds nothing |

Without a deny row, revoking a **role default** is undone by the next sync. Role-default UI must write the deny row in the same transaction as `revokePermissionTo`.

## Owner / master-admin access

Owner workspace and master-admin flags continue to gate owner reports and platform screens. Catalog and Staff authorization stay on capabilities. Master admin keeps the admin role, so after migration they inherit the three catalog capabilities unless a deny row removed them from admin.

## Tests required in 1a

- Advisor without extras: Additional Permissions save 403; catalog POST 403.
- Staff manager grants create only; advisor can POST create and cannot PUT update.
- Staff manager without `canned_jobs.pricing` cannot grant pricing.
- Actor cannot grant self extra caps.
- Forged `settings.manage` in Additional Permissions is 403.
- Inherited admin caps cannot be removed via the extra-permission checkboxes.
- Role-default removal writes a deny row and survives a second additive sync.
- Direct `settings.manage` holder from upgrade keeps catalog access; later revoke of their direct canned-job grants is not restored by sync.
