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

1. **Automated:** Run the product’s accessibility helper (axe via Playwright or documented equivalent) against affected screens where harness coverage exists; attach or store machine-readable output and a human-readable summary. Prefer **full-document** scans plus targeted component scans so document-level failures are not missed.
2. **Manual:** Complete the relevant sections of [ACCESSIBILITY_MANUAL_CHECKLIST.md](./ACCESSIBILITY_MANUAL_CHECKLIST.md) for changed flows (keyboard minimum; add VoiceOver/modals/calendar/reflow when those surfaces change).
3. **Regressions:** No **new** WCAG 2.2 A/AA automated violations (or equivalent manual blockers) relative to the reviewed baseline without a documented exception.
4. **Debt:** Pre-existing issues discovered while testing must be recorded (issue/debt register entry). They do not automatically fail unrelated security or operational releases, but must not be silently ignored.

## WCAG conformance vs axe impact severity

- **WCAG success criteria** (A/AA) are the acceptance target for ARK-controlled UI.
- **axe impact labels** (`critical`, `serious`, `moderate`, `minor`, or missing/unknown) are prioritization hints only.
- A new WCAG A/AA failure must be **corrected or explicitly excepted**, regardless of axe impact classification.
- Unknown-impact findings must not be silently ignored.
- Moderate and minor findings must not be silently suppressed.
- Passing automated gates supports an engineering statement that the changed UI **targets** WCAG 2.2 AA. It is **not** a public WCAG conformance claim and **not** an ADA compliance claim.

## Documented exceptions

Every accepted exception must record:

| Field | Required |
|---|---|
| Rule / criterion id | Yes |
| Screen / component | Yes |
| Rationale | Yes |
| Owner | Yes |
| Remediation tracking (issue/debt id) | Yes |
| Review / expiry date | Recommended |

Exceptions are reviewed baselines, not suppressions. Incomplete exceptions are invalid.

## Regression policy

| Situation | Policy |
|---|---|
| New WCAG A/AA failure (any axe impact, including unknown) introduced by the change | Fix before merge, or record a complete documented exception |
| Pre-existing accessibility debt unrelated to the change | Record/update debt; do **not** auto-block unrelated security or operational releases |
| Audit/report-only mode | Allowed for discovery scans; must not be treated as merge acceptance for new UI |
| Enforce mode | Required for acceptance gates that claim no new regressions |
| Suppressing/skipping axe assertions without rationale | Not allowed |
| Disabling unrelated release gates to land a11y work | Not allowed |
| “Overlay widget” or third-party paint-over “compliance” | Not allowed as remediation |

## Severity guidance (remediation priority)

Use these labels to prioritize fixes and debt. They do **not** waive WCAG A/AA failures.

- **Blocker** — User cannot complete a primary task with keyboard or AT.
- **Serious** — Major barrier; workaround is obscure or unreliable.
- **Moderate** — Impedes some users; task still possible.
- **Minor** — Nuisance or polish; low task impact.

Prioritize remediation that restores task completion.

## Evidence artifacts and safety

Prefer durable paths under review artifacts or CI outputs:

- axe JSON report + short markdown/text summary naming screen/component
- Manual checklist excerpt (pass/fail + notes)
- Links to debt issues for unresolved items

**Evidence safety**

- Use synthetic data for authenticated flows.
- Sanitize tokens, credentials, session parameters, and personal information before committing reports.
- Do not commit production customer information.
- Prefer redacted URLs in durable artifacts.

## Relationship to release states

Accessibility verification is part of feature acceptance leading to `IMPLEMENTED` / `PR OPEN` / `READY FOR RELEASE`. It does not by itself authorize production cutover. Production deploy still follows [RELEASE_PROTOCOL.md](./RELEASE_PROTOCOL.md) and production-protection rules.

Unrelated release gates (security, boundary, operational checks) remain in force.

## Claims

Passing these gates supports an engineering statement that the **changed ARK-controlled UI targets WCAG 2.2 AA**. It does **not** authorize public ADA compliance claims or full WCAG conformance marketing claims without a broader evidenced evaluation.
