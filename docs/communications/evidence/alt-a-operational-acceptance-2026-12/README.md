# Alternative A — Operational acceptance environment

Date: 2026-12-08  
Integration PR: [#359](https://github.com/EdwardSoaresJr/ark-core/pull/359)  
Core candidate tip: `d242dbc05ee721aa838f1ff67d7ad03e0863c514`  
Stancl host: `/Users/edwardsoares/Herd/ark-stancl-a03-2` (Herd `ark-a03-1.test`)  
Tenant URL: https://lnpa031.ark-a03-1.test  
Tenant id: `acbe964a-abef-47ab-ac65-d129bd160052`  
Gate: `ARK_COMMS_CANONICAL_AUTHORITY=true`  
Packaging: exact `ark/core` composer pin (not source overlay)

Gate: **BLOCKED** for owner acceptance and live transport configuration.  
No production migrate / reconcile / deploy / merge.

## Check In defect

| Field | Value |
| --- | --- |
| Symptom | Check In from an unmatched conversation opened blank intake (no email/name/phone carried for email threads; phone-only unmatched omitted available contact name) |
| Classification | **Pre-existing functional defect** on `origin/main` and prior Core pin `890cacf1` (identical `VisitCheckInAction`) — **not** candidate-induced |
| Authoritative boundary | `VisitCheckInAction` → `IntakeEntryQuery::fromUnmatchedContact` → existing `operations.intake.create` query prefills |
| Correction | Carry unmatched phone, email (email-surface `thread.address`), and available contact name into Check In query params without auto-selecting a customer |
| Regression | `VisitCheckInActionTest` unmatched email + named unmatched phone cases (suite **15 passed**) |
| Hosted proof | Warranty thread Check In → `…/intake/new?email=warranty%40supplier-alt-a.test` with `initialEmail` populated; Known Multi Check In → customer_id=2 → vehicle select → POST store → **RO #2** with Known Multi + visit reason (`http/checkin-known-multi-location.txt`) |

Identified-customer Check In already carried `customer_id` on both baseline and candidate; incomplete customer address still shows the existing “Customer information needed” chip (Address) — intentional identity pressure, not a missing name/phone carry.

## Packaged host pin

| Item | Value |
| --- | --- |
| Previous Core pin | `890cacf1f507a4790fd7b3dd5b9686dd656d5a6b` |
| Current Core pin | `d242dbc05ee721aa838f1ff67d7ad03e0863c514` |
| Verify | `bash deploy/verify-ark-core-pin.sh /Users/edwardsoares/Herd/ark-stancl-a03-2` |
| Assets | `bin/build-shop-assets` after pin advance |
| Tenant migrations | `php artisan tenants:migrate` — nothing pending on acceptance tenant |
| Queues | Local `php artisan horizon` started for acceptance (not production hosts) |

### Advance / restore pin

```bash
cd /Users/edwardsoares/Herd/ark-stancl-a03-2
# Advance: set repositories[ark/core].package source+dist reference (+ composer.lock) to the Core tip
composer install --no-interaction
bash deploy/verify-ark-core-pin.sh .
bin/build-shop-assets
php artisan optimize:clear
php artisan tenants:migrate

# Restore previous candidate: set references back to 890cacf1… (or prior tip), then same install/verify/assets steps
```

Do not rsync-overlay for owner acceptance; the pin is the packaged candidate.

## Login

| Account | Email | Password |
| --- | --- | --- |
| Edward (advisor) | `edward@alt-a-acceptance.test` | `password` (or `ARK_ALT_A_ACCEPTANCE_PASSWORD` used at seed) |
| Molly (advisor) | `molly@alt-a-acceptance.test` | same |

Inbox: https://lnpa031.ark-a03-1.test/app/communications/inbox

Reseed fixtures (local/non-prod only):

```bash
cd /Users/edwardsoares/Herd/ark-stancl-a03-2
ARK_ALLOW_ACCEPTANCE_SEED=true ARK_ALT_A_ACCEPTANCE_PASSWORD=password \
  php artisan tenants:run "php vendor/ark/core/scripts/seed-alt-a-acceptance-fixtures.php" \
  --tenants=acbe964a-abef-47ab-ac65-d129bd160052
```

## Communications transport (owner actions required for live SMS/voice)

Local Herd currently:

- `MAIL_MAILER=log`, `ARK_SAAS_MAIL_DELIVERY=record` — outbound email is **recorded**, not delivered to external mailboxes
- Twilio managed credentials / shop number **not configured** for this acceptance host
- `ARK_SAAS_TEXTING_DELIVERY` / `ARK_SAAS_VOICE_DELIVERY` unset → Stancl defaults to **`record`** (no provider egress)

**Do not** point production Twilio webhooks or production shop numbers at this host.

### Owner actions to enable isolated live SMS / voice

1. Authorize a **dedicated test Twilio number** (not a production shop line) on the managed/test account.  
2. Place managed Twilio secrets only in the local Stancl secrets path (never commit).  
3. Assign the number to this synthetic acceptance shop:  
   `php artisan stancl:shop-number <shop> --assign=+1… --reason="Alt-A acceptance"`  
4. Set Twilio messaging/voice webhooks to this tenant host only (`lnpa031.ark-a03-1.test`), not production.  
5. Set `ARK_SAAS_TEXTING_DELIVERY=provider` and `ARK_SAAS_VOICE_DELIVERY=provider` locally.  
6. Set `ARK_NONPROD_ALLOWED_RECIPIENTS` to the owner’s personal test phones/emails only.  
7. Confirm OutboundSafety refuses non-allowlisted destinations before any live send.

Until those steps complete, SMS/voice/MMS/voicemail/recording **cannot** be accepted as live transport — seeded timeline fixtures remain available for UI/ownership/Check In, but they are not a substitute for transport acceptance.

Internal notes, mentions, deep links, and Check In work without provider credentials (proven below).

## Operational proofs on this packaged pin

| Scenario | Result |
| --- | --- |
| Known Multi Check In carries customer + vehicles | PASS → RO #2 |
| Warranty unmatched email Check In carries email | PASS (`http/checkin-warranty-email-url.txt`) |
| Molly mention unread without refresh + deep link | PASS (`http/notif-run.log`) — RO Team surface when hub maps to one RO |
| Inbox open/switch/older/needs timings | All **well under 500ms** (`perf/run.log`) |
| Query ceiling ≤160 | Retained (prior Alt-A perf Pest gate) |
| Horizon workers | Running locally for queue processing |

## Preventing production communications

- Keep delivery modes `record` unless owner explicitly enables provider for this host.  
- Never assign a production shop number or production webhook to `lnpa031.ark-a03-1.test`.  
- Keep `ARK_NONPROD_ALLOWED_RECIPIENTS` narrow.  
- Seed script refuses production (`ARK_ALLOW_ACCEPTANCE_SEED`).  
- Production hosts (Vultr / DigitalOcean LugsNPlugs) are out of scope for this environment.

## Required checks (#359)

Re-record after tip `d242dbc0` CI completes. Required: communications-boundary, focused, gitleaks, lint, security, targeted.  
`package` CI failure observed as runner `mysql-server` dpkg install error — **environment/CI infrastructure**, not candidate code.
