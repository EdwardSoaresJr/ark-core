# LugsNPlugs early-access cutover preparation — Alternative A

Date: 2026-12-09  
Owner decision: LugsNPlugs Automotive is the live operational acceptance tenant.  
No separate paid Twilio subaccount, test number, or public development tunnel.

**This document prepares cutover. It does not authorize merge, production migrate, reconcile, or deploy.**

---

## 1. Exact candidate

| Item | Value |
| --- | --- |
| Core PR | [#359](https://github.com/EdwardSoaresJr/ark-core/pull/359) — Alternative A atomic integration |
| Core SHA | `8f2441e5101c85621d5193acdf88fdc9d26c30c8` |
| Mergeable | Yes (open; **not merged**) |
| Proposed Stancl pin | Same SHA (`ark/core` composer reference) — already verified on local packaged host |
| Production target (when authorized) | `lugsnplugs.arksms.com` only (`ark-lugs-standard` on DigitalOcean `143.110.199.236`) |
| Out of scope | `lnp.arksms.com`, `lugsnplugs.com`, `app.lugsnplugs.com`, Vultr production, shared Stancl multi-shop hosts |

---

## 2. Required checks and packaging

### Checks on tip `8f2441e5`

| Check | Result |
| --- | --- |
| communications-boundary | pass |
| focused | pass |
| gitleaks | pass |
| lint | pass |
| security | pass |
| targeted | pass |
| pest (Regression) | skipped (workflow policy) |
| package (Release ZIP) | **fail on CI** — Ubuntu 26.04 `apt-get install mysql-client` configures `mysql-server` beside the MySQL 8.4 service container |

### Packaging — independent validation (existing tooling)

| Step | Result |
| --- | --- |
| Root cause | Confirmed infra (not candidate app code) |
| Local build | `ark-core-acceptance-local-8f2441e5.zip` (71M) from clean worktree at tip |
| SHA-256 | `fec5898d5d3a1ef4a84e6513cf81fa47a51ba8a25675125f2bd1b0d9658d02d9` |
| Isolated install verify | **VERIFY_OK** via PDO DB create (no apt mysql-client) — see sibling evidence `../alt-a-operational-acceptance-2026-12/package/` |
| Proposed CI fix (uncommitted on branch) | Drop apt `mysql-client`; `scripts/verify-release-zip-install.sh` creates smoke DB with PHP PDO — **does not weaken checks** |

**Recommendation before “Prepare this for release”:** land the packaging workflow fix on #359 so the Release ZIP job is green. Local validation already satisfies “independently validate.”

---

## 3. Packaged Core on Stancl + Check In + migrations

| Proof | Status |
| --- | --- |
| Stancl host | `/Users/edwardsoares/Herd/ark-stancl-a03-2` |
| Pin verify | `bash deploy/verify-ark-core-pin.sh` → lock matches `8f2441e5` |
| Check In correction | Present in pin (`VisitCheckInAction` → `emailFromContext` / `fromUnmatchedContact`); prior hosted proof under `../alt-a-operational-acceptance-2026-12/` |
| Pending migrations on acceptance tenant | `tenants:migrate --pretend` → **Nothing to migrate** |
| Additive schema on tip | `2026_12_08_100000_add_conversation_canonical_authority` (canonical redirect, bindings, `last_communication_at`, `call_sessions.conversation_id`); `2026_12_08_110000_add_conversation_binding_active_slot` |
| Historical ownership / upgrade Pest | `CanonicalTimelineOwnershipAcceptance` + `CanonicalAuthorityCorrections` → **13 passed** (60 assertions) |
| Prior upgrade/rollback evidence | `../alt-a-stabilization-2026-12/upgrade-rollback.json` — pre-migration rows retained; gate off keeps storage; no destructive moves |

Local development and automated testing infrastructure retained (Herd Stancl acceptance tenant, Pest suites, seed scripts with production refusal).

---

## 4. Tenant activation strategy (canonical authority)

### What exists today

- Gate: `config/ark-communications.php` → `ARK_COMMS_CANONICAL_AUTHORITY` (default **true**).
- Read path: `ConversationCanonical::enabled()` and workspace projection read that config only.
- **No per-tenant / shop_settings / entitlement key** for this gate today.

### Why the global env is not assumed to isolate tenants

On a **shared multi-tenant process** (Stancl central + many shop DBs), one env value applies to every request. Enabling the flag there would change behavior for every shop on that host after migrate.

### LugsNPlugs early-access isolation (no code change)

LugsNPlugs production is a **dedicated shop container** (`ark-lugs-standard`), not a shared Stancl process for other live shops. Host-scoped cutover provides isolation:

1. Publish/deploy Core `8f2441e5` **only** to `lugsnplugs.arksms.com`.
2. Set `ARK_COMMS_CANONICAL_AUTHORITY=true` in **that shop’s** live env (explicit; do not rely on default alone).
3. Apply named additive migrations **only** to the LugsNPlugs database via Landlord `shop-release`.
4. Leave `lnp.arksms.com`, other Coolify/Stancl shops, and Vultr on their current images/pins/env.

**Smallest safe implementation if a shared host later needs selective enable:** add a shop-scoped allowlist (e.g. `shop_settings` JSON key or env `ARK_COMMS_CANONICAL_AUTHORITY_SHOPS=<uuid|subdomain>`) consulted inside `ConversationCanonical::enabled()` — schema still additive globally, write-gate per shop. **Not required for this LNP-only early-access cutover** and not implemented here (architecture frozen unless a demonstrated blocker appears).

Other tenants retain existing behavior until their host is explicitly authorized.

---

## 5. Migration and historical-data verification

| Concern | Finding |
| --- | --- |
| Migration class | Additive only (nullable columns + new bindings table). No drop of messages/attachments/recordings. |
| Destructive reconcile | **Out of scope** — do not run historical message relocation. |
| Previous release readability | Prior Core must tolerate new nullable columns / empty bindings table (gate-off / missing-column tolerant reads already in Stage 1 design). Prove on rehearsal dump before cutover. |
| Local rehearsal | Acceptance tenant already migrated; ownership Pest + stabilization upgrade-rollback evidence. |
| Production rehearsal (authorized prepare step) | Restore encrypted/verified dump to isolated DB; run `EXPECTED_MIGRATIONS` from release image with production `sql_mode`; confirm counts for conversations, messages, call_sessions, attachments, voicemail fields, staff_notifications, collaborators; boot **previous** image against migrated schema for `/up` + inbox smoke. |

Named migrations for `release.env`:

```text
EXPECTED_MIGRATIONS=2026_12_08_100000_add_conversation_canonical_authority 2026_12_08_110000_add_conversation_binding_active_slot
```

(Confirm exact pending set with `migrate-tenant.php --check` against live LNP at preflight — do not assume if intermediate releases already applied either file.)

---

## 6. Backup, inventory, and rollback

### Inventory (production — diagnostics only when authorized)

Before cutover, with `cursor-comms` read-only diagnostics (not mutate), record:

- Conversation / message / attachment / call_session / recording / voicemail URL counts  
- Unread / collaborator / mention / staff_notification counts  
- Channels in use (SMS, MMS, voice, email) and shop Twilio From (`+17194136227` production line — **do not re-webhook**)  
- Current Core/Shop image IDs and whether `ARK_COMMS_CANONICAL_AUTHORITY` is already set  

Local acceptance sample (not production): conversations 10, messages 27, bindings 12, call_sessions 3, staff_notifications 12, mentions 12.

### Backup

Landlord `shop-release.sh --deploy` already:

1. Payment preflight  
2. `mysqldump --single-transaction` → `${STATE_DIR}/${DATABASE}-pre${RELEASE_ID}.sql.gz` mode `600`  
3. gzip integrity + completion line + table-count match  
4. `sha256` sidecar + operator ledger  

**Encrypted off-box copy (owner):** after verified dump, encrypt for archival (e.g. owner-held `gpg -c` of the `.sql.gz`) before optional copy off the node. Node dump is permission-restricted; full encryption-at-rest for travel is an owner step, not a second paid service.

Isolated restoration capability: restore dump to a non-serving database name; never overwrite live without explicit disaster authorization.

### Rollback procedure

**Application rollback** (standard; no approval required for emergency restore of previous container):

```bash
docker stop ark-lugs-standard
docker update --restart no ark-lugs-standard
docker rename ark-lugs-standard ark-lugs-standard-<RELEASE_ID>-failed
docker rename ark-lugs-standard-pre<RELEASE_ID> ark-lugs-standard
docker update --restart unless-stopped ark-lugs-standard
docker start ark-lugs-standard
# confirm Host: lugsnplugs.arksms.com /up → 200
```

**Behavioral rollback without container swap:** set `ARK_COMMS_CANONICAL_AUTHORITY=false` on the live LNP env and reload config. Storage (redirects, bindings, `conversation_id` stamps, messages received while enabled) **remains**. Read helpers continue to respect historical ownership. **No destructive un-relocate.**

**Database:** never auto-rolled back by shop-release. Restoring the pre-cutover dump after the new release has taken writes discards post-cutover communications — owner-only decision after assessing post-activation traffic.

**Ownership after activation then rollback:** communications received while gate was on keep their stored canonical/binding/call links; gate-off stops new write-gate authority but must not orphan those rows (covered by Stage 1 corrections + upgrade-rollback evidence).

---

## 7. Exact proposed production cutover commands

Execute **only** after a message that names this artifact and `lugsnplugs.arksms.com` (“Deploy the approved release.”). Until then: stop.

```bash
# 0) Merge #359 to main is a separate owner action (not done here).
# 1) Publish immutable Core image from main-reachable commit:
SOURCE_COMMIT=8f2441e5101c85621d5193acdf88fdc9d26c30c8 ./infra/build-runner/mac/publish-ghcr-ark.sh

# 2) On workstation — stage via cursor-release (Landlord):
host/shop-release/remote-release.sh <release-id> --stage image.tar.gz sha256:<image-id> release.env [release-checks.php]

# release.env essentials (illustrative — fill from docker inspect):
#   OPERATOR=cursor-release
#   SHOP_HOST=lugsnplugs.arksms.com
#   CONTAINER=ark-lugs-standard
#   RELEASE_CORE=8f2441e5101c85621d5193acdf88fdc9d26c30c8
#   RELEASE_IMAGE=sha256:<…>
#   EXPECTED_MIGRATIONS=2026_12_08_100000_add_conversation_canonical_authority 2026_12_08_110000_add_conversation_binding_active_slot
#   REQUIRE_ENV includes ARK_COMMS_CANONICAL_AUTHORITY=true (and existing Twilio/mail keys unchanged)

# 3) Read-only:
host/shop-release/remote-release.sh <release-id> --preflight

# 4) Owner signs approval; stage approval; then:
host/shop-release/remote-release.sh <release-id> --deploy
# If payment window blocked swap:
host/shop-release/remote-release.sh <release-id> --resume-swap
```

Do **not** alter production Twilio Messaging/Voice webhook URLs unless a separate defect requires it. Existing LNP number and credentials stay.

---

## 8. Impact on other tenants

| Surface | Impact |
| --- | --- |
| `lugsnplugs.arksms.com` | Receives image + named migrations + canonical gate when authorized |
| `lnp.arksms.com` | **None** (separate container; not this target) |
| Shared Stancl multi-shop hosts | **None** if pin/env not advanced there |
| Other Coolify/Vultr shops | **None** unless separately authorized |
| Schema on non-target DBs | **None** — migrations run only against the named shop database in shop-release |
| Provider routing | Unchanged for early-access |

If Core `8f2441e5` were pinned on a shared Stancl node with `ARK_COMMS_CANONICAL_AUTHORITY=true`, **all** shops on that node would get write-gate behavior after their DBs migrated — avoid that until a shop-scoped gate exists or each shop is explicitly authorized.

---

## 9. Live acceptance procedure (after deploy authorization)

Use ordinary LugsNPlugs operations and **owner-controlled** destinations only. Existing production Twilio/email. Monitor errors, delivery failures, duplicate identities, historical ownership, and inbox timings.

| # | Scenario | Pass criteria |
| --- | --- | --- |
| 1 | Incoming call | Rings per policy; lands on correct customer or unmatched hub |
| 2 | Outgoing call | From shop number; timeline + status |
| 3 | SMS in/out | Unified thread; status callbacks |
| 4 | MMS | Media on same conversation identity |
| 5 | Missed call + voicemail | Missed session + voicemail playable |
| 6 | Customer vs unmatched | No duplicate competing hubs for same address |
| 7 | Supplier / warranty email | Unmatched email hub; Check In carries email |
| 8 | Historical visibility | Pre-cutover messages/calls still on correct timelines |
| 9 | Check In from conversation | Known customer and unmatched paths |
| 10 | Internal note + @Edward/@Molly | Unread without full refresh; deep link |
| 11 | RO communications | RO Team surface / composer |
| 12 | Filters, older page, switch | Progressive loading; switch &lt; 500ms feel |

No synthetic event insertion as a substitute for live transport. No unnecessary provider re-routing.

---

## 10. Genuine release blockers

| Blocker | Severity | Notes |
| --- | --- | --- |
| #359 not merged to `main` | **Blocks publish** | `assert-core-source-published.sh` requires main-reachable commit |
| No deploy authorization naming artifact + `lugsnplugs.arksms.com` | **Blocks cutover** | Protocol stop → BLOCKED BEFORE CUTOVER |
| Release ZIP CI still red on tip | **Soft** | Local VERIFY_OK; land PDO/workflow fix on #359 for green package job |
| Production inventory counts not yet captured on live DB | **Prepare gap** | Run cursor-comms diagnostics during authorized prepare — not a code defect |
| Shared-host selective gate | **N/A for LNP dedicated container** | Required only if enabling on multi-tenant Stancl without host isolation |

Not blockers: dedicated acceptance Twilio/tunnel (owner waived); Check In fix (in tip); additive migration design; architecture freeze.

---

## 11. Dec 8 SMS ownership false-negative

Owner hit “conversation … customer” when sending SMS from Communications. Root cause and fix on #359: [sms-ownership-false-negative-2026-12-08.md](sms-ownership-false-negative-2026-12-08.md). Customer-route hub SMS now succeeds; foreign hubs still refused. Production logs not pulled (`cursor-comms` unreachable/denied from this workstation).

## 12. Deliverable index

| Deliverable | Location |
| --- | --- |
| This cutover pack | `docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/README.md` |
| Dec 8 SMS false-negative | [sms-ownership-false-negative-2026-12-08.md](sms-ownership-false-negative-2026-12-08.md) |
| Prior packaged Stancl / Check In proofs | `../alt-a-operational-acceptance-2026-12/` |
| Upgrade/rollback + perf | `../alt-a-stabilization-2026-12/` |
| Atomic integration PR evidence | `../alt-a-atomic-integration-2026-12/` |
| Landlord procedure | `ark-landlord-…/host/shop-release/README.md` |
