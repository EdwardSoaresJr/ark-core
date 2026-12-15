# I0 local browser acceptance evidence

**Environment:** isolated Herd site `https://ark-i0-integrity.test` → worktree `/Users/edwardsoares/Herd/ark-core-i0-integrity`  
**Database:** sqlite `database/i0_browser.sqlite` (not production; not shared `ark` MySQL)  
**Fictional actor:** `i0-advisor@example.test` / fictional customer `I0 Browser` / 2017 Toyota Tacoma  
**Head SHA under test:** `f344c854a3fc23e6bf1a82200cfc18d85b39b666`

## Scenarios demonstrated

| # | Scenario | Result |
| --- | --- | --- |
| 1 | Apply canned job with unknown part cost | `part_cost_cents=null`, `acquisition_cost_basis=unknown`, `selling_price_basis=unresolved`; worksheet footer: “Acquisition cost is unknown — not treated as zero COGS.” |
| 2 | Customer estimate while sell unresolved | Blocked server-side (`CreateOrReuseEstimateAccessTokenAction`) |
| 3 | Known sell + unknown cost without ack | Blocked until acknowledgment |
| 4 | After unknown-cost acknowledgment | Estimate token issued; profitability still unknown |
| 5 | Resolve acquisition cost ($42.00) + sell ($156.00) | Profitability known; readiness clear |
| 6 | Approve unresolved concern / approve unrelated complete concern | Approving unresolved blocked; complete concern → `approved` while unresolved deferred |
| 7 | Multi-labor historical prepare | Median 3.25h → applied **Qty 2.17** + **Qty 1.08** with `historical_work_recall` override provenance |
| 8 | Engine Oil Service + Testing Package | Still separate Add Work authorities alongside Common Job |

## Artifacts

- `browser/01-state-before.json` — unknown cost apply state  
- `browser/02-acceptance-matrix.json` — full step matrix  
- `browser/02-acceptance-run.log` — script stdout  
- `browser/snippets/01-unknown-cost.txt` — HTML grep: unknown-cost footer + specialized services  
- `browser/snippets/03-specialized-services.txt` — Oil / Testing / Common Job remain distinct  
- `browser/snippets/04-historical-prepare.txt` — Qty 2.17 / 1.08 + historical_work_recall  

Companion runner (local only): `scripts/i0-browser-acceptance.php`

## Notes

- Browser MCP viewport screenshots were unreliable (black frame / history overlay). Acceptance is evidenced via authenticated HTML greps + JSON matrix against the same local I0 site.  
- Automated Pest suite remains authoritative for regression (`evidence/I0_TEST_RUN.md`: 44 passed / 141 assertions).
