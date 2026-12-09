# LNP migration rehearsal — isolated restore

Date: 2026-12-09  
Source: read-only `mysqldump --single-transaction` of production LNP tenant DB  
Production backup context: encrypted host archive `ark-stancl-20261209T033002Z.tar.gz.gpg` (sha256 OK; restore-verified).  
Candidate Core: `dfd802b3c105cb2d628bdc02b8fbd533016fe4e1`

## Method

1. Dump `ark_saas_shop_5a2384d9066946ebb7472b851cb_import_261102041929_fb` from `ark-saas-prod-1` (no production writes).
2. Restore into local isolated MySQL `ark_lnp_rehearsal_*` (not production).
3. Apply only:
   - `2026_12_08_100000_add_conversation_canonical_authority`
   - `2026_12_08_110000_add_conversation_binding_active_slot`

## Results

| Check | Result |
| --- | --- |
| conversations | 946 → 946 |
| conversation_messages | 2504 → 2504 |
| call_sessions | 2198 → 2198 |
| conversation_message_attachments | 47 → 47 |
| saas_call_recordings | 4 → 4 |
| staff_notifications / collaborators | unchanged |
| `conversation_channel_bindings` | created; 0 rows |
| self / orphan redirects | 0 |
| duplicate customer hubs | 0 |
| Destructive moves | none |
| Previous-revision read smoke | SELECT on conversations + call_sessions succeeds with new nullable columns |

## Shared-host migration impact

Stancl `deploy/deploy.sh` migrates **all** shop databases on the shared application. Other tenants receive the same **additive** columns/table. With `ARK_COMMS_CANONICAL_AUTHORITY_TENANTS` limited to LugsNPlugs, their write/presentation gate stays off; historical behavior remains the pre-Stage-2 path. Reads tolerate missing/empty bindings.

## Rollback note

Application rollback redeploys the prior Stancl/Core pin. Migrated columns remain. Communications received after activation stay in storage; turning the master gate off stops new writes without discarding rows.
