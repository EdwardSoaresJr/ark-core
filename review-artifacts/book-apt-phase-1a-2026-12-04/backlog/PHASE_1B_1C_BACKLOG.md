# Book APT — proposed Phase 1B / 1C backlog

Prioritized for owner + ChatGPT design review. **Does not** include full mobile mechanic dispatch (Stancl #95 expansion).

Legend: **F** = functional defect · **V** = visual preference · **R** = approved existing requirement · **N** = new product proposal · **Owner** = Core / Shop / Ops

---

## P0 — stabilize & unblock

| ID | Item | Type | Owner | Notes |
| --- | --- | --- | --- | --- |
| P0.1 | Land SaaS harness fixes + `HostedShopMailClient` mail_send honor | F | Shop | Local green; needs PR (not Phase 1A merge) |
| P0.2 | Catalog health banner when booking enabled & zero offered services | N/R | Shop | Optional; no auto-publish |
| P0.3 | Confirm production LNP catalog/onboarding with owner (4 services live) | Ops | Ops | Proposal in `catalog/LNP_SERVICE_CATALOG_PROPOSAL.md` — not applied |

## P1 — verification & identity

| ID | Item | Type | Owner | Notes |
| --- | --- | --- | --- | --- |
| P1.1 | Secure portal session reuse (#144) | R | Core (+ thin Shop) | See `portal-144/PORTAL_VERIFICATION_REUSE_PROPOSAL.md` |
| P1.2 | Verification resend cooldown clarity (customer-visible wait copy) | F/V | Shop | Observed in demo cooldown messaging |
| P1.3 | Preserve mandatory verify for unauth / expired / changed contact | R | Core/Shop | Do not weaken |

## P1 — catalog & onboarding

| ID | Item | Type | Owner | Notes |
| --- | --- | --- | --- | --- |
| P1.4 | Optional general_repair / mobile_mechanic onboarding presets UX | R | Shop | Already exist; improve discoverability |
| P1.5 | Empty-catalog customer UX polish (Something else remains) | F/V | Shop | Behavior OK; messaging may improve |
| P1.6 | Owner-approved LNP catalog apply via Builder (not app hardcode) | Ops | Ops | After proposal acceptance |

## P1 — branding continuity

| ID | Item | Type | Owner | Notes |
| --- | --- | --- | --- | --- |
| P1.7 | Optional accent/ink/font tokens in Builder branding | N/V | Shop | No LNP hardcode; Sites-independent |
| P1.8 | Align production LNP header with cerulean / Sites inherit | Ops/V | Ops | Factory `#14304d` today |

## P2 — language, metadata, a11y, ops

| ID | Item | Type | Owner | Notes |
| --- | --- | --- | --- | --- |
| P2.1 | Request vs instant confirmation language audit | R/V | Shop | Receipt language already strong on request path |
| P2.2 | Public booking metadata / canonical behavior | N | Shop/Sites | SEO without Sites dependency |
| P2.3 | Multi-step accessibility (focus, labels, progress) | F | Shop | |
| P2.4 | Operational data transfer staff cues (request → Pick a time) | R | Core | Conversion path works; polish |
| P2.5 | External link + embed docs for tenant-hosted Book APT | R | Shop | Direct links recommended |
| P2.6 | Mobile service-address preservation regression pack | R | Core/Shop | #333; exercised on lnpreview |

## Explicitly out of Phase 1

- Routing / travel optimization / My Day / weekly dispatch / consolidated parts / new map providers  
- Separate mobile mechanic product  
- Portal redesign / editor development  
- Marketing website edits  
- New pricing tiers / second scheduling engine  

## Separation reminder

- Functional defects ≠ visual preferences (tag above).  
- Approved requirements (#144, request default, verification, mobile address) ≠ new proposals (token mapping, SEO).
