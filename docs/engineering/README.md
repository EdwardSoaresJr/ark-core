# Engineering

| File | Role |
| --- | --- |
| [ARCHITECTURE.md](ARCHITECTURE.md) | Stable architecture notes |
| [STANDARDS.md](STANDARDS.md) | Engineering standards |
| [PRODUCT_LANGUAGE.md](PRODUCT_LANGUAGE.md) | Accepted shared user-facing language baseline (#379) |
| [adr/](adr/) | Accepted decisions - do not edit; supersede |
| [TECHNICAL_DEBT.md](TECHNICAL_DEBT.md) | Known debt to retire |
| [CANONICAL_REPOSITORY.md](CANONICAL_REPOSITORY.md) | This public repository is canonical Core |
| [EMAIL_BOUNDARY.md](EMAIL_BOUNDARY.md) | Core emits typed email intents. Delivery stays outside Core. |
| [RELEASE_PROTOCOL.md](RELEASE_PROTOCOL.md) | Implement, prepare, and deploy commands. Local verification: `scripts/local-ci.sh` |
| [LOCAL_FIRST_CHECKS.md](LOCAL_FIRST_CHECKS.md) | Local equivalents of GitHub checks. Hosted operations: Landlord `docs/DEVELOPMENT_OPERATIONS.md` |
| [OPERATING_DIRECTIVE.md](OPERATING_DIRECTIVE.md) | How we work: finish, stabilize, ship |
| [ACCESSIBILITY.md](ACCESSIBILITY.md) | Canonical WCAG 2.2 AA accessibility engineering standard (A01) |
| [ACCESSIBILITY_WCAG_MAPPING.md](ACCESSIBILITY_WCAG_MAPPING.md) | Mandatory vs recommended WCAG criteria mapping |
| [ACCESSIBILITY_MANUAL_CHECKLIST.md](ACCESSIBILITY_MANUAL_CHECKLIST.md) | Repeatable manual a11y verification |
| [ACCESSIBILITY_RELEASE.md](ACCESSIBILITY_RELEASE.md) | Accessibility release acceptance and regression policy |
| [TABLER.md](TABLER.md) | Tabler UI: opt-in shell, conventions, and the per-view migration log |
| [UI_STANDARDS.md](UI_STANDARDS.md) | Canonical staff layout, components, Title Case, and remaining theme exceptions |
| [PARTS_PRICING.md](PARTS_PRICING.md) | Canonical parts pricing methods, simulation, and activation |

Confirm this tree with `./scripts/assert-canonical-core-repo.sh`. Production images require `SOURCE_COMMIT`.
