# Vendor Management 1.0 — Staging release preparation

**PR:** https://github.com/EdwardSoaresJr/ark-core/pull/375  
**Core tip (merge candidate after CI green):** `f80a08c8a9369c8c0d0324505d7b2ec3ad882138`  
**Production baseline (unchanged):** Core `800d0e79` / Stancl `b11435f8`  
**VizyPay certification RC:** immutable — do not modify.  
**Forward:** do not activate.  
**Production deploy:** not authorized.

## CI regression fixed

Focused job failure `PlatformGoPayTest::hosted repair order offers the reader in take payment after go pay wiring` was **test isolation**, not a payment UI regression.

`PaymentCaptureReadinessProjection` process-memoized a prior `ready=false` from another Feature file in the focused suite. Hosted payment UI then omitted the capture form (`Take payment` / Reader). Fix: reset the memo in Feature `beforeEach` (`tests/Pest.php`) and `enableHostedPlatformPayments()`.

Known-failure baseline: removed  
`RepairOrderDefaultDepositTest::financial rail prefills suggested deposit amount` (now passing).

## Local gates (pre-push)

| Suite | Result |
| --- | --- |
| Vendor Pest + historical integrity | pass |
| Payment GoPay / Terminal / Staff / memo isolation | pass |
| Deposit prefill | pass |
| Financial JS dropdown / dirty / modal / memory + vendor selector | 27 pass |
| `assert-public-lineage` | ok |
| `assert-no-communications` | baseline exit 0 |

## Staging plan (after Core merge — no production)

1. **Stancl dependency pin update** (separate Shop change): bump Core commit pin to the merged Vendor Management SHA. Do not move production until staging verifies.
2. **Staging migrate:** run shop release migrations including `2026_12_14_120000_create_vendors_and_line_vendor_id.php` (idempotent harvest).
3. **Staging verification checklist**
   - Vendor migration counts (vendors created, lines linked, unresolved names preserved).
   - Existing supplier / `vendor_name` text intact on historical lines.
   - Part and sublet vendor selection + inline create.
   - Vendor-only edit does not reprice.
   - Directory rename does not rewrite line snapshots.
   - Square / hosted Take payment readiness on staging (Pay invoice / Collect deposit / Reader).
4. **Production:** stop until owner authorizes Deploy of the approved artifact and target.

## Inventory

Many-to-many inventory↔vendor design remains documentation-only (`FUTURE_INVENTORY_VENDOR_RELATIONSHIP.md`). No PO/receiving in this release.
