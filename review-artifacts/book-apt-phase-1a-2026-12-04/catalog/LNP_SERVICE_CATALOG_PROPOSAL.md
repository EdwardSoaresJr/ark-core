# LugsNPlugs — Proposed Book Service Catalog (Owner Review)

**Date:** 2026-12-04  
**Status:** Proposal for Book Service Builder configuration — **not applied** to production  
**Shop model:** Fixed-location general repair (Colorado Springs), **drop-off** visits; diagnostics-first intake  
**Product note:** Customers may select **multiple service cards in one visit**; Core uses **longest-item** visit length when scheduling policy is `drop_off` (current `general_repair` default).

**Explicit omissions:** No prices, no labor-hour guarantees, no promised turnaround. Visit lengths below are **placeholders for scheduling capacity only** — owner must set final minutes/hours in Builder before go-live.

---

## Design principles

1. **Diagnostics-first** — Lead with check-engine / warning lights and “not sure what’s wrong” paths that set `requires_approval` or free-text details, consistent with shop positioning (test before replace).  
2. **Intent-based cards** — Names match how customers describe problems (aligned with website symptom chips), not internal job codes.  
3. **Something else stays** — Keep `offer_describe=true` and align `concern_choices` with categories below so multi-symptom or uncategorized issues still book cleanly.  
4. **Multi-concern** — Encourage “choose everything for this visit” in step hint; wizard already supports multiple checkboxes + one describe path (e.g. Diagnostics + Brakes noise in same request).  
5. **Apply safely** — Use Templates **Add** (not Replace) on any shop that already has custom services; preview + confirm; do **not** auto-apply on existing LNP production without owner sign-off.

---

## Recommended form settings (LNP)

| Setting | Proposed value | Notes |
| --- | --- | --- |
| `intake_mode` | `service_first` | Match symptom-to-service mental model. |
| `offer_describe` | `true` | “Something else” beside catalog. |
| `card_columns` | `2` | Readable grid on mobile/desktop. |
| `show_durations` | `false` | Avoid implying fixed time quotes to customers. |
| `max_vehicles` | `1` | Typical single-vehicle drop-off. |
| `scheduling` | Keep existing Core **request** + **drop_off** | Do not apply `mobile_mechanic` scheduling. |
| **Concern choices** (Branding) | See list in “Other / describe path” | Replaces default `DEFAULT_CONCERNS` when saved. |

**Suggested visit question (optional):** Retain general_repair question — “Will you wait or drop off?” — if still operationally useful.

---

## Proposed service cards (order = Builder `position`)

All services: `location_mode=shop` unless owner later adds mobile.  
**Duration / labor:** Marked **OWNER SET** — configure in Builder per bay capacity; options may override per stage where noted.

### 1. Check engine light & diagnostics

| Field | Proposal |
| --- | --- |
| **Name** | Check engine light & diagnostics |
| **Card description** | Warning lights, stored codes, or “something feels off” — we diagnose before recommending parts. |
| **Visit length** | OWNER SET |
| **Requires approval** | **Yes** (estimate/scope conversation) |
| **Stage 1 — “What are you noticing?”** | Check engine light · Other warning light · Runs rough or stalls · Failed emissions · Not sure — describe below (**details required**) · Something else (**details required**) |

*Maps to category: **CEL / diagnostics**.*

---

### 2. Electrical & computer systems

| Field | Proposal |
| --- | --- |
| **Name** | Electrical & computer systems |
| **Card description** | Batteries, charging, wiring, modules, and electrical gremlins. |
| **Visit length** | OWNER SET |
| **Requires approval** | **Yes** |
| **Stage 1 — “What’s going on?”** | Battery / won’t hold charge · Dim lights or slow crank · Alternator / charging concern · Wiring or fuse issue · Something else (**details required**) |

*Maps to: **Electrical**.*

---

### 3. Starting & charging

| Field | Proposal |
| --- | --- |
| **Name** | Starting & charging |
| **Card description** | No-start, slow crank, or starter/charging system concerns. |
| **Visit length** | OWNER SET |
| **Requires approval** | **Yes** |
| **Stage 1** | Won’t start · Clicks but won’t turn over · Slow crank · Jump-start only works · Something else (**details required**) |

*Maps to: **Starting / charging** (can overlap card 2; owner may merge 2+3 into one card if preferred).*

---

### 4. Brakes

| Field | Proposal |
| --- | --- |
| **Name** | Brakes |
| **Card description** | Noises, pedal feel, and stopping performance. |
| **Visit length** | OWNER SET |
| **Stage 1 — “Which brakes?”** | Front · Rear · Front and rear · Not sure |
| **Stage 2 — “What are you noticing?”** | Squealing · Grinding · Soft or low pedal · Pulsation · Pulls when braking · **Inspection only** (OWNER SET shorter option time if desired) · Something else (**details required**) |

*Maps to: **Brakes**.*

---

### 5. Steering & suspension

| Field | Proposal |
| --- | --- |
| **Name** | Steering & suspension |
| **Card description** | Alignment, tires wearing unevenly, clunks, wander, or harsh ride. |
| **Visit length** | OWNER SET |
| **Stage 1** | Pulls or drifts · Clunk or rattle over bumps · Bouncy or harsh ride · Alignment / tire wear · Something else (**details required**) |

*Maps to: **Steering / suspension**.*

---

### 6. Heating & A/C (HVAC)

| Field | Proposal |
| --- | --- |
| **Name** | Heating & A/C |
| **Card description** | Not heating, not cooling, weak airflow, or HVAC odors. |
| **Visit length** | OWNER SET |
| **Stage 1** | A/C not cold · Heat not warm · Weak airflow · Odd smell · Something else (**details required**) |

*Maps to: **HVAC**.*

---

### 7. Maintenance & fluids

| Field | Proposal |
| --- | --- |
| **Name** | Maintenance & fluids |
| **Card description** | Oil service, filters, fluids, and factory-style maintenance visits. |
| **Visit length** | OWNER SET |
| **Stage 1 — “What do you need?”** | Oil change · Filters (air/cabin/fuel) · Fluid top-off or flush · Factory / mileage service · Not sure |
| **Stage 2 (optional, oil only)** | Conventional · Synthetic blend · Full synthetic · High mileage · Shop recommends |

*Maps to: **Maintenance**.*

---

### 8. Engine & drivability

| Field | Proposal |
| --- | --- |
| **Name** | Engine & drivability |
| **Card description** | Power loss, overheating, leaks, transmission feel, or how the vehicle drives. |
| **Visit length** | OWNER SET |
| **Requires approval** | **Yes** |
| **Stage 1** | Overheating · Power loss · Transmission shifts poorly · Fluid leak noticed · Vibration while driving · Something else (**details required**) |

*Maps to: **Engine / drivability**.*

---

### 9. Pre-purchase inspection (PPI)

| Field | Proposal |
| --- | --- |
| **Name** | Pre-purchase inspection |
| **Card description** | Independent inspection before you buy a used vehicle. |
| **Visit length** | OWNER SET |
| **Requires approval** | **Yes** |
| **Stage 1** | Buying from dealer · Private party · Already purchased — baseline check · Something else (**details required**) |

*Maps to: **PPI**.*

---

### 10. Other — describe your concern

Use the product’s **Something else** path (`offer_describe`) rather than a duplicate catch-all card **unless** owner wants a routed card with a linked `describe_service_id` (quick-template pattern).

**Proposed `concern_choices` (chips on describe / Something else):**

- Check engine light & diagnostics  
- Electrical  
- Starting & charging  
- Brakes  
- Steering & suspension  
- Heating & A/C  
- Maintenance  
- Engine & drivability  
- Pre-purchase inspection  
- **Other / multiple concerns** (encourages free-text for multi-issue visits)

---

## Multi-concern booking (how customers use it)

| Scenario | Supported today |
| --- | --- |
| CEL + brake noise same visit | Select **Check engine light & diagnostics** + **Brakes**; complete each card’s option stages. |
| “Three different things” | Select multiple cards **or** one card + **Something else** with narrative in `concern`. |
| Unclear symptom | **Something else** or Diagnostics stage-1 **Not sure** with required details. |
| Scheduling time | Core plans one request using **max** duration among selected work items under `drop_off`. Owner should set conservative service-level times. |

---

## Implementation options (owner picks one)

| Option | Action |
| --- | --- |
| **A — Manual** | Enter the nine cards above in Book Service Builder; set times and approval flags; paste concern choices in Branding. |
| **B — Starter + edit** | **Add starter services** (`general_repair`) then rename/add/reorder to match this proposal (keeps existing general_repair question). |
| **C — Future template** | Add `lugs_n_plugs` preset in code mirroring this document; apply via Templates with preview (same safeguards as `general_repair`). |

**Do not** use **Replace my services** on LNP production if any live customizations must be preserved.

---

## Review checklist for owner

- [ ] Confirm nine categories vs merging Electrical + Starting/charging  
- [ ] Set real `duration_minutes` / optional `labor_hours` per card and heavy options  
- [ ] Confirm which cards require **Always needs your approval**  
- [ ] Align concern chips with final card names  
- [ ] Walk through `/book` on staging: empty catalog guard, multi-select, Something else, receipt wording (request not confirmed)  
- [ ] Sign off before any production Builder apply  

---

**Release:** Proposal only — not deployed to `lugsnplugs.arksms.com`.