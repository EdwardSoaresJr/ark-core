# I0 local browser acceptance evidence

**Environment:** isolated Herd site `https://ark-i0-integrity.test` → worktree `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Database:** sqlite `database/i0_browser.sqlite` (not production; not shared `ark` MySQL)  
**Fictional actor:** `i0-advisor@example.test` / fictional customer `I0 Browser` / 2017 Toyota Tacoma  

## Distinction of evidence types

| Kind | What it proves | What it does not prove |
| --- | --- | --- |
| Pest automated suite | Server policy / regressions | Visual UX |
| `scripts/i0-browser-acceptance.php` | Scripted local companion matrix on seeded sqlite | Interactive advisor UX |
| Interactive browser (Cursor browser tools) | Real login + worksheet observation | Full 15-step closeout if interrupted |

Do **not** treat HTML greps or black screenshots as complete visual acceptance.

## Interactive browser (remediation pass)

**Observed live:**

1. Signed in as `i0-advisor@example.test` at `/app/login`.
2. Opened RO #7 (`I0 browser remediation`) with canned job **I0 Brake Job Browser** applied (`part_cost_cents=null`, sell unresolved / cost unknown).
3. Worksheet instruments showed **Margin → Incomplete / Incomplete cost** (orange), Parts Ordered 0/1, labor present, part sell $0.00.
4. Add Work still lists **Engine Oil Service**, **Testing Package**, and **Common Job** as separate authorities.
5. Screenshot saved: `browser/05-ro7-incomplete-margin.png`.

**Not completed interactively this pass:** full edit → resolve sell → ack → enter cost → authorize → invoice → pay → post click-through (history modal / guest view interruption). Those transitions remain covered by Pest + companion script.

## Scripted companion matrix (prior + re-run)

Companion runner: `scripts/i0-browser-acceptance.php`

| # | Scenario | Result |
| --- | --- | --- |
| 1 | Apply canned job with unknown part cost | Machine-checkable unknown / unresolved |
| 2 | Customer estimate while sell unresolved | Blocked server-side |
| 3 | Known sell + unknown cost without ack | Blocked until acknowledgment |
| 4 | After unknown-cost acknowledgment | Estimate token issued; profitability still unknown until cost entered |
| 5 | Resolve acquisition cost | Profitability known; readiness clear |
| 6 | Authorize unresolved / approve complete | Unresolved blocked; complete concern approved while unresolved deferred |
| 7 | Multi-labor historical prepare | Median 3.25h → **2.17** + **1.08** |
| 8 | Engine Oil + Testing Package | Remain separate Add Work authorities |

## Artifacts

- `browser/05-ro7-incomplete-margin.png` — interactive screenshot (Margin Incomplete)
- `browser/01-state-before.json`
- `browser/02-acceptance-matrix.json`
- `browser/02-acceptance-run-remediation.log`
- `browser/snippets/*` — prior HTML greps (supporting only)

## Notes

- Site `.env` was temporarily pointed at `i0_browser.sqlite` for this pass and restored afterward.
- Automated Pest suite remains authoritative for regression (`evidence/I0_TEST_RUN.md`).
