# Meta configuration progress (live session)

Updated: 2026-12-10. This is execution status, not a generic setup checklist.

## Verified before dashboard work

| Item | Result |
| --- | --- |
| Latest Graph API | **v27.0** (Meta docs, Dec 2026). Default in Stancl candidate updated from `v21.0` → `v27.0` (`META_MESSENGER_GRAPH_VERSION` still overridable). |
| Implemented OAuth shape | Login for Business via `config_id` + `response_type=code` → code exchange → `/me` ASID → `/me/accounts` Page list → `subscribed_apps` before active status. Matches `MessengerConnectService` / `MetaGraphClient`. |
| Privacy policy URL | **Live:** `https://arksms.com/privacy` (HTTP 200, title “Privacy Policy · Auto Repair Keeper (ARK)”). |
| Production central callbacks today | `https://arksms.com/webhooks/meta/messenger` and OAuth callback return **404** — Messenger routes are **not on the live landlord package yet** (Stancl #527 not deployed). |
| Staging callbacks | Same 404 on `staging.arksms.com` for webhook path. |
| Local secrets file | No local `.env` / `/etc/ark-stancl/secrets.env` in this worktree. Production pattern remains `/etc/ark-stancl/secrets.env` (never Git). |

## Dashboard session

| Step | Status |
| --- | --- |
| Open Meta for Developers apps | Attempted; unauthenticated → 404 shell |
| Facebook Login | **Blocked — owner authentication required.** Cursor browser is on Facebook login (`next` → developers apps). QR / email+password / MFA cannot be completed by the agent. |
| Inspect existing apps | Not started (requires login) |
| Create/configure ARK Business app | Not started |
| Login for Business config_id | Not started |
| Messenger + Webhooks products | Not started |
| OAuth redirect + compliance callbacks | Prepared target URLs (below); not entered in dashboard |
| App roles for LugsNPlugs early access | Not started |
| Business / Tech Provider verification | Owner identity + business docs — not started |
| App Review package | Not submitted (no incomplete evidence) |
| Credentials into `secrets.env` | Not started (needs app + owner-authorized host write) |

## Target URLs to enter after login (production central)

Use landlord central host `arksms.com` (not shop vanity domains):

- OAuth redirect: `https://arksms.com/oauth/meta/messenger/callback`
- Webhook: `https://arksms.com/webhooks/meta/messenger`
- Deauthorize: `https://arksms.com/webhooks/meta/messenger/deauthorize`
- Data deletion: `https://arksms.com/webhooks/meta/messenger/data-deletion`

These paths exist in the Stancl #527 candidate (`php artisan route:list`) and will answer only after the merged Stancl artifact is deployed under owner authorization.

## Permissions (product-aligned)

Login for Business configuration must grant: `pages_show_list`, `pages_messaging`, `pages_manage_metadata`.

Webhook Page fields: `messages`, `message_echoes`, `message_deliveries`, `message_reads`.

Human Agent: leave **off** in product (`META_MESSENGER_HUMAN_AGENT_ENABLED=false`); do not submit Human Agent App Review with this early-access package.

## Owner-only actions remaining

1. Complete Facebook login (and MFA if prompted) in the Cursor browser session, then tell the agent to continue Meta dashboard configuration.
2. Business Verification / Tech Provider attestations and any legal privacy review beyond the live policy URL.
3. Authorize writing `META_MESSENGER_*` into production/staging `secrets.env` (agent will not paste secrets into chat or Git).
4. Authorize production (or staging) Stancl deploy before live webhook verification and LugsNPlugs Connect acceptance.
5. Restore GitHub Actions billing/spending so Stancl PR checks can run on GitHub (local gates already green).
