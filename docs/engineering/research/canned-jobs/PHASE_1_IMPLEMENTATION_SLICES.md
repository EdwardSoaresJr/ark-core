# Phase 1 implementation slices

**Status:** Plan for independent review. Implementation unauthorized.  
**Depends on:** I0 on main (`9001a417`). Packet on PR #383.

Each slice: Implement and PR when authorized. No deploy, no SaaS pin.

## Phase 1a — Capability and authorization foundation

**Goal:** Three capabilities, one-shot SettingsManage backfill, Staff Additional Permissions, server gates including duplicate/save-as pricing isolation.

**Acceptance:** [PHASE_1A_ACCEPTANCE.md](PHASE_1A_ACCEPTANCE.md)

**Migrations:** permission rows; optional backfill marker; deny rows as needed. No template schema.

**Reuse:** `ArkCapability`, `config/ark-permissions.php`, `AdditiveAuthorizationSynchronizer`, `ark_role_permission_denies`, Staff controller/blade, `permission:` middleware.

**Risks:** recurring settings.manage backfill restoring revokes; self-grant; `PricingAuthority` reused for catalog; advisors gaining catalog write.

**QA:** 1a acceptance list plus independent URL bypass and mixed-role checks.

## Phase 1b — Library navigation, categories, management

**Depends on:** 1a.  
**Migrations:** category store + nullable `category_key`. Seed 12 categories.  
**Risks:** labor-category reuse; Settings/library drift.  
**QA:** uncategorized templates remain; category edits do not change labor rates.

## Phase 1c — Contextual preview and apply

**Depends on:** 1b and I0.  
**Reuse:** existing calculators only.  
**Risks:** live minima (document; do not silently “fix” in a second calculator); assist POST cleanup only.  
**QA:** frozen-rate preview equals apply; live-minima example recorded; unknown cost not shown as complete $0.00.

Labor minima stamp correction is a separate review item (ADR CJ-007), not an implicit 1c rewrite.

## Phase 1d — Save-as and final acceptance

**Depends on:** 1a–1c.  
**QA:** PII strip; no catalog prices without `canned_jobs.pricing`; apply still uses `ApplyWorkTemplateAction`.

## Out of all slices

Package allocator, sublet, preferred vendors, inventory, Oil/Testing merge, Dragon Assist implementation, Business Planner, production deploy, SaaS Core pin.
