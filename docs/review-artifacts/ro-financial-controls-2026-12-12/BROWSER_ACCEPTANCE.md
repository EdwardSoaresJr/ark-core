# Browser acceptance — RO financial controls (PR #373)

**Captured:** 2026-12-12 (local)  
**Branch:** `feat/ro-financial-controls`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-ro-financial`  
**Production:** not used · **Deploy:** none

## Review URL

| Item | Value |
|------|--------|
| **Primary** | http://ark-ro-financial.test |
| **Login** | http://ark-ro-financial.test/app/login |
| **Shop settings (Tax)** | http://ark-ro-financial.test/app/settings/shop?section=financial&financial-tab=tax |
| **Sample RO workspace** | http://ark-ro-financial.test/app/repair-orders/1 |
| **Invoice capture RO** | http://ark-ro-financial.test/app/repair-orders/6 (Ready for Pickup demo RO) |
| **Estimate PDF** | http://ark-ro-financial.test/app/repair-orders/1/estimate/pdf |
| **Invoice PDF (captured)** | http://ark-ro-financial.test/app/repair-orders/6/estimate-documents/787/pdf |

Use **HTTP** for automated browser capture. `https://ark-ro-financial.test` may error in the embedded browser (Herd TLS); Herd still serves HTTPS for manual review.

## Environment approach

| Layer | Detail |
|-------|--------|
| **Herd link** | `herd link ark-ro-financial` → `/Users/edwardsoares/Herd/ark-core-ro-financial` |
| **`.env`** | Copied from `.env.example` (not main-tree `.env`). `APP_URL=http://ark-ro-financial.test` |
| **Database** | MySQL `ark_core_ro_financial` on `127.0.0.1` (Herd MySQL via TCP) |
| **Install marker** | `InstallationState::markInstalled()` after migrate (required to leave `/setup`) |
| **Assets** | `npm ci && npm run build` |
| **Seed** | `php artisan migrate:fresh --seed` + manual fixes below |

### Local seed fixes (synthetic only)

- `shop_timezone` set to `America/Denver` before `DemoWorkflowSeeder` (seeder aborted on first pass without it).
- `DemoWorkflowSeeder` and remaining demo seeders run after timezone fix.
- All seed users: `email_verified_at` set for login.
- Synthetic tax jurisdictions (CO state / Denver / RTD) added to `shop_settings.tax_jurisdictions` for jurisdiction CRUD visibility.
- Tax settings UI: Alpine `taxEnabled` was false in browser until toggled for capture (DB had `tax_enabled=true`).

## Login (synthetic)

| Role | Email | Password | Notes |
|------|--------|----------|--------|
| Owner / admin (settings + pricing) | `admin@ark.test` | `password` | `SettingsManage` + `PricingOverride` |
| Advisor (pricing, no settings) | `advisor@ark.test` | `password` | Same password; use admin for tax settings shots |

No production credentials or data were copied.

## Screenshot inventory

All paths under `docs/review-artifacts/ro-financial-controls-2026-12-12/browser/`:

| File | Subject |
|------|---------|
| `settings-jurisdictions.png` | Shop Settings → Financial → Tax Rules: jurisdiction library CRUD table + add row |
| `settings-tax-groups.png` | Same tab: tax profiles / groups (scroll includes jurisdictions + C/S Tax profile) |
| `line-edit-financial.png` | RO #1 → Edit Part (line 12): sales tax search, shop fee, tax preview / breakdown |
| `line-create-financial.png` | RO #1 → Add Part wizard step (Repair Action picker); not full compose form on this RO layout |
| `searchable-tax-dropdown.png` | Line editor: tax combobox open with filter text |
| `live-tax-preview.png` | Line editor: Non-taxable selected, tax preview $0.00 |
| `custom-tax-treatment.png` | Line editor: Custom tax treatment + jurisdiction matrix |
| `shop-fee-exclude.png` | Line editor: shop fee / custom tax (see note below) |
| `concern-override.png` | Concern-level Tax & shop fee controls (Alpine values: non-taxable + exclude fee) |
| `estimate-pdf.png` | Embedded estimate PDF with tax totals on summary pages |
| `invoice-pdf.png` | RO #6 final invoice PDF (inline viewer): approved work total $585.16, **Sales tax (parts) $23.93**, balance due |

### Not captured

_(none)_

## Manual re-check hints

1. **Tax settings:** open Tax Rules tab; if jurisdictions hidden, enable “Charge sales tax”.
2. **Line edit:** http://ark-ro-financial.test/app/repair-orders/1?editing_line=12
3. **Concern overrides:** expand **Tax & shop fee** on “Cylinder misfire”; set Sales tax / Shop fee; click **Apply to concern**.
4. **Estimate:** Print menu or `/estimate/pdf`; invoice after RO is invoice-eligible.
5. **Invoice PDF:** RO #1 stays Waiting Approval — use a **Ready for Pickup** RO (e.g. #6). Financial rail **Closeout** → **Generate Final Invoice**, then open the issued document PDF (`/estimate-documents/{id}/pdf`). Generate button may be off-viewport in the embedded browser; form POST with CSRF (same pattern as login) works if `requestSubmit` on the invoice form does not complete.

## Blockers / caveats

- **DemoWorkflowSeeder** requires `shop_timezone` on fresh DB (ShopSettingsSeeder does not set it).
- **Browser login:** password fields do not accept automated typing; login used DOM form submit (`requestSubmit` with values set in JS). Same approach may be needed for other password forms.
- **Line create parity:** concerns with Repair Actions open a **picker** before the full part compose form; full create parity is on `line-edit-financial.png` and scope-level concerns without actions.
- **concern-override.png** may not frame the concern panel prominently in viewport; DOM state was verified (non-taxable + exclude) via accessibility snapshot.
- **invoice PDF** captured on RO **#6** after issuing final invoice (document id **787** in this seed). RO **#1** remains unsuitable without advancing workflow through approval and pickup-ready status.

## Release

**IMPLEMENTED** (local review artifacts only; not deployed).