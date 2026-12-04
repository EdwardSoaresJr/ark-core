# Book APT handoff observations (read-only)

These notes are inputs for the upcoming Book APT project. **No Book APT changes were made.**

## Entry points observed

Sitewide marketing CTAs resolve to `https://lugsnplugs.com/book` (HTTP 200), including:

- Header “Book an Appointment”
- Homepage / service / warranty / contact CTAs (“Request an Appointment”, “Book Now”)
- Mobile sticky “Book Now”

## Current `/book` surface

| Check | Result |
|--|--|
| HTTP | 200 |
| H1 | “Request an appointment” |
| Meta description | Missing |
| Canonical | Missing |
| In sitemap | Yes |
| Deep multi-step flow | **Not exercised** (no appointments created) |

Chrome/header treatment differs from marketing CMS pages (expected app shell). Treat marketing ↔ booking visual continuity as a Book APT acceptance concern.

## Portal boundary (related, not Book APT)

- `/portal` and `/portal/access` return 200
- `robots.txt` disallows `/portal/`
- Titles are generic; no marketing meta/canonical
- Sign-in was **not** authenticated

## Recommended Book APT backlog (non-blocking for website acceptance)

1. Add SEO metadata + canonical for `/book` if it remains publicly linked/sitemap-listed.
2. Align booking chrome with marketing brand tokens where practical.
3. Verify mobile sticky “Book Now” deep-links into the correct first step.
4. Confirm SMS/tel CTAs remain separate from booking completion paths.
5. Accessibility pass on multi-step booking controls after website P1 mobile sticky padding is addressed.

## Explicit non-actions this audit

- No appointment created
- No verification codes requested
- No booking step progression beyond the landing view
- No Book APT redesign proposals beyond handoff notes
