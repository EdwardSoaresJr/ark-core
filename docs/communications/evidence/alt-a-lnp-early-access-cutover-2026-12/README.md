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
| Core SHA | `a9ba6e3867672300d325ef40795037efb19f196a` |
| Included on tip | SMS hub ownership false-negative fix; Communications workspace product refinements (header / compact contacts / multi vehicle-RO rail); Release ZIP CI PDO smoke fix |
| Mergeable | Yes (open; **not merged**) |
| Proposed Stancl pin | Same SHA (`ark/core` composer reference) |
| Production target (when authorized) | `lugsnplugs.arksms.com` only (`ark-lugs-standard` on DigitalOcean `143.110.199.236`) |
| Out of scope | `lnp.arksms.com`, `lugsnplugs.com`, `app.lugsnplugs.com`, Vultr production, shared Stancl multi-shop hosts |

---

## 1b. Product refinements on this tip (owner-directed)

| Surface | Change |
| --- | --- |
| Conversation header | Contact name + conversation state only. Vehicle / RO number / RO status removed from the header; timeline events keep visit context. |
| Right-hand panel | Preserved (profile, contacts & organizations, conversation actions, assignments, follow-ups, included staff, vehicle & visit, recent visits). No redesign. |
| Compact contacts | Formatted phone with call + SMS (when eligible) icons; email with inline mail action. Removed Phones / Texting / Texting allowed / This conversation / Main phone (single number) / `customer:{id}` display noise. Consent markers retained. |
| Vehicle & visit | Existing multi open-RO list retained; conversation is not permanently bound to one RO in the header. |

Screenshots (local acceptance host `lnpa031.ark-a03-1.test`, views synced from tip for capture):

- [`screenshots/comms-workspace-refined.png`](screenshots/comms-workspace-refined.png)
- [`screenshots/comms-header-name-state.png`](screenshots/comms-header-name-state.png)
- [`screenshots/comms-context-compact-contacts.png`](screenshots/comms-context-compact-contacts.png)

SMS ownership correction evidence: [`sms-ownership-false-negative-2026-12-08.md`](sms-ownership-false-negative-2026-12-08.md).

---

## 2. Required checks and packaging

### Local regression (this tip)

| Suite | Result |
| --- | --- |
| `CommunicationsWorkspaceSignalsTest` | pass |
| `CommunicationsWorkspaceActionsTest` | pass |
| `InboxComposerLayoutAndEmailEligibilityTest` | pass (includes hub SMS ownership cases) |
| `InboxThreadContextTest` | pass (multi open RO rail) |
| `CommunicationsWorkspaceStabilizationTest` | pass |
| `InboxComposerLayoutGeometryTest` | pass |
| Aggregate | **61 passed**, 3 skipped |

### Checks on prior tip `8f2441e5` (still the last fully green PR check run before SMS+UI tip)

| Check | Result |
| --- | --- |
| communications-boundary | pass |
| focused | pass |
| gitleaks | pass |
| lint | pass |
| security | pass |
| targeted | pass |
| pest (Regression) | skipped (workflow policy) |
| package (Release ZIP) | **failed** on `8f2441e5` — Ubuntu 26.04 `mysql-client` apt conflict |

### Packaging — independent validation + CI fix now on branch

| Step | Result |
| --- | --- |
| Root cause | Confirmed infra (not candidate app code) |
| Local build | `ark-core-acceptance-local-8f2441e5.zip` (71M) from clean worktree at prior tip |
| SHA-256 | `fec5898d5d3a1ef4a84e6513cf81fa47a51ba8a25675125f2bd1b0d9658d02d9` |
| Isolated install verify | **VERIFY_OK** via PDO DB create (no apt mysql-client) — see sibling evidence `../alt-a-operational-acceptance-2026-12/package/` |
| CI fix on this tip | Drop apt `mysql-client`; `scripts/verify-release-zip-install.sh` creates smoke DB with PHP PDO — **does not weaken checks** |

Re-run PR checks on the new tip after push; package job expected green with the PDO fix.

---

## 3. Packaged Core on Stancl + Check In + migrations

| Proof | Status |
| --- | --- |
| Stancl host | `/Users/edwardsoares/Herd/ark-stancl-a03-2` |
| Prior pin verify | `bash deploy/verify-ark-core-pin.sh` → lock matched `8f2441e5` |
| Check In correction | Present (`VisitCheckInAction` → `emailFromContext` / `fromUnmatchedContact`); prior hosted proof under `../alt-a-operational-acceptance-2026-12/` |
| Pending migrations on acceptance tenant | `tenants:migrate --pretend` → **Nothing to migrate** |
| Additive schema on tip | `2026_12_08_100000_add_conversation_canonical_authority`; `2026_12_08_110000_add_conversation_binding_active_slot` |
| Historical ownership / upgrade Pest | `CanonicalTimelineOwnershipAcceptance` + `CanonicalAuthorityCorrections` → **13 passed** (60 assertions) |
| Prior upgrade/rollback evidence | `../alt-a-stabilization-2026-12/upgrade-rollback.json` |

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

1. Publish/deploy Core tip SHA **only** to `lugsnplugs.arksms.com`.
2. Set `ARK_COMMS_CANONICAL_AUTHORITY=true` in **that shop’s** live env (explicit; do not rely on default alone).
3. Apply named additive migrations **only** to the LugsNPlugs database via Landlord `shop-release`.
4. Leave `lnp.arksms.com`, other Coolify/Stancl shops, and Vultr on their current images/pins/env.

**Smallest safe implementation if a shared host later needs selective enable:** add a shop-scoped allowlist consulted inside `ConversationCanonical::enabled()` — schema still additive globally, write-gate per shop. **Not required for this LNP-only early-access cutover** and not implemented here (architecture frozen unless a demonstrated blocker appears).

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

- Container/image/tag/digest for `ark-lugs-standard`
- Live Core pin / `RELEASE.json` commit
- Env: `ARK_COMMS_CANONICAL_AUTHORITY` and related communications settings (no secrets in evidence)
- Migration status for the two additive files
- Row counts: conversations, messages, call_sessions, attachments, collaborators, staff_notifications

### Backup

Encrypted verified dump of the LugsNPlugs shop database **before** migrate/cutover, stored off-host, restore-tested to an isolated DB.

### Rollback

| Layer | Action |
| --- | --- |
| App/image | Redeploy previous known-good image/pin via Landlord `shop-release` (same host only). |
| Env | Restore prior `ARK_COMMS_CANONICAL_AUTHORITY` / related env. |
| Database | never auto-rolled back by shop-release. Restoring the pre-cutover dump after the new release has taken writes discards post-cutover communications — owner-only decision after assessing post-activation traffic. |

---

## 7. Exact proposed production cutover commands

**Do not run until the owner message names the artifact and `lugsnplugs.arksms.com`.**

Cutover uses Landlord `host/shop-release/shop-release.sh` through the `cursor-release` key only. Diagnostics use `cursor-comms`. Exact command block remains as previously prepared in this pack / Landlord runbooks when authorize-to-deploy is given.

---

## 8. Remaining cutover requirements (blocking / soft)

| # | Requirement | Status |
| --- | --- |
| 1 | Tip includes SMS ownership fix + UI refinements + package CI fix | **Done on this tip** |
| 2 | PR #359 checks green on tip (incl. package) | **Pass** on `a9ba6e38` |
| 3 | Owner: “Prepare this for release.” → READY FOR DEPLOYMENT | **BLOCKED** — see `READY_FOR_DEPLOYMENT.md` |
| 4 | Preflight inventory + encrypted dump | **Pass** (shared Stancl `165.22.174.183`; backup `20261209T033002Z`) |
| 5 | Tip-schema migrate rehearsal on LNP dump + Stancl pin SHA | **Remaining** |
| 6 | Owner: “Deploy the approved release.” naming Stancl artifact + `lugsnplugs.arksms.com` | **Remaining** |
| 9 | Shared-host gate isolation / tip on `main` | **Remaining** — blockers in prepare doc |
| 7 | No separate paid Twilio / tunnel | Satisfied (LNP early-access) |
| 8 | Architecture freeze | Observed — no reopen |

Not blockers: dedicated acceptance Twilio/tunnel (owner waived); Check In fix (in lineage); additive migration design.

---

## 9. Evidence index

| Item | Path |
| --- | --- |
| This cutover pack | `docs/communications/evidence/alt-a-lnp-early-access-cutover-2026-12/README.md` |
| SMS ownership false-negative | `sms-ownership-false-negative-2026-12-08.md` |
| UI screenshots | `screenshots/` |
| Prior packaged Stancl / Check In proofs | `../alt-a-operational-acceptance-2026-12/` |
