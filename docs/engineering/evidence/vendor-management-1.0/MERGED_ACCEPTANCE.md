# Vendor Management 1.0 — Final Core merge acceptance

**Date:** 2026-12-14  
**Owner authorization:** Final Core merge of PR #375  
**Feature tip merged:** `a7563df384750031a430595e7895ee79f78e4a7b`  
**Merge commit on `main`:** `9b229261f2bf177f3b820a2bc6eba39066bc3830`  
**PR:** https://github.com/EdwardSoaresJr/ark-core/pull/375 (MERGED)

## Acceptance

Owner accepted Vendor Management 1.0 implementation and integrity hardening, including:

- Shop-scoped vendor directory and Settings CRUD
- Part/sublet searchable selection and inline create
- Historical `vendor_name` snapshot integrity
- Legacy PartsTech / dealer-quote compatibility
- Vendor-only edits do not reprice
- Focused CI isolation fix for hosted Take payment readiness memo
- Known-failure baseline cleanup for deposit prefill

Required checks were green at merge (focused, lint, security, targeted, communications-boundary, package, gitleaks). Overnight `pest` remains non-blocking.

## Boundaries honored

- No production deployment
- No payment configuration changes
- No VizyPay certification RC changes
- No Forward activation
- No inventory / purchasing implementation
- **Staging reserved for VizyPay** — do not deploy Vendor Management to staging until VizyPay work completes and the environment is released

## Next (separate)

Stancl Core pin update is prepared but **not** applied until staging is free of VizyPay hold. See `STANCL_PIN_PREP.md` and `STAGING_RELEASE_PREP.md`.
