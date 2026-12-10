# Native Messenger — release artifacts (no production deploy)

## Core

| Field | Value |
| --- | --- |
| PR | https://github.com/EdwardSoaresJr/ark-core/pull/364 |
| Branch | `feat/native-messenger-channel` |
| Tip (pre-merge) | `8167e386b333c61ae58b62337ca5aaf38b3b98b0` |
| Merge SHA | _fill after merge_ |
| GHCR image | _fill after `SOURCE_COMMIT=<merge-sha> ./infra/build-runner/mac/publish-ghcr-ark.sh`_ |
| Rollback image | previous LNP `ghcr.io/edwardsoaresjr/ark-core@sha256:…` from last healthy deploy |

Local gates: Messenger Pest suite green; `assert-no-communications` green. Focused CI regressions vs main were pre-existing website/RO panel label drifts (baselined).

## Stancl / Shop

| Field | Value |
| --- | --- |
| PR | https://github.com/EdwardSoaresJr/ark-stancl/pull/527 |
| Branch | `feat/native-messenger-channel` |
| Tip | `f14fadd3261e0042bf69e6cf752f26c22b7522d2` |
| Core pin | Advance `composer.json` package `ark/core` `reference` + zip URL to **merged Core SHA** (no path symlink) |
| Hosted image | `ark-hosted:<core pin>` per Landlord amd64 procedure after pin |

Local gates: `MessengerHostedIntegrationTest` 13/13; `RealCopyPurgeTest` green.

### Governance Phase 1A CI

Triggered because `RealCopyPurge.php` changed. Job `48463119265` failed in ~5s with **empty steps** (no checkout/composer/phpunit output). Local `RealCopyPurgeTest` passed (42 assertions). Classification: **runner/infrastructure failure**, not an application regression. Re-run after pin push.

## Additive migrations

1. Core tenant: `2026_12_10_120000_add_messenger_page_id_to_customers.php`
2. Stancl central: `2026_12_09_190000_create_shop_messenger_tables.php`
3. Stancl central: `2026_12_10_100000_messenger_compliance_and_facebook_user.php`
4. Shop tenant: `2026_12_10_100000_create_saas_messenger_event_claims.php`

## Environment (central)

```bash
META_MESSENGER_APP_ID=
META_MESSENGER_APP_SECRET=
META_MESSENGER_CONFIG_ID=
META_MESSENGER_VERIFY_TOKEN=
META_MESSENGER_GRAPH_VERSION=v21.0
META_MESSENGER_HUMAN_AGENT_ENABLED=false
ARK_SAAS_MESSENGER=true
```

Activate Communications feature `messenger` **only** for LugsNPlugs.

## Central URLs (landlord host)

- `GET|POST /webhooks/meta/messenger`
- `GET /oauth/meta/messenger/callback`
- `POST /webhooks/meta/messenger/deauthorize` (form `signed_request`)
- `POST /webhooks/meta/messenger/data-deletion` (form `signed_request`)
- `GET /webhooks/meta/messenger/data-deletion/{code}`

## Rollback

1. Previous hosted image
2. `ARK_SAAS_MESSENGER=false` and/or deactivate shop `messenger` feature
3. Do not drop identity/history columns as operational rollback

## Remaining Meta external blockers

1. Business Verification + Advanced Access for `pages_show_list`, `pages_messaging`, `pages_manage_metadata`
2. Live Meta app + env on landlord
3. Development-mode role eligibility for Page + test participants
4. Privacy policy URL + App Review screencast
5. Human Agent remains disabled pending separate approval
