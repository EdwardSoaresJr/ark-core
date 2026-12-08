# Communications architecture index

Authoritative entry point for ARK communications architecture in this repository.

Product boundary and the shared workspace exception remain in [docs/PRODUCT_BOUNDARY.md](../PRODUCT_BOUNDARY.md). Do not restate that policy here.

## Start here

| Document | Role |
| --- | --- |
| [Owner Inbox architectural contract](owner-inbox-architectural-contract.md) | **Owner-approved behavioral requirements** for the unified Inbox. Binding for product and engineering decisions. |
| [Comparative architecture study (2026-12)](comparative-architecture-study-2026-12.md) | Research evidence vs Chatwoot CE, Respond.io, and Quo/OpenPhone. Records **Alternative A** as the current recommended approach (pending detailed implementation approval). |

## Frozen doctrine (companions)

These documents remain in force. The owner contract and comparative study explain gaps between doctrine and the deployed Inbox; they do not silently rewrite frozen doctrine.

| Document | Role |
| --- | --- |
| [Communications foundational doctrine v1](communications-foundational-doctrine-v1.md) | Transport vs product; Conversation as authority; Twilio as adapter |
| [ARK Conversations v1](ark-conversations-v1.md) | Six Ones; Conversations as operational memory |
| [Communications bounded context v1](communications-bounded-context-v1.md) | Authority / projection boundaries |
| [Customer conversation reconciliation](customer-conversation-reconciliation.md) | Hub claim-without-merge forward path; reconciliation remains unauthorized for production |

## Voice and workspace companions

| Document | Role |
| --- | --- |
| [ARK voice endpoint architecture v1](ark-voice-endpoint-architecture-v1.md) | Device / endpoint configuration |
| [Communications workspace sprint v1](communications-workspace-sprint-v1.md) | Historical workspace sprint contract |
| [Communications authority](../communications-authority.md) | Broader authority map (repo root under `docs/`) |

## How to use these docs

1. Behavioral “must” language → [owner-inbox-architectural-contract.md](owner-inbox-architectural-contract.md).
2. Evidence, ERDs, alternatives, risks → [comparative-architecture-study-2026-12.md](comparative-architecture-study-2026-12.md).
3. Implementation programs need a separate, explicit authorization. Documentation here does not authorize migrations, reconciliation, deployment, or product code.

## Agent guidance

Agents working on communications must read this index and the owner contract before proposing Inbox changes. See also [AGENTS.md](../../AGENTS.md) and [docs/engineering/STANDARDS.md](../engineering/STANDARDS.md).
