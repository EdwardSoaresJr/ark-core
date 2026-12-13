# Owner acceptance R4 — PR #373 dirty-state + payment timestamp

**Captured:** 2026-12-12 (local)  
**Branch:** `feat/ro-financial-controls`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-ro-financial`  
**Production:** not used · **Deploy:** none  
**VizyPay RC (immutable):** Stancl `482cbe5a` · Core `295599dc`

## Review URLs

| Item | URL |
|------|-----|
| Login | http://ark-ro-financial.test/app/login |
| Part dirty repro (line 77) | http://ark-ro-financial.test/app/repair-orders/16?editing_line=77 |
| Labor / prior modal regression (line 76) | http://ark-ro-financial.test/app/repair-orders/16?editing_line=76 |

Synthetic login: `admin@ark.test` / `password`

## Dirty-state root cause

Opening an existing **matrix** part line (`sellEdited: false`) ran `queuePreview(0)` → `refreshPreview` → `applyMatrixSellFromServer`, which replaced persisted `unit_price` (`99.90`) with a live matrix recalculation (`105.30`).

Dirty detection compared `defaultValue` (persisted) vs live value (repriced) and incorrectly prompted on Cancel.

Labor does not take the part/sublet preview sell-mutation path, so it did not false-positive.

Exact field: `unit_price` (Alpine `sell`).

## Correction

1. Part edit forms set `preservePersistedSell: true` for non-overridden matrix lines.
2. `applyMatrixSellFromServer` no-ops while preserved; user cost/matrix/sell edits call `releasePersistedSell()`.
3. Init still runs preview for guidance/margins without mutating persisted sell.
4. Modal re-adopts baseline on `ark-line-editor-settled` unless the advisor already typed.
5. `authoringForms()` falls back to `activeForm()` when `x-show` lags so Cancel/Escape still see real dirty state.

Supplier directory was not implemented (explicitly deferred).

## Acceptance matrix (Herd browser + CDP)

| Scenario | Result |
|---|---|
| Open existing part (line 77) and Cancel | Close, no confirm |
| Open and wait for init / preview | Clean (`unsaved: false`, sell stays `99.90`) |
| Inspect tax search / fee / breakdown | Clean |
| Change quantity | Dirty; Cancel → confirm; Reject → edits kept |
| Restore original quantity | Clean; Cancel without confirm |
| Labor open/cancel (line 76) | Clean, no confirm |
| Meaningful edit still protected | Confirm copy: `Discard unsaved changes in this form?` |

Screenshots: `r4-part-edit-clean-open.png`, `r4-labor-edit-clean-open.png` (and prior captures under this folder).

## Integrated payment timestamps

- Client `paid_at` remains ignored for live integrated captures.
- New `IntegratedPaymentConfirmedAt` prefers Platform `processor_captured_at` / `confirmed_at`.
- Fallback is confirmation-received `now()` (documented; not claimed as processor time).
- `paid_on` uses shop display timezone so delayed confirmation after UTC midnight keeps the shop business day.
- Idempotent re-apply does not rewrite an existing ledger/paid_on.
- Manual cash still accepts authorized `paid_at`.

## ARK Pay CTA

Core continues to render CTAs from Platform readiness destinations only (`boarding_url`, `learn_more_url`). Self-hosted without destinations shows Not now / no invented SaaS links. Square preserved. No Core provider-specific onboarding added; companion Stancl PR only if hosted destinations are incomplete upstream.

## Tests

```text
node --test resources/js/ark-workspace-dirty.test.js resources/js/ark-workspace-modal-dismissal.test.js
./vendor/bin/pest tests/Feature/Operations/Payments/IntegratedPaymentTimestampAuthorityTest.php
./vendor/bin/pest \
  tests/Feature/Operations/ApprovedTaxGroupHistoricalIntegrityTest.php \
  tests/Feature/Operations/FinancialHistoricalIntegrityTest.php \
  tests/Feature/Operations/FinancialTreatmentInheritanceTest.php \
  tests/Feature/Operations/RepairOrderLineEditParityTest.php \
  tests/Feature/Operations/ShopTaxJurisdictionCrudTest.php \
  tests/Unit/Operations/EstimatePricing/ShopTaxJurisdictionLibraryTest.php
```

## Release boundary

- PR #373 remains open for owner acceptance.
- No production deployment.
- No Forward activation.
- No supplier directory in this PR.
- Immutable VizyPay RC unchanged.
