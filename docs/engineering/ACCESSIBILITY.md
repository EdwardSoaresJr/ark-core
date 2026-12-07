# ARK Accessibility Engineering Standard (A01)

**Status:** Adopted as engineering standard (evidence-backed conformance claims only).  
**Conformance target:** [WCAG 2.2 Level AA](https://www.w3.org/TR/WCAG22/)  
**Canonical owner:** ARK Core (`docs/engineering/ACCESSIBILITY.md`)  
**Applies to:** ARK Core, ARK SaaS (ark-stancl), ARK Sites CMS, Book APT (Classic and step-by-step), Customer Portal, hosted payment interfaces, external website integrations, WordPress booking integration.

Accessibility must ship once in platform/product surfaces and benefit all subscribers. Do not require per-tenant code forks for baseline accessibility.

## Claims policy

- Adopt WCAG 2.2 Level AA as the **technical target** for ARK-controlled UI.
- Do **not** claim ADA compliance, full WCAG conformance, or “certified accessible” without documented evidence covering the specific surface, version, and evaluation method.
- Automated checks are necessary but **not sufficient**. Manual verification remains required for keyboard, screen reader, reflow, and focus management.

## Related documents

| Document | Purpose |
|---|---|
| [ACCESSIBILITY_WCAG_MAPPING.md](./ACCESSIBILITY_WCAG_MAPPING.md) | Mandatory vs recommended criteria mapping |
| [ACCESSIBILITY_MANUAL_CHECKLIST.md](./ACCESSIBILITY_MANUAL_CHECKLIST.md) | Repeatable manual verification procedures |
| [ACCESSIBILITY_RELEASE.md](./ACCESSIBILITY_RELEASE.md) | Release acceptance and regression policy |
| [STANDARDS.md](./STANDARDS.md) | Broader engineering standards |
| [RELEASE_PROTOCOL.md](./RELEASE_PROTOCOL.md) | Cutover and release states |

Cross-repo references must point here. Do not maintain conflicting copies of this standard.

## Repository integration and ownership

| Artifact | Repository | Path | Owner |
|---|---|---|---|
| Canonical accessibility standard | ark-core | `docs/engineering/ACCESSIBILITY.md` | Core engineering |
| WCAG 2.2 AA mapping | ark-core | `docs/engineering/ACCESSIBILITY_WCAG_MAPPING.md` | Core engineering |
| Manual checklist | ark-core | `docs/engineering/ACCESSIBILITY_MANUAL_CHECKLIST.md` | Core engineering |
| Release acceptance policy | ark-core | `docs/engineering/ACCESSIBILITY_RELEASE.md` | Core engineering |
| SaaS pointer + Playwright/axe helper | ark-stancl | `docs/engineering/ACCESSIBILITY.md`, `tests/Browser/support/accessibility.ts` | SaaS engineering |
| Sites CMS pointer + CMS notes | ark-sites-cms | `docs/ACCESSIBILITY.md` | Sites CMS engineering |

Proposed rule: other repos keep **pointers only**. If guidance conflicts, ark-core wins until the Core document is intentionally revised.

## Product coverage

| Surface | Typical repository | Notes |
|---|---|---|
| ARK Core shop UI | ark-core | Standalone Core must remain operable without ARK Shop |
| ARK SaaS / Book APT / Portal / payments | ark-stancl | Shared platform UX; tenant branding must remain contrast-safe |
| ARK Sites CMS templates and chrome | ark-sites-cms / ark-sites package | Platform chrome vs tenant-authored content (see CMS section) |
| WordPress / embed / external integrations | ark-stancl + integration packages | Launchers and embeds must meet the same keyboard/name/focus rules |

## Engineering requirements (mandatory baseline)

These requirements apply to **ARK-controlled** markup, CSS, and client behavior. Tenant-authored freeform content is handled separately under CMS considerations.

### Structure and semantics

1. **Semantic HTML** — Use native elements for their purpose (`button`, `a`, `label`, `nav`, `main`, `dialog`/`role` patterns only when native is insufficient).
2. **Accessible names and descriptions** — Interactive controls must have an accessible name; icons-only controls need text alternatives.
3. **Heading structure** — One logical outline per view; do not skip levels for styling.
4. **Meaningful image text alternatives** — Decorative images empty/`aria-hidden`; informative images have concise alt text.
5. **Links and buttons** — Distinguish navigation from actions; avoid ambiguous “click here” names.

### Forms, validation, authentication

6. **Form labels and instructions** — Every input has a visible label (or durable accessible name) and needed instructions before errors.
7. **Accessible validation and error recovery** — Errors identify the field, describe the problem, and keep focus recoverable; do not rely on color alone.
8. **Accessible authentication** — Prefer cognitive-accessible auth flows; support paste/autofill; avoid inaccessible CAPTCHA as the only path when ARK controls the flow.

### Keyboard, focus, and announcements

9. **Keyboard navigation** — All interactive flows completable without a pointer.
10. **Visible keyboard focus** — Focus indicators meet contrast and are not removed without an equivalent replacement.
11. **Logical focus order** — DOM/visual order matches reading and task order.
12. **Modal focus management** — Open: move focus into the dialog; trap while open; Escape closes when expected; restore focus to the opener.
13. **Screen reader announcements** — Status, errors, and asynchronous results use polite/assertive live regions as appropriate.
14. **Accessible status and loading messages** — Loading and empty states are perceivable to AT users, not only spinners.

### Visual design, motion, and responsive behavior

15. **Text and control contrast** — Meet WCAG 2.2 AA contrast for text and meaningful UI components (see mapping).
16. **Dynamic tenant-brand color contrast** — Derived brand colors used for text/links/controls must be adjusted or paired so AA contrast is preserved (platform responsibility).
17. **Light and dark appearance** — Both supported appearances must meet the same contrast/focus rules.
18. **Responsive reflow** — Content usable at 320 CSS px width without two-dimensional scrolling for text blocks (except exempt content).
19. **Text resizing** — Content remains usable when text is resized to 200%.
20. **Touch target sizing** — Interactive targets meet minimum size/spacing guidance in the mapping.
21. **Reduced-motion preferences** — Honor `prefers-reduced-motion` for non-essential motion.

## Mandatory vs recommended

- **Mandatory:** WCAG 2.2 Level A and AA success criteria that apply to the surface (see [ACCESSIBILITY_WCAG_MAPPING.md](./ACCESSIBILITY_WCAG_MAPPING.md)).
- **Recommended:** AAA criteria and usability enhancements listed as recommended in the mapping. Recommended items improve quality but are not release blockers unless a product owner elevates them for a surface.

## Automated testing

Inventory before adding tools. Preferred stack for browser UI:

- Existing Playwright browser tests (ark-stancl / product packages).
- `@axe-core/playwright` + axe-core rules aligned to WCAG 2.2 A/AA.
- Shared helper utilities (no duplicate a11y frameworks per package).
- Local execution and self-hosted CI only.
- No paid hosted GitHub Actions requirement.
- No mandatory third-party accessibility SaaS subscription.
- Machine-readable reports (JSON) plus human-readable violation summaries that identify screen/component context.
- Full-document scans and targeted component scans.
- **Enforce** vs **audit** modes: enforce gates new WCAG A/AA failures against a reviewed baseline; audit is report-only.
- Reviewed baseline exceptions require rationale, owner, and remediation tracking. Impact labels do not waive failures.
- Configured audit URLs must hard-fail on unreachable hosts, error pages, login redirects, and missing screen markers (unset optional URLs may skip explicitly).
- Sanitize tokens, credentials, and personal information before committing reports; use synthetic data for authenticated flows.

Automated results **do not** establish WCAG conformance by themselves.

SaaS implementation details and demos live with the Playwright suite (see ark-stancl `docs/engineering/ACCESSIBILITY.md`).

## Manual verification

Use [ACCESSIBILITY_MANUAL_CHECKLIST.md](./ACCESSIBILITY_MANUAL_CHECKLIST.md) for repeatable procedures covering keyboard-only use, VoiceOver + Safari (macOS), forms, modals, calendars, validation, 200% text, 320px reflow, touch, and light/dark.

## Release governance

See [ACCESSIBILITY_RELEASE.md](./ACCESSIBILITY_RELEASE.md).

Summary:

- New or modified user interfaces require applicable accessibility verification before merge/release acceptance.
- Prevent new regressions; record existing debt; prioritize task-blocking barriers.
- Do not silently suppress violations or disable unrelated release gates.
- Existing accessibility debt must not automatically block unrelated security or operational releases, but unresolved issues require documented remediation tracking.

## ARK Sites CMS considerations

### Platform-controlled vs tenant-authored

| Layer | Owner | Requirement |
|---|---|---|
| Page templates, chrome, navigation, mobile menus, booking launchers, system forms | ARK platform | Must meet this standard |
| Tenant color selections used by platform chrome | ARK platform + authoring safeguards | Platform must keep usable contrast for chrome/components |
| Tenant page copy, uploaded images, freeform HTML/embeds | Tenant author | Platform should guide and warn; tenant remains responsible for authored content accessibility |

### Platform CMS requirements

Accessible page templates; semantic heading structure; navigation and mobile menus; links/buttons; images/alt patterns for platform media components; forms; booking launchers; embedded content wrappers (title/name, keyboard access where ARK controls the embed chrome); tenant color selections that cannot force inaccessible chrome contrast.

### Authoring safeguards (opportunities — not implemented in A01)

Documented for later work (A02+ / CMS product work): alt-text prompts, heading outline warnings, contrast warnings on theme colors, link-name linting, embed missing-title warnings, and booking launcher label checks. **Do not implement in A01.**

## Out of scope for A01

- Broad UI redesign or remediation of existing debt
- Production tenant setting changes
- LugsNPlugs CMS content edits
- Accessibility overlay widgets
- Unsupported compliance claims
- Production deploy
- Merge without owner authorization

## Proposed A02 audit scope

1. Book APT Classic (`original_v1`) and step-by-step: keyboard, focus, calendar, validation, contrast (light/dark).
2. Customer Portal authentication and primary account tasks.
3. Hosted payment / checkout confirmation surfaces ARK controls.
4. Sites CMS default templates + booking launcher chrome (platform layer only).
5. WordPress / embed booking launcher keyboard and name checks.
6. Produce a debt register with severity (blocker / serious / moderate / minor) and remediation owners — without claiming full conformance.

## Known limitations

- axe-core covers a subset of WCAG; many criteria remain manual.
- Tenant-authored CMS content and third-party embeds are outside full platform control.
- Dynamic brand colors need ongoing contrast derivation tests; visual QA still required.
- Screen reader behavior differs across VoiceOver, NVDA, and TalkBack; A01 standardizes VoiceOver + Safari on macOS as the primary manual baseline, with other AT as follow-on.
- This standard establishes process and infrastructure; it does not by itself make any live shop WCAG-conformant.
