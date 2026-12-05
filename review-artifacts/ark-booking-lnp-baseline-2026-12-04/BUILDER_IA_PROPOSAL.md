# Booking Builder — proposed information architecture (review only)

**No broad redesign implemented.** Conceptual groups for owner/ChatGPT review.

## Current problems (from screenshots + ADMIN_UX_FINDINGS)

- Branding & Messages mixes appearance, copy, verification language, and technical inheritance sentinels
- Scheduling lives in Booking Settings while Builder references “online request rules”
- Enablement / preview / appointment requests are easy to miss
- Hex `#14304d` / “factory navy” language is implementation detail

## Proposed navigation groups

| Group | Owner job | Backing authority |
|--|--|--|
| **Services** | Add/edit/order cards, options, approval, durations | Builder services (existing) |
| **Booking form** | Intake order, fields, Something else, questions | Builder questions + settings subset |
| **Appearance** | Inherit website brand vs simple overrides (logo/colors) | `branding_mode` + theme — no hex sentinels in UI |
| **Customer messages** | Step titles, confirmation copy; identity vs confirmation wording | `messages` / confirmation strings |
| **Scheduling** | Capacity, request vs instant, closed dates | **Link only** → Core Booking Settings |
| **Templates** | Preview before apply; never silent replace | Existing templates with safer copy |
| **Website integration** | Hosted page, embed, allowed domains | Builder website tab |

## Progressive disclosure

- Default: Services + “Preview booking page” + enablement status
- Advanced: questions, templates, embed domains, custom branding overrides
- Appointment Requests: clear shortcut to inbox (not buried)

## Verification wording fix (product)

Replace “Every booking is confirmed with a code sent by email” style claims with:

> We send a one-time code so only you can use your contact details.

Appointment confirmation remains a separate shop/staff step in request mode.

## Visual references

- Current Builder: `admin/booking-builder-desktop-1440.png`, `admin/builder-tab-*.png`
- Proposed IA (review only): `admin-proposals/proposed-services-desktop-1440.png`, `admin-proposals/proposed-appearance-messages-desktop-1440.png`
- Source wireframes: `admin-proposals/builder-ia-proposed.html`, `admin-proposals/builder-ia-appearance-messages.html`

No redesign shipped in this pass.