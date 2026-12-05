# LugsNPlugs website baseline — local restore record

## Authoritative baseline

| Item | Value |
|--|--|
| Baseline ID | `lnp-baseline-revision-website-final-acceptance-20261204T202058Z` |
| Archive SHA256 | `6b38019758ed839ef3901ff00694508323e7ff35473ff6bf1ecd8c42ba911987` |
| data.json SHA256 | `c92763944e29b39ddf5c86a3c96c45c9cfde3694e5baba128f1cf5aef5c600f9` |
| Compatible app revision (archive) | `5c01b913071aedf44b8afccdf5a5c9bb69f43fbc` |
| Final production evidence | `213c40054f66c16bbf0191bd5bfdd5ce43e5ab93` |
| Newer owner-accepted baseline? | **No** — final-acceptance remains current authoritative on production host and closeout docs |

## Retrieval

- Method: read-only `scp` of unencrypted tar.gz from production host `ark-saas-prod-1` (`165.22.174.183`) `/var/backups/ark-stancl/` (diagnostic SSH with default deploy key; no production CMS mutation).
- Off-site path (documented): `cms/lugsnplugs-website/lnp-baseline-revision-website-final-acceptance-20261204T202058Z.tar.gz.gpg`
- Local archive: `ark-stancl/storage/app/cms-archives/lnp-baseline-revision-website-final-acceptance-20261204T202058Z.tar.gz`
- Verified SHA256 match before extract.

## Restoration

- Command: `php artisan sites:import-native-cms-archive {tenant} {archive} --source-shop=5a2384d9-0669-46eb-b747-2b851cb46262 --replace-native`
- Worktree used for import: `ark-wt/ark-stancl-book-apt-1c` @ `16dd6e4c` (Phase 1C; `ARK_SITES_CMS_ENGINE=true`)
- Serving worktree: `ark-wt/ark-stancl-demo-comms` via Herd `http://ark-demo-local.test` (shared `ark_local_demo_central` DB)
- Result: pages=60 designs=60 slugs=60 media=36 layouts=2 redirects=149

## Isolated local replica

| Item | Value |
|--|--|
| Tenant ID | `c9d205a9-1d3c-469c-bb58-b6c04c09d314` |
| Host | `lnpbaseline.ark-demo-local.test` |
| Review URL | http://lnpbaseline.ark-demo-local.test/ |
| Booking URL | http://lnpbaseline.ark-demo-local.test/book |
| Data class | synthetic |
| PublicDemo | enabled (demo verification channel; no real SMS/email) |
| Mail | `MAIL_MAILER=log` |
| Customer data | synthetic only; no production customer/credential import |

## Environment isolation safeguards

- Local Herd only; not DNS for lugsnplugs.com
- Synthetic shop classification + PublicDemo simulated outbound
- Log mailer; no production credentials copied into the replica
- Import refused against production LugsNPlugs tenant without explicit production flag (RecoveryGuardrails)
- Archive source shop validated as production LNP UUID; destination is new local synthetic tenant

## Application revision note

Archive marks compatible rendering revision `5c01b913`. Local serve currently uses demo-comms / Phase 1C codepaths on shared DB. Fidelity screenshots compare live production (`5c01b913` host) to this local replica; any rendering deltas are documented in fidelity findings rather than by mutating the restored website.
