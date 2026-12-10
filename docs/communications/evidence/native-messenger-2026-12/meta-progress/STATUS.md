# Meta configuration progress (live session)

Updated: 2026-12-10 (post Facebook login).

## App selected

| Field | Value |
| --- | --- |
| App name | **ARK-SMS** (reused; Messenger use case already customized) |
| App ID | `1559614962464844` |
| Mode | Unpublished / In development |
| Graph default (product) | **v27.0** |

Do **not** create a second Meta app for Messenger. This is the centrally managed ARK app.

## Completed in dashboard

| Step | Result |
| --- | --- |
| Messenger use case | Already complete (“Engage with customers on Messenger”) |
| Facebook Login settings | Client + Web OAuth on; HTTPS + Strict Mode on |
| Valid OAuth Redirect URI | `https://arksms.com/oauth/meta/messenger/callback` |
| Deauthorize callback | `https://arksms.com/webhooks/meta/messenger/deauthorize` |
| Data deletion callback | `https://arksms.com/webhooks/meta/messenger/data-deletion` |
| Login for Business configuration | **ARK Messenger** created |
| config_id | `1165642859505072` → set as `META_MESSENGER_CONFIG_ID` |
| Access token type | **User access token** (matches `/me/accounts` Page discovery) |
| Permissions in config | `pages_show_list`, `pages_messaging`, `pages_manage_metadata` |

## Still open (owner or post-deploy)

| Item | Why |
| --- | --- |
| Associate app with ARK **business portfolio** | Dashboard: “app isn't associated with a business portfolio.” Blocks system-user token option and is required for Business Verification / Advanced Access path. |
| Business Verification + Tech Provider attestations | Owner identity / legal / business docs |
| App Basic settings: privacy policy URL | Entered `https://arksms.com/privacy` and saved (verify still present after reload) |
| Category + 1024×1024 app icon | Still required for App Review eligibility |
| Webhooks product verify | Callback routes currently **404** on live landlord until Stancl deploy; sequence documented in `WEBHOOK_VERIFICATION.md` |
| App roles / testers for LugsNPlugs early access | Administrator present (Edward Soares). Owner must **Add People** for Page admins / test message participants |
| App Review Advanced Access | After screencast + verification; do not submit incomplete evidence |
| Secrets write | Authorized write of App ID / Secret / config_id / verify token into `/etc/ark-stancl/secrets.env` (never Git/chat for Secret) |
| Publish app | Only after requirements met; **no production ARK deploy yet** |

## Alignment with Graph client

Implemented Stancl flow: `config_id` + user code → user token → `/me` → `/me/accounts` → Page token → `subscribed_apps`. User access token configuration is correct for that path.
