# Inbox performance recovery — DEPLOYED AND HEALTHY

**Completed:** 2026-12-09T18:20Z UTC  
**Host:** `ark-saas-prod-1` (`165.22.174.183`) `/var/www/ark-stancl`  
**Shop:** `lugsnplugs.arksms.com`

## Live revisions

| Item | Value |
| --- | --- |
| Core | `9517196346ff9e716ef0421900ccef1d14e4a22d` (PR #361) |
| Stancl | `d01b4315c8642c75e2c1664b1797b03d8a4c4bed` (PR #525) |
| GHCR | `ghcr.io/edwardsoaresjr/ark-core@sha256:82d0d1f6a3f59fce0d94c3c629d879f7b845671bfd364764dacdf8f7e6f1ca9a` |
| Previous Stancl | `5412aa35617579b843cc0e98ba53a0b15ab6a90e` |
| Previous Core pin | `215bd9947bc7ee56d3ce685346662a67507d84bc` |
| Activation env | **preserved** (`true` + LNP UUID only) |
| Pre-deploy backup | `/var/backups/ark-stancl/ark-stancl-20261209T181216Z.tar.gz.gpg` (verified) |
| Env preserve | `/var/backups/ark-stancl/env-preserve-pre-inbox-perf-20261209T181216Z.env` |

## Regression before release

| Gate | Result |
| --- | --- |
| Membership equivalence | old=new=819; only_old=0; only_new=0; **13** phone-only hubs preserved |
| Pest (InboxActivitySemantics + Performance + Stage2 + Init) | **37 passed** |
| Core PR #361 CI | lint/security/targeted/focused/communications-boundary/gitleaks **pass** |
| Stancl local: verify-ark-core-pin | **OK** |
| Stancl local: shop-archive | **18 OK** (1 skipped) |
| Stancl local: Sites PHPUnit | **225 OK** (GHA billing-blocked; Playwright local tooling fail unrelated to pin) |

No canonical re-init. No historical mutation. Migrations: none.

## Production before → after (warm projection)

| Path | Before p50 | After p50 | After p95 |
| --- | ---: | ---: | ---: |
| Inbox list (all) | **4343 ms** | **452.8 ms** | 478.6 ms |
| Needs attention | (same class) | **424.2 ms** | 476.9 ms |
| Open Garrett | ~4500 ms class | 719.7 ms | 757.5 ms |
| Switch Bradt | ~4500 ms class | 800.0 ms | 939.7 ms |
| Channel SMS | — | 538.6 ms | 564.9 ms |

List / Needs restore **sub-500ms** warm projection. Open / switch / channel-SMS remain above the 500ms ceiling (still ~6× faster than pre-fix list path); residual cost is PHP + list rebuild on every selection (~180 queries on open), not the removed correlated phone EXISTS.

## Canonical / isolation acceptance

| Check | Result |
| --- | --- |
| Posson / Bradt / Garrett | **once each** (938 / 954 / 1049); phone siblings hidden |
| Garrett | open / shop; in Needs |
| Redirects / bindings / messages | 263 / 1334 / 2506 (no init rerun) |
| Lane counts | needs 248, waiting 24, resolved 547, all 819 |
| Demo / Checkmate | gate **OFF**, bindings 0, redirects 0 |
| `/up` | lugsnplugs + sibling shops **200**; Horizon/Reverb active |

## Rollback

```bash
bash /var/www/ark-stancl/deploy/deploy.sh 5412aa35617579b843cc0e98ba53a0b15ab6a90e
```

Restores prior Core pin `215bd994…`. Does not discard redirects/bindings. Do not `migrate:rollback`.
