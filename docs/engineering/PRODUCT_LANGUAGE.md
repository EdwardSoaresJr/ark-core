# Product language (Core)

**Status:** Accepted (#379 / #380). Documentation standard — not a rewrite mandate.

Public Core stays **provider-neutral**. This file is the shared baseline for user-facing shop copy. Private SaaS may extend terminology for Landlord / commercial audiences; it must reference this baseline and must not require private-repo access from Core.

## Scope

- Applies to user-facing Core copy (staff UI, customer portal, and public shop surfaces shipped in this repository).
- Does **not** authorize a blanket string rewrite. Each copy change needs its own reviewed PR.
- Issue-specific temporary exclusions belong in PR descriptions or evidence notes — not in this permanent standard.
- Separate product workstreams keep their own implementation PRs; this file does not schedule or block them.

## Goals

- Prefer professional shop / automotive terminology over engineering or provider jargon.
- Prefer action-oriented labels for controls; keep state labels distinct from actions.
- Preserve financial/legal disclosures, accessibility text, validation messages, and destructive confirms.
- Require visual/context review on copy PRs — never a blanket word ban.
- Respect established UI proper names and existing localization keys; do not force casing churn for its own sake.

## Audiences

| Audience | Surface | Guidance |
| --- | --- | --- |
| Staff | Operations / Shop Board / RO workspace | Shop terminology is appropriate (repair order, estimate, concern). |
| Customer portal | Customer-facing pages | Avoid internal jargon (prefer “your repair” / plain language over “RO #…” unless the customer already sees that identifier). |
| Technical admin | Install / operator settings | Technical nouns allowed (SMTP host, webhook URL). |
| Engineers | Code, routes, env keys | Never customer or staff copy. |

## Layers of language

| Layer | Audience | Prefer | Avoid |
| --- | --- | --- | --- |
| Staff UI | Shop users | Save changes, Take payment, Shop Board | Implementation commentary (“writes to the authority”) |
| Customer portal | Customers | Sign in, My vehicles, Pay now | Staff-only abbreviations as the primary label |
| Empty states | Same as surface | What is empty + next step (“No repair orders match these filters.”) | Blank panels with no recovery hint |
| Errors | Same as surface | What failed + how to recover when true | Stack traces, provider codes as the only message |
| Page intros | Same as surface | One short purpose line when needed | Redundant restatement of the nav title |
| Destructive / legal | Shop users | Exact irreversible outcome | Softened wording that hides risk |
| Developer identifiers | Engineers | `portal.*`, `Portal*`, env keys in code only | Leaking into `__()` strings |

## Action vs state

- **Actions** name what the control does: Save changes, Take payment, Send estimate, Cancel.
- **States** describe what is true: Waiting for customer, Offline, Authorized.
- Do not reuse an action label as a status badge.

## Prefer / avoid examples

| Prefer | Avoid |
| --- | --- |
| Save changes | Update the record in storage |
| No appointments today. Schedule one to get started. | No data. |
| Card form could not load. Try again or use another payment method. | Error: adapter_missing |
| (no intro — title already clear) | “This page lets you manage appointments. Use the form below to manage appointments.” |
| My repairs (customer) | RO queue (customer primary chrome) |

## Established names and casing

- Keep established product names and casing already shipped (Shop Board, ARK Pay when intentionally shown).
- Staff UI labels, navigation, buttons, field labels, tabs, and section headings use Title Case. See [UI_STANDARDS.md](UI_STANDARDS.md).
- Explanatory prose, customer-portal copy, and helper text stay in sentence case.
- Do not apply CSS `text-transform` to force capitalization.

## Must remain (do not “clean up”)

1. Destructive confirms that name the irreversible outcome.
2. Payment / card-data disclosures that describe who never sees PAN/CVV.
3. Validation messages tied to form rules.
4. Accessibility names, instructions, and live-region text.
5. Onboarding / gate copy that encodes a legal or commercial condition.

## Provider neutrality

- Core UI does not require naming a card processor.
- When a disclosure must describe secure fields, prefer “secure card fields” / “payment processor” over a vendor brand unless attribution is contractually required on that surface.
- Private Landlord / partner certification surfaces may use commercial product names in SaaS; that does not change Core defaults.

## PR checklist (copy changes)

- [ ] Audience and surface identified (staff, customer portal, admin, docs).
- [ ] Action vs state labels checked.
- [ ] Destructive / payment / validation / a11y / onboarding copy preserved or explicitly justified.
- [ ] No developer identifiers leaked into UI strings.
- [ ] Established proper names / localization respected (no casing-only churn).
- [ ] Visual or contextual review planned — not string-replace only.

## Related

- Customer shell vocabulary note: [STANDARDS.md](STANDARDS.md) (Sign In / My Account / …).
- Product boundary: [docs/PRODUCT_BOUNDARY.md](../PRODUCT_BOUNDARY.md).
- How we work: [OPERATING_DIRECTIVE.md](OPERATING_DIRECTIVE.md).
