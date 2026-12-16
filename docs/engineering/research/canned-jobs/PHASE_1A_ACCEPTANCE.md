# Phase 1a implementation acceptance criteria

**Status:** Proposed for independent review. Implementation unauthorized until this packet is accepted.  
**Slice:** capability and authorization foundation only.

## Capabilities and HTTP

1. `ArkCapability` includes `canned_jobs.create`, `canned_jobs.manage`, and `canned_jobs.pricing`.
2. Settings template store requires `canned_jobs.create`. Duplicate requires `canned_jobs.create`. Update of nonfinancial fields requires `canned_jobs.manage`. Retire/restore require `canned_jobs.manage`.
3. Catalog money create/copy/change/clear requires `canned_jobs.pricing`.
4. Apply, search, and historical recall remain `repair_orders.manage`.
5. Direct HTTP without the matching capability returns 403. Hidden buttons are not the control.
6. Master admin and owner workspace flags do not bypass those routes.

## Pricing isolation

7. `pricing.override` cannot create, duplicate, save-as, or change catalog prices.
8. Create/duplicate/save-as without pricing stores null catalog money and 403s if the request tries to establish prices.
9. Manage without pricing can change title, description, hours, and quantities.
10. Manage without pricing preserves existing line prices when money fields are omitted.
11. Manage without pricing 403s a forged price change or a blank-money clear, and does not persist a mixed structural+price payload.
12. Hours/qty changes do not rewrite stored unit prices or costs.

## Delegation

13. Staff Additional Permissions shows inherited vs extra canned-job grants.
14. Extras persist as Spatie direct permissions.
15. Actor without Staff authority cannot open or POST Additional Permissions.
16. Actor cannot grant a canned-job capability they do not hold.
17. Actor cannot grant themselves extras.
18. Forged non-allowlisted permission names are 403.
19. Inherited admin catalog caps cannot be removed through the extra checkboxes.
20. Role-default removal writes `ark_role_permission_denies` and survives a second additive sync.

## Migration

21. Current admin authors still create/edit/price catalog jobs after upgrade.
22. Current direct `settings.manage` holders receive the three capabilities once.
23. Re-running backfill/sync does not restore a deliberately revoked user grant or a denied role default.
24. Advisors with only RO manage / pricing override do not gain catalog write or catalog pricing.
25. Technicians still cannot apply or edit the catalog.

## Out of 1a

Library redesign, categories, preview UI, save-as UX, Dragon Assist, package allocator, production deploy, SaaS pin.
