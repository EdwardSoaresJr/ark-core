# Phase 1c owner decisions

**Status:** Owner-accepted for Phase 1c implementation.  
**Accepted:** 2026-12-16  
**Canonical baseline:** `635e4d4f6e18b61f2415096ce10554bc60142c13`  
**Approved architecture HEAD:** `00921e87dbecf9a83f991fcfe6f96723fc265845` on PR #393.  
**This register records the implementation acceptance.** PR #393 remains unmerged at that approved HEAD.

| ID | Decision | Accepted rule |
| --- | --- | --- |
| D1c-1 | Advisor-facing copy | Use Canned Job throughout advisor-facing controls. |
| D1c-2 | Preview before apply | Complete structural preview first. Defer financial-dollar preview until a read-only, authoritative pricing path can support it. |
| D1c-3 | Apply then edit | Apply first, then edit through existing worksheet controls. |
| D1c-4 | Jobs per request | One Canned Job per application request. |
| D1c-5 | Duplicate operation | Warn when the same job is already applied to the repair order. Permit intentional duplication only after explicit confirmation. |
| D1c-6 | Recently used and frequently used lists | Defer both. |
| D1c-7 | Draft to Estimate on apply | Preserve the existing Draft-to-Estimate transition temporarily. Do not expand lifecycle behavior. |
| D1c-8 | Stale template | Reject a stale previewed template using a comprehensive server-generated fingerprint. Do not trust `lock_version` alone. |
| D1c-9 | Unwired Dragon Assist request | Remove the unwired Dragon Assist request. |

## Additional accepted rule

Unknown, invalid, or stale category filters produce an explicit unavailable state. They do not silently fall back to All. Active jobs assigned to archived categories remain selectable and visibly labeled.

## Boundaries retained

`ApplyWorkTemplateAction` remains the writer. Apply-and-detach, concern attachment, Repair Action creation, worksheet idempotency, repair order version checking, historical labor re-resolution, pricing and labor authorities, I0 integrity, tenant isolation, and existing permissions stay in place.

Phase 1d remains save-as. Phase 2 remains fixed-price packages.
