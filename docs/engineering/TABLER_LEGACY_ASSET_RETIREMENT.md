# Tabler legacy asset retirement

Tabler is the sole design system for authenticated staff screens. This document records the retirement of the legacy ARK staff theme. It does not restate the product boundary.

## Staff load path

Authenticated staff pages, including ARKademy and the inspection tablet, load:

1. `resources/css/staff-behavior.css` (ARK operational layout and behavior hooks Tabler does not provide; no Tailwind utilities or preflight)
2. `resources/css/tabler.css` (Tabler and ARK Tabler overlays)
3. `resources/js/app.js`
4. `resources/js/tabler.js`

Estimate document pages also load `resources/css/document.css`. That stylesheet is a Tailwind build scoped to `[data-document-surface]` by `resources/css/postcss-scope-document-surface.js`, so printable estimate markup stays independently branded.

`components/operations/app.blade.php` always renders the Tabler shell. There is no legacy staff layout fallback.

## Independently branded surfaces

These surfaces keep `resources/css/app.css`:

- Guest sign-in and account setup
- Customer portal and public website
- Wall and customer displays
- ARKademy printable sheet (`layouts.learn-print`)
- Cloud funnel
- Welcome page

Printable estimate and invoice PDFs keep their own document markup. Staff chrome around an estimate document uses Tabler; the document body uses `data-document-surface`.

## Retired coexistence

The following are gone from the authenticated staff application:

- `.ark-legacy` islands
- `postcss-exclude-legacy-islands`
- Legacy left-rail layout and `worksheet-island`
- Preline (`npm uninstall preline`)

`StaffUiConsistencyTest` and `TablerAssetRetirementTest` fail if a reachable staff view omits the Tabler shell, if staff Vite entries load `app.css`, if Preline returns, if retired views reappear, or if `staff-behavior.css` still carries branded or unused legacy presentation selectors.

## Retained custom styling

`staff-behavior.css` keeps styling Tabler does not provide:

- Repair-order worksheet and financial rail geometry, including `--ops-estimate-rail-width`
- Workspace modal stacking used by estimate editing
- Communications workspace layout and conversation behavior hooks such as `ops-queue-row` and `data-comms-switch`
- PartsTech, payment, inspection, VIN readback, and other specialized operational components
- ARK accent tokens consumed by the Tabler shell

Independently branded surfaces keep `app.css`. Estimate document bodies keep `document.css`. Staff pages do not load those presentation rules.

Conversation queue rows keep `ops-queue-row` hooks and render Tabler badges, list items, and buttons. Estimate document bodies keep independently branded markup; staff chrome around those documents stays Tabler.

Communications contract labels such as `Needs attention`, `Staff only`, and `Internal note` stay as specified by the communications workstream. Staff chrome around those labels uses Tabler.

## Safeguards

Run:

```bash
node --test resources/css/postcss-scope-document-surface.test.js
php artisan test --filter=StaffUiConsistencyTest
php artisan test --filter=TablerAssetRetirementTest
```

Do not reintroduce `app.css` on Tabler staff pages, `.ark-legacy` wrappers, or a legacy staff layout.
