# Phase 1 implementation slices

**Status:** Historical Phase 1 slice plan. Phase 1a and Phase 1b are merged. Current closure records are [PHASE_1A_CLOSURE.md](PHASE_1A_CLOSURE.md) and [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md). Phase 1c application implementation is not authorized by this file.  
**Depends on:** I0 on main (`9001a417`). Packet on PR #383.

Each slice: Implement and PR when authorized. No deploy, no SaaS pin.

## Phase 1a — Capability and authorization foundation

**Goal:** Three capabilities, one-shot SettingsManage backfill, individual Staff extras, Admin-assignment hardening, identity-safe catalog updates, catalog visibility for catalog-only users, and server gates including duplicate/save-as pricing isolation.

**Acceptance:** [PHASE_1A_ACCEPTANCE.md](PHASE_1A_ACCEPTANCE.md)

**In 1a:**

- Capability rows and HTTP gates
- Individual Additional Permissions
- Staff role-assignment escalation fixes
- In-place line updates with stable ids
- Catalog index authorization for catalog-only users
- Settings template routes gated by canned-job capabilities
- Create/duplicate success path that does not offer edit to create-only users

**Deferred from 1a:**

- Role-default editor
- Library visual redesign and categories (1b)
- Preview/apply UX (1c)
- Save-as UX (1d), though save-as HTTP pricing isolation is specified now
- CJ-007 LaborAuthority change
- Tax-fallback rewrite
- Dragon Assist

**Migrations:** permission rows; optional backfill marker; deny rows as needed for durable role defaults already present. Line identity uses existing `work_template_lines.id`. Add a concurrency token only if `updated_at` is insufficient. No category schema required for the authorization foundation, but Settings update must already be identity-safe if 1a retargets those routes.

**Reuse:** `ArkCapability`, `config/ark-permissions.php`, `AdditiveAuthorizationSynchronizer`, `ark_role_permission_denies`, Staff controller/blade, `permission:` middleware.

**Risks:** recurring settings.manage backfill restoring revokes; self-grant; `PricingAuthority` reused for catalog; advisors gaining catalog write; role-default editor slipping in under `staff.manage`; delete-and-recreate updates; catalog-only users locked out; Admin promotion via Staff update.

**QA:** 1a acceptance list plus independent adversarial HTTP suite, URL bypass, and mixed-role checks.

## Phase 1b — Library navigation, categories, management

**Depends on:** 1a visibility contract.  
**Migrations:** category store + nullable `category_key`. Seed 12 categories.  
**Risks:** labor-category reuse; Settings/library drift.  
**QA:** uncategorized templates remain; category edits do not change labor rates; create-only users see confirmation, not an editor.

## Phase 1c — Contextual preview and apply

**Depends on:** 1b and I0.  
**Reuse:** existing calculators only.  
**Risks:** live minima (document; do not silently “fix” in a second calculator); assist POST cleanup only.  
**QA:** frozen-rate preview equals apply; live-minima example recorded; unknown cost not shown as complete $0.00.

Labor minima stamp correction is a separate review item (ADR CJ-007), not an implicit 1c rewrite. The nullable tax fallback is a separate audit. Neither authorizes a pricing-engine rewrite in 1a or 1c.

## Phase 1d — Save-as and final acceptance

**Depends on:** 1a–1c.  
**QA:** PII strip; no catalog prices without `canned_jobs.pricing`; apply still uses `ApplyWorkTemplateAction`; save-as remains create + `repair_orders.manage`.

## Out of all slices

Role-default editor until owner/admin authorization is accepted, package allocator, sublet, preferred vendors, inventory, Oil/Testing merge, Dragon Assist implementation, Business Planner, production deploy, SaaS Core pin.
