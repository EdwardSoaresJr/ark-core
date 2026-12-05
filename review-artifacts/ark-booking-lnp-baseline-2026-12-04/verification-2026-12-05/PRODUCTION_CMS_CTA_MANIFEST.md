# Production CMS change manifest — LugsNPlugs appointment CTAs

**Status:** Prepared only. Do **not** apply to production in this assignment.  
**Local replica:** `lnpbaseline` already updated for verification (synthetic tenant).  
**Approved request-mode CTA:** `Request Appointment`  
**Instant-mode CTA (if applicable):** `Book Appointment`  
**Page heading (booking product):** `Request an appointment` (unchanged product default)  
**Submission:** `Send Request`

## Scope

Customer-facing **button / link labels** only. Do not rewrite paragraph copy, educational headings, or “How your visit works” prose that naturally says “requesting an appointment”.

## Owning system

| Surface | Owner | Change vehicle |
| --- | --- | --- |
| Sites header CTA (`ark-button__label`) | ARK Sites CMS | Edit published header layout part |
| Sites footer appointment link | ARK Sites CMS | Edit published footer layout part |
| Homepage hero / convert CTAs | ARK Sites CMS | Edit homepage `page_designs` published HTML |
| Mobile sticky `Book Now` (appointment binding) | ARK Sites CMS | Edit header layout part mobile actions |
| Service / Common Problems / Warranty / Financing page CTAs | ARK Sites CMS | Per-page `page_designs` where button labels differ |
| Core fallback nav (non-Sites tenants) | Application | Core `CustomerSurfaceNavigation` → `Request Appointment` (this release) |
| Floating embed button default | Application | SaaS `BookingProductSettings` + mode-aware embed label (this release) |
| Booking Builder custom open label | Shop setting | Leave tenant customization; only rewrite factory defaults |

## Production tables / keys (Sites)

Tenant: production LugsNPlugs (not `lnpbaseline`).

1. `sites_layout_parts` — header + footer rows  
   - Columns: `published_html` (and `draft_html` if publishing from draft)  
   - Replace label text inside appointment CTAs:
     - `Book an Appointment` → `Request Appointment`
     - `Request an Appointment` → `Request Appointment`
     - Mobile sticky `Book Now` on `data-ark-core-action="appointment"` → `Request Appointment`
2. `sites_layout_part_revisions` — only if production publishes from revision history; keep history consistent when republishing.
3. `page_designs` — homepage and any marketing page whose `published_html` contains the old button labels in `ark-button__label` or direct `<a>/<button>` text.

## Application changes already prepared (this release)

- SaaS defaults: open button `Request Appointment`; submit request `Send Request`; instant submit `Book Appointment`.
- Embed script mode-aware default when label is empty/legacy.
- Core Sites-less fallback nav label `Request Appointment`.

## Verification checklist (after production CMS publish)

- [ ] Desktop header CTA
- [ ] Mobile menu / sticky appointment action
- [ ] Homepage hero + closing convert CTAs
- [ ] Footer appointment link
- [ ] Representative service + Common Problems pages
- [ ] Warranty + financing CTAs
- [ ] Portal appointment actions (if labeled)
- [ ] Booking popup still opens from each CTA
- [ ] Instant-mode shops (if any) still show `Book Appointment`

## Out of scope

- Live production CMS mutation during this assignment  
- Marketing website redesign  
- Changing natural-language body copy  
