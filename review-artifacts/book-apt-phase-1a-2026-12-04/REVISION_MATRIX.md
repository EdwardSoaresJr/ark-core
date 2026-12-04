# Exact Core / SaaS / Shop revision matrix — Phase 1A

| Role | Path / host | Git / pin | Notes |
| --- | --- | --- | --- |
| Evidence branch (this work) | `EdwardSoaresJr/ark-core` `evidence/book-apt-phase-1a-2026-12-04` | tip after evidence commit | Discovery parent preserved |
| Discovery evidence | `evidence/book-apt-discovery-2026-12-04` | bundle `dfec652a…` | Preserved |
| Local Core workspace | `/Users/edwardsoares/Herd/ark-core` | `205129c1…` at Phase 1A start | Unrelated theme dirt left uncommitted |
| Local SaaS (test remediation) | `/Users/edwardsoares/Herd/ark-stancl` | `7b41f78b…` + local harness patches | Core pin `fb602981…` |
| Local demo-comms (LNP review) | `/Users/edwardsoares/Herd/ark-wt/ark-stancl-demo-comms` | `1951906d…` | Core pin `c41b3ec6…`; Herd `ark-demo-local` |
| Production SaaS | `ark-saas-prod-1` `/var/www/ark-stancl` | `5c01b913…` | Core pin `c59e07cc…`; Shop = path package at same HEAD |

Compatible green baseline for the original nine 422s: **SaaS tree with local harness patches + Core pin that includes #290 outbound mail** (`fb602981` locally).
