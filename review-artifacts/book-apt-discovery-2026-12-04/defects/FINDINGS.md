# Findings — confirmed vs enhancements

## Confirmed defects / gaps (verified locally or in code)

1. **Dual public surfaces can confuse product language.** Hosted shops get ARK Shop Book APT; standalone Core keeps a separate lead form at `/book`. Staff and docs must not treat them as one UX. (Architecture fact; risk if marketing assumes Shop UX everywhere.)
2. **Empty Book Service Builder catalog = degraded Book APT.** Local PublicDemo had `enabled=true` but **0 services** before discovery seeding; UI offered only “Something else.” Shops can appear “broken” without template/services.
3. **SEO metadata gap on `/book`** (from website handoff): missing meta description/canonical while sitemap-listed. Still present as a Book APT acceptance concern.
4. **Marketing ↔ booking chrome mismatch.** Book APT uses Core customer shell + product header; LugsNPlugs marketing CMS chrome differs (handoff). Not a runtime failure; product acceptance risk for brand continuity.
5. **Verification cooldown friction.** “Wait a moment before requesting another code” (≈30s) with little progressive guidance — observed during multi-flow capture.
6. **New online bookings do not create/link Customer/Vehicle records automatically.** Requests store contact + vehicle notes; `customer_id`/`vehicle_id` null for new customers until staff intake/schedule linking. Expected by design, but operationally easy to misread as “data loss.”
7. **Lead model stores `contact_name` (not separate first/last columns).** Check-In splits via `LeadContactNameParser` / `IntakeEntryQuery::fromLead` — works after #317, but any path that only passes `?phone=` without lead context can still look like the old defect.

## Previously reported defect — status

| Defect | Status |
| --- | --- |
| Check-In: phone transferred but first/last names did not (web lead) | **Fixed** in Core [#317](https://github.com/EdwardSoaresJr/ark-core/pull/317). Re-verified locally: lead intake prefilled First=`Morgan`, Last=`Mobile`, Phone. |

## Not confirmed as regressions

- `BookAppointmentProductTest` 422s on demo-comms worktree (host mismatch) — env issue until re-run on matching harness.
- Instant/confirmed booking mode — not exercised end-to-end in this discovery (shop left in `request` mode). Present in code/docs.
- Technician-level availability engine — not implemented as a separate engine; capacity/concurrency/bays exist in Core scheduling policy.

## UX friction (enhancement candidates, not classified missing)

- All wizard steps exist in DOM; progress is step-gated in JS (works) but long pages may confuse assistive tech if hidden steps are announced.
- Dark appearance: white inputs on dark booking card; product header navy may clash with LugsNPlugs goldenrod marketing tokens.
- “Drop off / Wait / Need a ride” visit question vs schedule “Flexible” period — customers may not distinguish preference vs confirmation.
- Returning-customer path still requires verification code every visit (Core #144 open: portal session reuse).
- Mobile mechanic first-class workflow still tracked as Stancl #95 (templates exist; not a separate product mode).
