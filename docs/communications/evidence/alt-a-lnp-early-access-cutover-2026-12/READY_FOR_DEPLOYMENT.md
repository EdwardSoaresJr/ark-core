# Alternative A — Prepare for release (LugsNPlugs early-access)

**Prepared:** 2026-12-09T05:25Z  
**Core PR:** [#359](https://github.com/EdwardSoaresJr/ark-core/pull/359)  
**Prepare result:** **BLOCKED BEFORE CUTOVER** (gates incomplete — see §9).  
**No production deploy, migrate, or env change was performed.**

---

## 1. Exact candidate and package

| Item | Value |
| --- | --- |
| Candidate Core SHA | `a9ba6e3867672300d325ef40795037efb19f196a` |
| PR | #359 `release/comms-alt-a-atomic-integration` → `main` |
| On `origin/main` | **No** (`git merge-base --is-ancestor` fails) |
| Required checks on tip | **All green** (communications-boundary, focused, package, lint, security, targeted, gitleaks; pest skipped by policy) |
| Release ZIP | `ark-core-alt-a-lnp-a9ba6e38-a9ba6e38.zip` (72M) |
| SHA-256 | `9d71cacb4926bddbe2f9a13732e6b1dd69c2a1d3a8ec1fc5d5e50283225790ee` |
| Tree | `1191e6ed2cbb56d9f305eaa27417727b3dacc5a6` |
| Packaged install verify | **VERIFY_OK** (`scripts/verify-release-zip-install.sh`, PDO smoke DB) — tip includes Stage 1 migrations `2026_12_08_100000` / `110000` |

Includes: SMS hub ownership fix, Communications UI refinements, Check In lineage, canonical ownership safeguards, channel extensibility, package CI PDO fix, boundary doc exceptions, warranty email marker preservation.

---

## 2. Verified production topology (do not use outdated docs)

| Fact | Verified 2026-12-09 |
| --- | --- |
| Public hostname | `lugsnplugs.arksms.com` → **A `165.22.174.183`** |
| `/up` | **200** `OK` |
| Host | **`ark-saas-prod-1`** (`165.22.174.183`) |
| Runtime | Shared **Stancl** at `/var/www/ark-stancl` (nginx `ark-stancl.conf`) — **not** Docker `ark-lugs-standard` |
| Prior doc IP `143.110.199.236` / container `ark-lugs-standard` | **Not current** for this hostname |
| LugsNPlugs tenant id | `5a2384d9-0669-46eb-b747-2b851cb46262` |
| Domains on that tenant | `lugsnplugs.arksms.com`, `lugsnplugs.com`, `www.lugsnplugs.com`, `portal.lugsnplugs.com`, `autorepairkeeper.com`, … |
| Other live tenants on same host | **Many** (demo, checkmate, mollyauto, …) — shared application revision |
| `lnp.arksms.com` | Same A record; `/up` **404** — out of scope |

**Deploy path for this host:** `bash /var/www/ark-stancl/deploy/deploy.sh <stancl-git-ref>`  
**Not** Landlord Docker `shop-release` for this topology.

---

## 3. Live preflight inventory (read-only)

| Item | Value |
| --- | --- |
| Stancl HEAD | `4f1fdeb6b18782cc1b70cba42174bbaf0eb30231` (`Use the shop favicon…` #522) |
| Core pin (`composer.lock`) | `890cacf1f507a4790fd7b3dd5b9686dd656d5a6b` (`dev-pin`) |
| `ARK_COMMS_CANONICAL_AUTHORITY` | **unset** in `.env` |
| Tip config default | `env(..., true)` — pinning tip without an explicit `false` enables write-gate for **every** shop on this shared process |
| Stage 1 migration files in live pin | **Absent** |
| `tenants:migrate --pretend` (LNP) | Nothing to migrate (pin has no new files yet) |
| `conversation_channel_bindings` | **Missing** on LNP DB (expected until tip migrations run) |

### LNP row counts (tenant DB)

| Table | Count |
| --- | --- |
| conversations | 946 |
| conversation_messages | 2504 |
| call_sessions | 2198 |
| staff_notifications | 9 |
| conversation_collaborators | 5 |
| conversation_channel_bindings | n/a (table absent) |
| Database | `ark_saas_shop_5a2384d9066946ebb7472b851cb_import_261102041929_fb` |

---

## 4. Encrypted pre-cutover backup

| Item | Value |
| --- | --- |
| Artifact | `/var/backups/ark-stancl/ark-stancl-20261209T033002Z.tar.gz.gpg` (476M) |
| SHA-256 check | **OK** (`sha256sum -c …sha256`) |
| Tenants manifest | `tenants=24 opened=5 missing_database=0 missing_storage=0` / `tenants_complete=yes` |
| Restore proof | `…restore-verified` → `2026-12-09T03:38:15Z full restore verified in an isolated server` |
| Freshness | Same calendar day as prepare (nightly + verified) |

`deploy/deploy.sh` always takes a new encrypted backup before checkout; the nightly above is the prepare-time verified backup gate.

---

## 5. EXPECTED_MIGRATIONS (when tip is pinned)

```text
EXPECTED_MIGRATIONS=2026_12_08_100000_add_conversation_canonical_authority 2026_12_08_110000_add_conversation_binding_active_slot
```

Both are **additive**. Confirmed present in tip ZIP verify migrate run; **not** present on live pin. After pin, confirm with `tenants:migrate --pretend` for tenant `5a2384d9-0669-46eb-b747-2b851cb46262` (and decide whether other tenants on the shared host also receive the additive schema in the same deploy — Stancl `deploy.sh` migrates the application’s tenants as designed).

---

## 6. Previous revision / rollback

| Role | Value |
| --- | --- |
| Production Stancl rollback | `4f1fdeb6b18782cc1b70cba42174bbaf0eb30231` (current HEAD) |
| Production Core pin rollback | `890cacf1f507a4790fd7b3dd5b9686dd656d5a6b` |
| Method | Redeploy prior Stancl ref via `deploy/deploy.sh <prior-sha>` (application rollback; no destructive `migrate:rollback`) |
| Schema note | Additive columns/bindings remain if migrations already applied; gate off with `ARK_COMMS_CANONICAL_AUTHORITY=false` |

---

## 7. Proposed cutover (NOT authorized — draft only)

Requires a **Stancl** commit that pins `ark/core` to `a9ba6e3867672300d325ef40795037efb19f196a`, merged to Stancl `main`, then:

```bash
# Only after owner: Deploy the approved release <STANCL_SHA> to ark-saas-prod-1 / lugsnplugs.arksms.com
bash /var/www/ark-stancl/deploy/deploy.sh <STANCL_SHA>
```

Shared-node impact: **every shop** on `ark-saas-prod-1` receives that application revision.

Do **not** use Landlord `shop-release` / `ark-lugs-standard` / `143.110.199.236` for this hostname.

---

## 8. Post-cutover live communications acceptance (when authorized)

1. `https://lugsnplugs.arksms.com/up` → 200  
2. Authenticated Inbox open (no synthetic lead/customer/verification)  
3. Hub SMS send on a known customer conversation (ownership fix)  
4. Warranty email thread remains independent of customer hub  
5. Header shows name + state only; compact contacts; multi open RO rail  
6. Confirm `conversation_channel_bindings` exists on LNP DB  
7. Confirm gate intent: write-gate only where owner authorized (see blockers)

---

## 9. Remaining gates — why this is not READY FOR DEPLOYMENT

| Gate | Status |
| --- | --- |
| PR #359 checks green on tip | **Pass** |
| Release ZIP + VERIFY_OK | **Pass** |
| Topology verified (current) | **Pass** — shared Stancl on `165.22.174.183` |
| Encrypted backup + checksum + isolated restore marker | **Pass** (20261209T033002Z) |
| Candidate reachable from `origin/main` | **Fail** — blocks Core publish / protocol READY |
| Deployable Stancl pin SHA embedding Core tip | **Fail** — not created |
| LugsNPlugs-only isolation for `ARK_COMMS_CANONICAL_AUTHORITY` | **Fail** — shared process; default `true`; no shop-scoped allowlist (architecture frozen) |
| Isolated migrate rehearsal of LNP dump under tip schema | **Not run** (nightly full restore verified; tip migrations not rehearsed on LNP dump) |
| Owner deploy authorization naming artifact + target | **Absent** (required separately) |

**Stop. Await:** merge (or explicit pin-of-unmerged policy), Stancl pin artifact, owner decision on shared-host gate behavior, tip-schema migrate rehearsal, then deploy authorization.

---

## 10. CI fix notes (this tip)

- Boundary: LNP cutover evidence markdown (+ screenshots) registered in `scripts/assert-no-communications.php` exceptions only.  
- Focused: warranty email context marker restored on address text (`data-comms-context-thread-email>…`) without merging warranty threads into customer hubs.
