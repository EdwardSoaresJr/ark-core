# Alternative A — DEPLOYED AND HEALTHY

**Cutover:** 2026-12-09T13:07Z–13:12Z UTC  
**Host:** `ark-saas-prod-1` (`165.22.174.183`) `/var/www/ark-stancl`  
**Public:** `lugsnplugs.arksms.com`

## Live revisions

| Item | Value |
| --- | --- |
| Stancl HEAD | `ecca208be4c0b72bc5c632608993ed8cd5ccacc6` |
| Core pin | `531e2aa37f1bbb718c1db70fef2f29100f6dc536` |
| Pin verify | `ark/core contents match lock` during deploy |
| Activation | `ARK_COMMS_CANONICAL_AUTHORITY=true` |
| Allowlist | `ARK_COMMS_CANONICAL_AUTHORITY_TENANTS=5a2384d9-0669-46eb-b747-2b851cb46262` |
| Cached config | master=true; tenants=`["5a2384d9-…"]` |

## Pre-cutover gates

| Gate | Result |
| --- | --- |
| Migration rehearsal ≡ approved Core migration hashes | Pass |
| Stancl GHA failures | Infrastructure billing only; local gates Pass |
| Artifact / pin / pending migrations | Pass |
| Env preserve | `/var/backups/ark-stancl/env-preserve-pre-ecca208b-20261209T130705Z.env` |
| Pre-deploy encrypted backup | `/var/backups/ark-stancl/ark-stancl-20261209T130714Z.tar.gz.gpg` (integrity verified by deploy) |

## Migrations

Additive Stage-1 applied to all five opened shops:

- `2026_12_08_100000_add_conversation_canonical_authority`
- `2026_12_08_110000_add_conversation_binding_active_slot`

LugsNPlugs row counts unchanged vs rehearsal baseline: conversations 946, messages 2504, call_sessions 2198, attachments 47, recordings 4, bindings 0. Self/orphan redirects 0.

## Tenant isolation

| Tenant | Gate |
| --- | --- |
| LugsNPlugs `5a2384d9-…` | **ON** |
| Amaya `8adf97fd-…` | OFF |
| Demo `9fa2da23-…` | OFF |
| Checkmate `bb20cdc9-…` | OFF |
| MV Workshop `bb3110d8-…` | OFF |
| No tenant context | OFF |

## Health

- `lugsnplugs.arksms.com/up` 200; demo/checkmate/amaya/mvworkshop `/up` 200; central `/up` 200  
- nginx, php8.4-fpm, horizon, reverb: active; `Horizon is running`  
- cron present; outbound-safety preflight ok after activate  
- `/app/communications`, `/app/communications/inbox`, `/app/check-in` → 302 (auth)  
- Provider env keys preserved (managed Twilio / mail / voice delivery present)  
- No php-fpm/horizon/reverb journal errors in cutover window; failed_jobs in last 15m = 0  

## Rollback

```bash
# Application rollback (additive schema retained)
bash /var/www/ark-stancl/deploy/deploy.sh 4f1fdeb6b18782cc1b70cba42174bbaf0eb30231
# Optional: restore pre-activation .env from
# /var/backups/ark-stancl/env-preserve-pre-ecca208b-20261209T130705Z.env
# Or gate off: ARK_COMMS_CANONICAL_AUTHORITY=false + optimize + reload workers
```

## Live operational acceptance

Automated post-cutover stack checks: **Pass**.  
Owner live Inbox / SMS / warranty acceptance (authenticated UI): **pending owner walkthrough** — routes and auth gates respond; no synthetic lead/form tests performed.
