# Accessibility Release Acceptance Policy

**Canonical standard:** [ACCESSIBILITY.md](./ACCESSIBILITY.md)  
**Release procedure:** [RELEASE_PROTOCOL.md](./RELEASE_PROTOCOL.md)

This policy integrates accessibility into existing engineering and release governance. It does **not** replace security, operational, or product-boundary gates.

## When accessibility verification is required

Require applicable accessibility verification when a change:

- Adds or modifies customer-facing or staff-facing UI
- Changes focus management, modals, forms, navigation, calendars, or authentication UX
- Introduces or alters tenant-brand color application on text/controls
- Changes Sites CMS templates, booking launchers, or embed chrome ARK controls

Not every backend-only, infra, or security-hardening change needs a full a11y pass. Authors must still confirm the change does not alter UI presentation or interaction.

## Acceptance expectations for UI changes

Before merge acceptance for UI-affecting work:

1. **Automated:** Run the product’s accessibility helper (axe via Playwright or documented equivalent) against affected screens where harness coverage exists; attach or store machine-readable output and a human-readable summary.
2. **Manual:** Complete the relevant sections of [ACCESSIBILITY_MANUAL_CHECKLIST.md](./ACCESSIBILITY_MANUAL_CHECKLIST.md) for changed flows (keyboard minimum; add VoiceOver/modals/calendar/reflow when those surfaces change).
3. **Regressions:** No new **blocker** or **serious** accessibility regressions without an explicit owner waiver recorded on the PR.
4. **Debt:** Pre-existing issues discovered while testing must be recorded (issue/debt register entry). They do not automatically fail unrelated work, but must not be silently ignored.

## Regression policy

| Situation | Policy |
|---|---|
| New blocker/serious a11y regression introduced by the change | Fix before merge, or record explicit owner waiver with remediation date |
| Pre-existing accessibility debt unrelated to the change | Record/update debt; do not auto-block security or operational releases |
| Moderate/minor new issues | Fix if cheap; otherwise track with owner and severity |
| Suppressing/skipping axe assertions without rationale | Not allowed |
| Disabling unrelated release gates to land a11y work | Not allowed |
| “Overlay widget” or third-party paint-over “compliance” | Not allowed as remediation |

## Severity guidance

- **Blocker** — User cannot complete a primary task with keyboard or AT (e.g., cannot submit booking, cannot dismiss modal, focus trapped with no exit).
- **Serious** — Major barrier; workaround is obscure or unreliable.
- **Moderate** — Impedes some users; task still possible.
- **Minor** — Nuisance or polish; low task impact.

Prioritize remediation that restores task completion.

## Evidence artifacts

Prefer durable paths under review artifacts or CI outputs:

- axe JSON report + short markdown/text summary naming screen/component
- Manual checklist excerpt (pass/fail + notes)
- Links to debt issues for unresolved items

## Relationship to release states

Accessibility verification is part of feature acceptance leading to `IMPLEMENTED` / `PR OPEN` / `READY FOR RELEASE`. It does not by itself authorize production cutover. Production deploy still follows [RELEASE_PROTOCOL.md](./RELEASE_PROTOCOL.md) and production-protection rules.

## Claims

Passing these gates supports an engineering statement that the **changed ARK-controlled UI targets WCAG 2.2 AA**. It does not authorize public ADA/WCAG conformance marketing claims without a broader evidenced evaluation.
