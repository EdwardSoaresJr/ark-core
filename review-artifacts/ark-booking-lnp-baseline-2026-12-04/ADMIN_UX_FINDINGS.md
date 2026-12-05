# Booking Builder — administrative UX findings (recommendations only)

Replica reviewed: http://lnpbaseline.ark-demo-local.test/app/booking-builder  
Evidence: `admin/*.png`

## Surfaces captured

- Booking Builder tabs: Services, Questions, Templates, Branding & messages, Website & embed
- Booking Settings (`/app/settings/booking`) — scheduling rules
- Appointments index (request inbox adjacency)
- Mobile Builder viewport

## Can a nontechnical owner manage ARK Booking?

**Mostly yes for the happy path**, with friction:

| Task | Assessment |
|--|--|
| Initial services list | Clear cards + Add form; ordering arrows present |
| Options / stages | Powerful, but Edit → stage UI is dense |
| Questions | Separate tab — good progressive disclosure |
| Templates | Helpful starters; risk of overwriting carefully tuned catalogs |
| Branding | Inherit vs custom is correct; legacy navy wording needs plain language |
| Website & embed | Necessary for external sites; jargon-heavy for shop-only Sites tenants |
| Scheduling rules | Live on Booking Settings (formerly Online Requests) — easy to miss from Builder |
| Appointment requests | Schedule/inbox adjacency works; terminology now “Appointment requests” |

## Unnecessary complexity / terminology

1. Split brain between **Booking Builder** (catalog/brand/embed) and **Booking Settings** (capacity/mode/closed dates) — keep both, but cross-link more plainly.
2. “Also change my online request rules” on templates was easy to misunderstand (now points at Booking Settings).
3. Branding radios still mention factory navy `#14304d` — keep sentinel behavior, simplify labels later.
4. Settings secondary nav still mixes product setup with operational policy.

## Progressive disclosure recommendations (do not implement yet)

1. Default Builder landing: Services + one “Preview booking page” primary action.
2. Collapse Website & embed unless the shop uses an external site / popup.
3. Keep advanced duration/approval/service-area controls available, not deleted.
4. Add an in-Builder “Appointment requests” shortcut that lands on the inbox, not only Settings.

## Owner principle

**More powerful underneath. Simpler and more beautiful on the surface.**  
No unapproved admin redesign in Phase 1C.
