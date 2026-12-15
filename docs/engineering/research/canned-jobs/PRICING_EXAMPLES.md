# Canned job pricing examples

Research inputs only. Numbers are **fictional illustrations** unless noted. Subtotals before tax/fees unless specified. Do not treat as LugsNPlugs production costs.

**Verified local shop labor rate (Herd ark-core):** `default_labor_rate_cents = 16500` → **$165/hr**. Planned **$185/hr** is hypothetical for rate-change scenarios.

## A — Dynamic diagnostic assessment

| | At $165 | At $185 (hypothetical new shop rate) |
| --- | --- | --- |
| 1.00 billed hour, no template rate | $165.00 | $185.00 on **new** apply |
| Existing approved/historical RO | Unchanged snapshot | Unchanged |

**Current ARK:** matches — null labor rate uses shop defaults at apply.  
**Proposed:** keep; document “dynamic” policy on template.

Internal diagnostic steps are guidance, not confirmed failure evidence.

## B — Fixed inspection (illustrative $199.99)

Configured 1.5 billed hours. Nominal labor at $165 = $247.50; at $185 = $277.50. Fixed sell $199.99 → effective revenue/hour ≈ $133.33.

With fictional direct labor cost $45/hr → direct cost $67.50; GP $132.49; margin 66.25%.

**Current ARK:** approximate via explicit labor rate/menu price or fee; **no** package subtotal object.  
**Proposed:** explicit package subtotal + auditable allocation; rate changes do not alter locked package until edited.

Pre-trip $129.99 same pattern.

## C — Vehicle-dependent front brakes (illustrative)

Pads cost $80 → sell $156 @ 95% markup; rotors 2×$70 → 2×$136.50; labor 2.0h @ $165 = $330; parts sell $429; parts cost $220; subtotal $759.

**Current ARK (verified demo path):** null costs → **$0/$0** parts; labor 1.5h × $165 = $247.50 on seeded template — **not** the illustrative priced job.  
**Proposed:** unresolved requirements until sourced; matrix/manual after cost known; no inventory decrement on apply.

Unknown ≠ zero.

## D — Oil change (illustrative)

0.3h × $165 = $49.50; 5 qt × $5 cost @ 30% = $32.50 sell; filter $8 @ 150% = $20; dynamic subtotal $102; parts cost $33. Extra qt +$6.50 dynamic. Contrast fixed $99 up to 5 qt.

**Current ARK:** Engine Oil Service is a **separate** maintenance authority; WorkTemplate oil package not first-class.  
**Proposed:** either template policy with included qty + extra terms, or keep oil package authority and reference canned job later — owner decision.

## E — Sublet (illustrative)

Vendor cost $80, sell $120, GP $40 (33.33%).

**Current ARK:** RO supports Add Sublet; **templates cannot author sublet**.  
**Proposed:** allow sublet blueprint + preferred vendor suggestion; capture actual acquisition vendor on RO line.

## F — Mixed-tax fixed package (illustrative)

Labor $150 nontaxable (example assumption), parts $100 taxable, package $200 → proportional labor $120 / parts $80; 8% parts tax $6.40; total $206.40 before fees.

**Current ARK:** no package allocator.  
**Proposed:** allocation method chosen at template; apply persists line cents; tax engine runs normally; finalized snapshots immutable.

## Acceptance questions (unchanged)

For each case compare existing vs proposed, authoritative calculations, current vs historical price, cost confidence, overrides, rounding, tax/fee inclusion, customer document, profitability presentation. Model null vs genuine zero, fixed vs current, quantity changes, multi-labor lines, approval protection.

See also [PRICING_ARCHITECTURE.md](PRICING_ARCHITECTURE.md).
