# Product language (Core)

**Status:** Draft for owner review (#379). Documentation only — not a rewrite mandate.

Public Core stays **provider-neutral**. This file is the shared baseline for user-facing shop copy. Private SaaS may extend terminology for Landlord / commercial audiences; it must reference this baseline and must not require private-repo access from Core.

Canned Jobs (#378) is out of scope for this draft.

## Goals

- Prefer professional shop / automotive terminology over engineering or provider jargon.
- Prefer action-oriented labels for controls; keep state labels distinct from actions.
- Preserve financial/legal disclosures, accessibility text, validation messages, and destructive confirms.
- Require visual/context review on copy PRs — never a blanket word ban.

## Layers of language

| Layer | Audience | Examples | Rule |
| --- | --- | --- | --- |
| Customer / staff UI | Shop users | Save changes, Shop Board, Take payment | Provider-neutral; sentence case |
| Destructive / legal | Shop users | Delete permanently?, card data handling | Keep exact meaning; do not soften |
| Validation / empty / error | Shop users | Required, No repair orders match these filters | Say what failed and how to recover when practical |
| Technical admin | Install operators | SMTP host, webhook URL | Technical nouns allowed when the screen is admin-only |
| Developer identifiers | Engineers | `portal.*` routes, `Portal*` classes, env keys | Never customer copy |

## Action vs state

- **Actions** name what the control does: Save changes, Take payment, Send estimate, Cancel.
- **States** describe what is true: Waiting for customer, Offline, Authorized.
- Do not reuse an action label as a status badge.

## Sentence case and established terms

- Use sentence case for buttons, titles, and helper text unless a proper noun requires capitals (Shop Board, ARK Pay when that product name is intentionally shown).
- Prefer established automotive / shop terms: repair order (RO), estimate, concern, technician, advisor, Shop Board.
- Avoid architecture/runbook voice in UI (“projection”, “authority”, “idempotent webhook”).

## Must remain (do not “clean up”)

These classes of copy stay even when a broader language pass runs:

1. Destructive confirms that name the irreversible outcome.
2. Payment / card-data disclosures that describe who never sees PAN/CVV.
3. Validation messages tied to form rules.
4. Accessibility names, instructions, and live-region text.
5. Onboarding / gate copy that encodes a legal or commercial condition.

## Provider neutrality

- Core UI does not require naming a card processor.
- When a disclosure must describe secure fields, prefer “secure card fields” / “payment processor” over a vendor brand unless attribution is contractually required on that surface.
- Hosted SaaS certification / partner portals may name ViziPay in private Landlord surfaces; that does not change Core defaults.

## PR checklist (copy changes)

- [ ] Audience and surface identified (staff, customer portal, admin, docs).
- [ ] Action vs state labels checked.
- [ ] Destructive / payment / validation / a11y / onboarding copy preserved or explicitly justified.
- [ ] No developer identifiers leaked into UI strings.
- [ ] Visual or contextual review planned — not string-replace only.
- [ ] Canned Jobs discovery/implementation untouched unless the PR is explicitly for #378.

## Related

- Customer shell vocabulary note: [STANDARDS.md](STANDARDS.md) (Sign In / My Account / …).
- Product boundary: [docs/PRODUCT_BOUNDARY.md](../PRODUCT_BOUNDARY.md).
