# Engineering Standards

## Document Protection

Architecture documents are **reviewed**. Implementation documents are **updated**.

| Document | Change policy |
|----------|---------------|
| `ARCHITECTURE.md` | Architecture review required |
| `adr/` | Immutable once accepted - supersede, never edit |
| `STANDARDS.md` | Architecture review required |

Treat `docs/engineering/adr/` and permanent architecture docs like a core domain model: almost never change without intentional architecture review. A CODEOWNERS rule (or team convention) should protect these paths.

Domain canonical architecture (e.g. `docs/communications/ark-voice-endpoint-architecture-v1.md`) follows the same review discipline - it does not live under `docs/engineering/`. Communications architecture entry point: [docs/communications/README.md](../communications/README.md) (owner Inbox contract + comparative study).

## Architectural Rules

- Authorities never read projections.
- Projections never mutate authorities.
- GET endpoints never allocate business identity.
- Business identity belongs to authorities.
- Hardware identity belongs to devices.
- Authorities are stable; projections are disposable; no projection may become an authority. ([ADR-0005](adr/ADR-0005-authorities-are-stable-projections-are-disposable.md))

## ADRs

- Never edit an accepted ADR.
- Supersede with a new ADR: `ADR-0005 supersedes ADR-0003`.
- Preserve history; do not rewrite decisions.

## Pull Requests

- One milestone.
- One PR.
- One review.
- Stop.

## Process Rules

- Observe → measure → automate. Same sequence as product features.
- **Automation follows stable process. Never the other way around.**
- **Complexity must earn its existence.** No subsystem, daemon, MCP server, or orchestration layer ships because it is interesting. It ships because repeated pain is named and measured.
- **Every new subsystem must begin as observation before becoming automation.**

  ```
  Queue          → Observe → Metrics → Automation
  Provisioning   → Observe → Projection → Firmware
  Engineering    → Observe → Dashboard → Daemon → MCP
  ```

- Do not build task queues, MCP servers, daemons, or orchestration before the manual process is stable and repeated pain is observed.
- The filter for every proposed feature: **What repeated pain does this remove today?** If it cannot answer, it waits.

## ARK Forge (Agent 2)

ARK Forge is an **engineering workbench** - observability, workspace, task running (earned later). The dashboard is one projection.

| Layer | Role |
|-------|------|
| Git + `docs/engineering/` | Engineering truth |
| **Forge Core** | Workstation capability truth - capability graph, never product domain |
| **Workbench (Flutter)** | Views only - projection + capability invoke |

Agent 2 bounded context: **ARK Forge only.** Do not pull ARK Voice into Forge reviews. Agent 1 ships product code and ignores Forge.

Friction notebook: [forge-observation-notebook.md](research/forge-observation-notebook.md). Record friction, not solutions.

## Implementation discipline

- Stop after the requested change.
- Do not redesign frozen architecture.
- Put surprising deviations in the PR description. Do not keep a parallel implementation diary.

## Customer shell contract

**Status:** Stable - do not revisit without compelling reason. Product boundary: [ark-core-website-boundary.md](../platform/ark-core-website-boundary.md).

**Rule:** No customer-facing page may bypass `x-customer.shell` without an **explicit documented exception** in the PR.

Delegates are allowed - they must render through the shell:

- `x-public.lead-intake` → `x-customer.shell`
- `x-portal.app` → `x-customer.shell`

**Legitimate exceptions** (document when used):

- Emergency maintenance page
- Authentication callback
- Error pages (when a full shell would break recovery)
- Health checks (`/up`, probes)
- ARK Sites public marketing pages when Website Layout mode is `designed` or `none` (or a page explicitly omits Core header/footer): the page still renders through `x-customer.shell` for document/`head`/theme CSS, but may set `showNav`, `showFooter`, and `showThemeToggle` to false so Sites owns presentation. Portal, Book APT, and other Core operational surfaces keep full Core chrome.

**Must inherit the shell:** lead intake, estimates, payments, vehicle history, approvals, portal, booking, and any other normal Core customer workflow. Marketing page *composition* may be owned by ARK Sites Website Layout; Core still owns the shell document unless a listed exception applies.

**Vocabulary:** Customer UI uses Sign In, My Account, My Vehicles, My Repairs, My Estimates. `portal.*` routes and `Portal*` classes are implementation detail - not customer copy. Shared user-facing language baseline (draft): [PRODUCT_LANGUAGE.md](PRODUCT_LANGUAGE.md).

**When customer-shell work is allowed:**

1. A page violates the shell contract
2. Production visual drift between anonymous and authenticated states
3. A customer-facing flow breaks

No other customer-shell or doctrine refinement without compelling production reason.

---

## Active sprint (2026-07)

**Communications Workspace v1** - lead → reply → revenue slice. Not Communications v2.

Contract: [communications-workspace-sprint-v1.md](../communications/communications-workspace-sprint-v1.md)

Owner Inbox behavioral contract, Alternative A implementation plan, and architecture research: [docs/communications/README.md](../communications/README.md). Product Stage work waits on plan acceptance.

Metric: median first-response time (lead submitted → advisor first outbound). Advisor effort target ≤ 30s (click → send). Growth is parallel maintenance, not primary lane.

**Operational rule:** Every conversation always has someone whose turn it is. Advisor's turn → Needs Attention. Customer's turn → off attention.

## Accessibility

Customer-facing and staff-facing UI targets [WCAG 2.2 Level AA](https://www.w3.org/TR/WCAG22/). Canonical standard: [ACCESSIBILITY.md](ACCESSIBILITY.md). Mapping, manual checklist, and release acceptance: [ACCESSIBILITY_WCAG_MAPPING.md](ACCESSIBILITY_WCAG_MAPPING.md), [ACCESSIBILITY_MANUAL_CHECKLIST.md](ACCESSIBILITY_MANUAL_CHECKLIST.md), [ACCESSIBILITY_RELEASE.md](ACCESSIBILITY_RELEASE.md).

Do not claim ADA compliance or full WCAG conformance without evidenced evaluation. Automated checks are required where harnesses exist; they are not sufficient alone.

## Naming

- Prefer authority terminology over CRUD terminology.
- Prefer projections over caches.
- Prefer explicit names over abbreviations.
