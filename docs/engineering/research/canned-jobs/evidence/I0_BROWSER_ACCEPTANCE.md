# I0 local browser acceptance evidence

**Environment:** isolated Herd site `https://ark-i0-integrity.test` → worktree `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Database:** sqlite `database/i0_browser.sqlite` (not production; not shared `ark` MySQL)  
**Fictional actor:** `i0-advisor@example.test` / fictional customer `I0 Browser` / 2017 Toyota Tacoma  

## Distinction of evidence types

| Kind | What it proves | What it does not prove |
| --- | --- | --- |
| Pest automated suite | Server policy / regressions | Visual UX |
| `scripts/i0-browser-acceptance.php` | Scripted companion matrix on seeded sqlite | Interactive advisor UX |
| `scripts/i0-browser-e2e-closeout.php` | Scripted full financial closeout (sell→ack→cost→auth→invoice→pay→post) | Visual layout |
| Interactive browser (Cursor browser tools) | Real login + worksheet observation | May be interrupted; screenshots can black-frame |

Do **not** treat HTML greps or black screenshots as complete visual acceptance.

## Scripted E2E closeout (primary financial path)

Runner: `scripts/i0-browser-e2e-closeout.php`  
Artifact: `browser/06-e2e-closeout.json`  
RO: fictional **#8**

| Step | Result |
| --- | --- |
| Establish selling price | `unit_price_cents=15600`, fitment confirmed |
| Acknowledge unknown acquisition cost | acknowledged; estimate token issued; profitability still unknown |
| Enter actual acquisition cost | `part_cost_cents=4200`; gross margin 73%; profitability known |
| Posting eligibility | `blocking_reason=null`, `ready_to_post=true` |
| Post | `posted_at` set |

Oil Service and Testing Package remain separate specialized Add Work authorities (companion matrix + interactive Add Work observation).

## Interactive browser

**Observed live:**

1. Signed in as `i0-advisor@example.test`.
2. Worksheet instruments showed **Margin → Incomplete / Incomplete cost** when acquisition cost unknown.
3. Add Work lists **Engine Oil Service**, **Testing Package**, and **Common Job** separately.
4. Screenshot `browser/05-ro7-incomplete-margin.png` (earlier remediation pass).

**Interrupted / unreliable:** some later screenshot captures returned black frames; Close-history click timed out once. Scripted closeout JSON remains the machine-checkable proof for the 15-step financial path.

## Scripted companion matrix (prior)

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
- `browser/06-e2e-closeout.json` — scripted E2E closeout
- `browser/01-state-before.json`
- `browser/02-acceptance-matrix.json`
- `browser/snippets/*` — prior HTML greps (supporting only)

## Notes

- Site `.env` was temporarily pointed at `i0_browser.sqlite` for browser passes and restored to MySQL `ark` / `https://ark-core.test` afterward.
- Automated Pest suite remains authoritative for regression (`evidence/I0_TEST_RUN.md`).
