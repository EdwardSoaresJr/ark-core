# Owner-accepted architectural decisions

**I0 implementation:** merged PR [#381](https://github.com/EdwardSoaresJr/ark-core/pull/381) at `9001a41711faacf01245cc8a540c5bf667ece4ef`.  
**Phase 1 direction:** owner approved 2026-12-15. Capability mapping approved. Independent review of `1803acba` was CONDITIONAL PASS. Phase 1a and Phase 1b are merged on canonical main. See [PHASE_1A_CLOSURE.md](PHASE_1A_CLOSURE.md) and [PHASE_1B_CLOSURE.md](PHASE_1B_CLOSURE.md). Phase 1c application implementation has not started.

These decisions close the corresponding rows in [OPEN_DECISIONS.md](OPEN_DECISIONS.md). Fixed package allocation and fee inclusion remain Phase 2.

| ID | Decision | Owner acceptance |
| --- | --- | --- |
| D1 | User-facing terminology Phase 1: **Canned Jobs** | Accepted |
| D2 | First-class operational library in Phase 1 | Accepted |
| D3 | Delegated catalog management. Approved mapping: create (including duplicate and save-as), manage existing, catalog pricing. Create does not imply manage. Apply stays `repair_orders.manage`. Phase 1a delegates individual extras. Role-wide default edits stay deferred until owner/admin authorization is accepted. Durable role denies remain in `ark_role_permission_denies`. | **Accepted (Phase 1)** |
| D4 | Catalog pricing authority is independent of RO `pricing.override`. Discounting an RO does not grant reusable catalog pricing. | **Accepted (Phase 1)** |
| D5 | Save existing Repair Actions as reusable canned jobs | Accepted |
| D6 | Customizable organizational categories; owner initial list; stable keys; uncategorized templates preserved; categories do not control rates, matrices, tax, or reporting | **Accepted (Phase 1)** |
| D7 | Dynamic + legacy line prices in Phase 1; fixed/mixed Phase 2 | Accepted |
| D8 / D22 | Fixed package allocation and fee inclusion | **Still Phase 2** — not authorized |
| D9 | Unknown cost ≠ intentional zero | Accepted — I0 |
| D10 | Known sell + unknown cost: customer docs after ack; GP unknown | Accepted — I0 |
| D11 / D12 | Unresolved sell/fitment gates | Accepted — I0 |
| D13–D15 | Historical work-group recall, proportional hours, server validation | Accepted — I0 |
| D16 | Oil Service and Testing Packages remain separate | Accepted |
| D17 / D18 | Sublet and preferred vendor on templates | Phase 2 |
| D19 | I0 before library UX | Accepted — I0 shipped |
| D20 | Legacy zero-cost lines forward-only | Accepted |
| D21 | Audit `ArkCapability` first. Dedicated capabilities only where existing ones cannot express D3/D4. No competing permission system. | **Accepted** — mapping approved; see [PERMISSIONS_MATRIX.md](PERMISSIONS_MATRIX.md) |
| D23 | Program/RepairPal vs fixed package | Phase 2 |

Also accepted throughout: extend WorkTemplate/Line; apply-and-detach; preserve RO financial authorities and historical snapshots; Core independence from proprietary services; defer inventory, purchasing automation, advanced applicability.

## Explicitly out of Phase 1

Fixed/mixed package allocator, preferred vendors, sublet templates, inventory, Oil/Testing merge, Business Planner, production deploy, SaaS Core pin.
