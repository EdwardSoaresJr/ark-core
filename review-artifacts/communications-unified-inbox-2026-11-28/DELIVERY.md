# ARK Unified Inbox — delivery report

## 1. Disappearing-conversation root causes
1. **Hidden by filtering:** `/app/communications` redirected to `filter=needs`; empty filter defaulted to needs.
2. **Lane membership:** `filter=all` previously meant needs∪waiting and excluded resolved.
3. **Resolve drop-out:** resolve `in_list` omitted resolved when viewing All.
4. **Soft retention window:** Platform list used page size 80.

Not: missing ingestion for these cases; not silent deletes.

## 2. Data/query corrections
- `ConversationWork::applyLane('all')` → open + resolved.
- Defaults/redirects → `filter=all`.
- `allDiscoverableListItems` is the All Inbox source.
- Platform inbox default `all`; list page 500; channel options aligned.
- Resolve keeps `in_list` on All.

## 3. PRs / SHAs
| Repo | PR | SHA |
|---|---|---|
| Core | https://github.com/EdwardSoaresJr/ark-core/pull/298 | `c0e78e10fe96295c007a36ea31d8f21a2a5946f6` |
| SaaS | https://github.com/EdwardSoaresJr/ark-stancl/pull/385 | `692498c56af1aa5db7d48d2a8b9aa733175dfef8` (pins Core `c0e78e10`) |

Staging (`staging.arksms.com` / `ark-stancl-staging`): deployed SaaS `692498c5` + Core `c0e78e10`.
Production: **not cut over**.

## 4. Feature parity
See `FEATURE_PARITY.md`.

## 5. UI deltas vs approved mockup
- Nav labels follow live Premium UX / shop shell (Dashboard etc.), not mockup “Home”.
- Workflow status is a dropdown (All statuses) rather than top-level lanes.
- Staging shows outbound-limit / setup banners (environment).
- Desktop actions live primarily in the dense right rail (thread decision panel retained).
- Shop without SMS transport: composer read-only reason is shop setup, not landline wording.

## 6. Tests
- `UnifiedInboxDiscoverabilityTest` 3/3 passed (19 assertions).
- Staging demo seed: All list includes Needs, Waiting, Resolved, Portal (5 rows).

## 7. Hosted staging
- Host: `157.230.172.143` / `demo.staging.arksms.com`
- Backup before cutover: taken by `deploy/deploy.sh` (integrity).
- Health OK after deploy.

## 8. Screenshots
Local: `screenshots/inbox-{1920x1080,1366x900,390x844}.png`
Staging: `screenshots/staging-demo-{1920x1080,1366x900,390x844}.png`

## 9. Performance / pagination
- Core `LIST_PAGE_SIZE=50`, `LIST_MAX=10000`, “Show more” increments.
- Platform list raised 80→500.

## 10. Production candidate
- Merge Core #298 → main, then SaaS #385 → main (or redeploy pin after merge).
- Artifact: SaaS `692498c5` (or successor merge SHA) + Core `c0e78e10`.
- Target after authorization: `ark-saas-prod-1` only (not this message).

## 11. Backup / rollback
- Staging rollback: prior SaaS `56d64489` (pre-this deploy) via `deploy/deploy.sh`.
- Prod rollback (when cut over): previous prod SaaS `23e1bb2e` / Core `c9544ebd`.

## 12. Remaining
- Core/SaaS PRs open (not merged).
- Routing #379 still excluded.
- No production cutover in this session.

## Conversation-first filter UX (follow-up)

**Root cause of status-as-default:** primary Communications nav used `AdvisorCommsPressure.attention_url` → `CommunicationsNeedsYou` (`filter=needs`).

**Fixes:**
- `CommunicationsInbox` helper (`filter=all`) for primary nav + compose cancel.
- Status demoted into optional **Filters** menu; Clear filters / Show all; matching vs total counts.
- Out-of-filter keep-open + Show in All; empty filtered copy.
- Work redirects preserve active filter (no bounce to status lanes).
- JS: `in_list=false` keeps selection; only `leave=true` advances away.

**Tests:** UnifiedInboxDiscoverabilityTest + UnifiedInboxFilterUxTest → 8 passed / 52 assertions.

**SHAs:** Core `f2a9af79` · SaaS `9d63f09d` (staging deployed).
