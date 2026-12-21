# Communications architecture index

Authoritative entry point for ARK communications architecture in this repository.

Product boundary and the shared workspace exception remain in [docs/PRODUCT_BOUNDARY.md](../PRODUCT_BOUNDARY.md). Do not restate that policy here.

## Start here

| Document | Role |
| --- | --- |
| [Owner Inbox architectural contract](owner-inbox-architectural-contract.md) | **Owner-approved behavioral requirements** for the unified Inbox. Binding for product and engineering decisions. |
| [Alternative A implementation plan](alternative-a-implementation-plan.md) | **Concrete Stage 1–3 plan** (accepted). Stage 1 in progress under owner authorization; production migrate/deploy still gated. |
| [Stage 1 decisions & acceptance](evidence/alt-a-stage1-decisions-and-acceptance-2026-12.md) | Decision record + local test evidence for Stage 1 |
| [Stage 1 performance baseline](evidence/alt-a-stage1-performance-baseline-2026-12.md) | Pre/post performance measurements |
| [Comparative architecture study (2026-12)](comparative-architecture-study-2026-12.md) | Research evidence vs Chatwoot CE, Respond.io, and Quo/OpenPhone. Alternative A is the preferred direction; see the implementation plan for scope. |
| [Channel extensibility contracts (2026-12)](channel-extensibility-contracts-2026-12.md) | Existing resolve/record/activity path for email, Messenger, portal, and additional providers (contracts only). |
| [Inbox omnichannel architecture](inbox-omnichannel-architecture.md) | Channel/provider registry, delivery resolver, Inbox completeness, standalone email send and mailbox receive, and remaining activation gates. |
| [Provider integration guide](provider-integration-guide.md) | How to add a provider for an existing channel and prove delivery, not only discovery. |
| [Channel integration guide](channel-integration-guide.md) | What a new channel requires beyond a new provider. |
| [Acceptance remediation ledger](evidence/communications-acceptance-remediation-ledger.md) | Finding-by-finding status after the independent acceptance audit. |
| [Communications suite classification](evidence/communications-suite-classification-2026-12-19.md) | Cause and disposition of the audit Communications failures, errors, and skips. |
| [Remediation performance comparison](evidence/communications-remediation-performance-2026-12-19.md) | Local Inbox timings on the acceptance-audit SQLite fixture. Not hosted or production proof. |
| [Send-path audit](evidence/communications-send-path-audit-2026-12-19.md) | Conversation, staff, and verification send paths and remaining durability limits. |
| [Path classification](evidence/communications-path-classification-2026-12-20.md) | Remaining keyword, OTP, notice, unrouted, and fallback paths, plus the H-08 owner decision. |
| [Data integrity remaining requirement](evidence/communications-data-integrity-remaining-2026-12-19.md) | Production history was not available. Cutover still needs an authorized read-only pass. |
| [Meta Messenger owner setup](meta-messenger-owner-setup.md) | Consolidated Meta app, Login for Business, webhooks, App Review, and Human Agent gates for hosted Messenger. |
| [Final stabilization evidence (2026-12)](evidence/alt-a-stabilization-2026-12/README.md) | Ownership fix, upgrade/rollback, perf compare, collaboration, tooling. |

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
2. Implementation sequence and gates → [alternative-a-implementation-plan.md](alternative-a-implementation-plan.md) (after owner acceptance of that plan).
3. Evidence, ERDs, alternatives, risks → [comparative-architecture-study-2026-12.md](comparative-architecture-study-2026-12.md).
4. Documentation alone does not authorize migrations, reconciliation, deployment, or product code. Stage work requires acceptance of the implementation plan, then stage-scoped PRs.

## Agent guidance

Agents working on communications must read this index and the owner contract before proposing Inbox changes. See also [AGENTS.md](../../AGENTS.md) and [docs/engineering/STANDARDS.md](../engineering/STANDARDS.md).

- [Channel extensibility contracts (2026-12)](channel-extensibility-contracts-2026-12.md)
- [Inbox omnichannel architecture](inbox-omnichannel-architecture.md)
