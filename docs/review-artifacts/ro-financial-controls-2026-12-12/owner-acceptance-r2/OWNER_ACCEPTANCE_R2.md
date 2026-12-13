# Owner acceptance R2 — PR #373 corrections

**Captured:** 2026-12-12 (local)  
**Branch:** `feat/ro-financial-controls`  
**Worktree:** `/Users/edwardsoares/Herd/ark-core-ro-financial`  
**Production:** not used · **Deploy:** none  
**VizyPay RC (immutable):** Stancl `482cbe5a` · Core `295599dc`

## Review URLs

| Item | URL |
|------|-----|
| Login | http://ark-ro-financial.test/app/login |
| Sample RO (toolbar / line edit / deposit) | http://ark-ro-financial.test/app/repair-orders/1 |
| Invoice pay workspace | http://ark-ro-financial.test/app/repair-orders/6 |

Synthetic login: `admin@ark.test` / `password`

## Corrections verified

1. **Compact concern toolbar** — single horizontal row at 1440px (`scopeH` 32px); wrap allowed at 768px.
2. **Explicit line Edit** — pencil `data-line-edit-trigger`; row click does not open editor; Edit Part modal opened for Ignition coil.
3. **Deposit copy** — no em dashes; authorized balance / suggested / up-to-balance lines present.
4. **ARK Pay CTAs** — unconfigured self-hosted shows Not now only (no invented SaaS links); hosted boarding destinations yield Get started / Learn more / Not now; offline reader shows troubleshooting Close.
5. **Payment date authority** — cash keeps editable date; reader/keyed show “Payment date: Automatically recorded”; backend ignores client `paid_at` on live capture.

## Screenshot inventory

Paths under `browser/`:

| File | Subject |
|------|---------|
| `concern-toolbar-desktop-1440.png` | Desktop compact toolbar |
| `concern-toolbar-responsive-768.png` | Responsive wrap |
| `tax-fee-popover.png` | Tax & fee dropdown |
| `line-edit-pencil-action.png` | Pencil Edit → Edit Part |
| `deposit-collection-copy.png` | Deposit dialog copy |
| `reader-unavailable-unconfigured.png` | Reader unavailable (self-hosted) |
| `keyed-unavailable-unconfigured.png` | Keyed unavailable (self-hosted) |
| `ark-pay-onboarding-cta.png` | Hosted ARK Pay actions (injected Platform destinations) |
| `reader-offline-troubleshooting.png` | Configured processor, offline reader |
| `manual-cash-editable-date.png` | Manual cash editable date |
| `integrated-reader-automatic-date.png` | Reader automatic date |
| `integrated-keyed-automatic-date.png` | Keyed automatic date |

## Tests

```text
./vendor/bin/pest \
  tests/Feature/Operations/ConcernStatusControlsTest.php \
  tests/Feature/Operations/Payments/PaymentWorkspaceTest.php \
  tests/Unit/Operations/Payments/PaymentMethodAvailabilityTest.php \
  tests/Feature/Operations/Payments/IntegratedPaymentTimestampAuthorityTest.php \
  tests/Feature/Operations/Payments/PaymentCaptureFoundationTest.php \
  tests/Feature/Operations/Payments/PlatformTerminalCaptureTest.php
```

Result: all passed (owner-acceptance suites + Square/capture foundation).

## Release boundary

- PR #373 remains open for owner reacceptance.
- No production deployment.
- No Forward activation.
- No automatic merchant onboarding.
- Financial P1 integrity commits preserved (`39036ff6` / `c9ab9c01`).
