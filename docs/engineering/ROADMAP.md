# Engineering Roadmap

High-level engineering milestones for ARK Voice endpoint infrastructure.

---

## Phase 1 - Device Identity

Establish the authority layer for communication devices and workstations. Hardware identity lives on devices; business identity lives on workstations and telephony extensions. Schema, models, and the provisioning namespace scaffold so future work has a single truth source.

---

## Phase 2 - Endpoint Management

Operational surfaces and actions for registering, linking, and lifecycle-managing communication devices against workstations. Device appears in ARK, links to workstation, and is ready for configuration projection - without manual firmware or vendor tooling.

---

## Phase 3 - Telephony Projection

Wire endpoint configuration projection to telephony authority. Known devices receive generated provisioning output from `EndpointConfigurationProjection` via vendor builders. Asterisk and SIP registration consume projections; they do not own identity.

---

## Phase 4 - Communications Engine

Full shop voice fabric: call routing, BLF, paging, presence, and transport integration - all reading from ARK authority and projecting onto Asterisk and devices. Built only after Phases 1–3 prove the authority/projection boundary on the floor.

---

## Future — Repair order header UI/UX refinement

**Status:** Documented backlog only. Not in progress. Frozen four-section layout (Customer · Vehicle · Visit · Service History) remains accepted after Core #337.

**Scope when opened as its own initiative:**

- Information hierarchy and conditional display of relevant fields
- Typography, spacing, alignment, and overall visual cohesion
- Compactness without losing quick-access controls
- Responsive behavior across desktop, tablet, and mobile
- Consistent quick-access patterns (warranty, contacts, history) without nested management forms in the header

Do not reopen header redesign as part of contacts/warranty follow-ups.
