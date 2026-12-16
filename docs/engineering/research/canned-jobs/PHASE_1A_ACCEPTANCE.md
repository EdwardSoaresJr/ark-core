# Phase 1a implementation acceptance criteria

**Status:** Guardrail revision after independent CONDITIONAL PASS at `1803acba`. Implementation unauthorized until this packet is accepted.  
**Slice:** capability and authorization foundation only.  
**Line identity:** [PHASE_1A_LINE_IDENTITY.md](PHASE_1A_LINE_IDENTITY.md)  
**Delegation:** [PHASE_1_STAFF_DELEGATION.md](PHASE_1_STAFF_DELEGATION.md)

CJ-007 stamped minima and the nullable tax fallback are **out of 1a**. Neither authorizes a pricing-engine rewrite.

## Capabilities and HTTP

1. `ArkCapability` includes `canned_jobs.create`, `canned_jobs.manage`, and `canned_jobs.pricing`.
2. Settings template store requires `canned_jobs.create`. Duplicate requires `canned_jobs.create`. Update of nonfinancial fields requires `canned_jobs.manage`. Retire/restore require `canned_jobs.manage`.
3. Catalog money create/copy/change/clear requires `canned_jobs.pricing`.
4. Apply, RO picker search, historical recall, and unknown-cost ack remain `repair_orders.manage`.
5. Catalog index/read is allowed with `repair_orders.manage` **or** any `canned_jobs.*` capability.
6. Direct HTTP without the matching capability returns 403. Hidden buttons are not the control.
7. Master admin and owner workspace flags do not bypass those routes.
8. Settings template routes are no longer `settings.manage`-only. Catalog-only managers can reach them without Settings and without `repair_orders.manage`.

## Pricing isolation and line identity

9. `pricing.override` cannot create, duplicate, save-as, or change catalog prices.
10. Create/duplicate/save-as without pricing stores null catalog money and 403s if the request tries to establish prices.
11. Updates use stable line ids. Delete-and-recreate is not an acceptable 1a update path.
12. Manage without pricing can change title, description, hours, quantities, and order.
13. Reorder keeps money on the original line id.
14. Manage without pricing preserves existing line prices when money fields are omitted.
15. Manage without pricing 403s a forged price change or a blank-money clear, and does not persist a mixed structural+price payload.
16. Duplicate, foreign, or unknown line ids fail with no write.
17. Stale concurrency token fails with no write.
18. Type change that would drop or rewrite stored money without pricing returns 403.
19. Hours/qty changes do not rewrite stored unit prices or costs.
20. Authorization failure is atomic: no header change and no line insert/delete.
21. Money cannot move from one line id onto another unless the target id already stores those exact cents.

## Individual delegation vs role-wide policy

22. Staff Additional Permissions shows inherited vs extra canned-job grants.
23. Extras persist as Spatie direct permissions on another employee.
24. Actor without Staff authority cannot open or POST Additional Permissions.
25. Actor cannot grant a canned-job capability they do not hold.
26. Actor cannot grant themselves extras.
27. Forged non-allowlisted permission names are 403.
28. Inherited admin catalog caps cannot be removed through the extra checkboxes.
29. Phase 1a ships **no** role-default editor. A forged role-default POST changes no role permissions.
30. Only an Admin-role actor may assign or remove Admin. Non-admin Staff managers cannot invite or promote Admin, including self.
31. Last Admin and master Admin guards remain.
32. Holding `staff.manage` plus a canned-job capability cannot change role defaults.
33. Additive sync still honors deny rows already present. User revokes stay revoked.

## Create-only experience

34. Create-only users review the full definition before first save.
35. After save they see confirmation that editing requires Manage. No edit action is offered.
36. Create-only users cannot PUT update, retire, or restore.

## Migration

37. Current admin authors still create/edit/price catalog jobs after upgrade.
38. Current direct `settings.manage` holders receive the three capabilities once.
39. Re-running backfill/sync does not restore a deliberately revoked user grant or a denied role default.
40. Advisors with only RO manage / pricing override do not gain catalog write or catalog pricing.
41. Technicians still cannot apply or edit the catalog.

## Adversarial suite (required)

HTTP tests, not UI-only:

- Direct catalog URL as technician, advisor, create-only, manage-only, pricing-only, `pricing.override`.
- Catalog index as manage-only without `repair_orders.manage`.
- Apply/picker as manage-only without `repair_orders.manage` still 403.
- Self extra grant; self Admin promotion; non-admin Admin invite.
- Role-default mutation attempt.
- Line identity cases in [PHASE_1A_LINE_IDENTITY.md](PHASE_1A_LINE_IDENTITY.md).
- Mixed title+forged price payload.
- Second additive sync after user revoke and after a deny row.

## Out of 1a

Role-default editor, library visual redesign, categories schema, preview UI, save-as UX, Dragon Assist, CJ-007 pricing-authority change, tax-fallback rewrite, package allocator, production deploy, SaaS pin.
