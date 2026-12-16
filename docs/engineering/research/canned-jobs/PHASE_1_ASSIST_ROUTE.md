# Finding: unregistered `/historical-recall/assist`

**Status:** Investigation only. Do not expand Phase 1 into Dragon Assist.  
**Product boundary:** Dragon is commercial AI and belongs to ARK Shop, not standalone Core.

## What exists

| Piece | Path | Behavior |
| --- | --- | --- |
| Registered recall | `GET /app/repair-orders/{repairOrder}/work-templates/{workTemplate}/historical-recall` · `HistoricalWorkRecallController` · `repair_orders.manage` | Working I0 read-only recall |
| Registered apply | `POST .../work-templates/apply` | Working I0 apply |
| Client URL | `resources/views/operations/repair-orders/partials/workspace-modal/host.blade.php` `assistUrlTemplate` = `/app/repair-orders/{id}/work-templates/__TEMPLATE__/historical-recall/assist` | Built on every Common Job picker |
| Poll URL | `assistStatusUrlTemplate` = `/app/repair-orders/{routeKey}/dragon-assist/__ASSIST__` | Also unregistered in `routes/` |
| Client | `resources/js/ark-saved-work-picker.js` `requestAssist()` | After recall `tier !== 'none'`, **POST**s the assist URL |
| UI slot | host blade “Dragon reviewing…” / “Dragon Assist” | Shown only if `assistStatus` / `assist.available` |
| Core routes | `routes/web.php` | **No** `historical-recall/assist` and **no** `dragon-assist` route |
| Design note | `docs/dragon/dragon-assist-bridge-v1.md` | Describes a Dragon bridge that is not wired in this Core tree |

## Reproduction

1. Sign in as an advisor (`repair_orders.manage`) on a local shop with at least one active work template and comparable historical labor so recall tier is not `none`.
2. Open an editable repair order.
3. Add Work → Common Job. Select that template.
4. Browser network: `GET .../historical-recall` succeeds and the Historical Recall card renders.
5. Immediately: `POST .../historical-recall/assist` returns **404** (or the staff 404 HTML). The client `catch` / `!response.ok` path sets `assistStatus` to null.
6. Apply still submits to the registered apply route. Historical hours confirmation still uses the recall payload.

If recall tier is `none`, the client never POSTs assist.

## Disposition

This is an **obsolete / unwired client reference**, not a broken apply or recall workflow.

- Deterministic Historical Work Recall remains the active path.
- Dragon Assist UI stays hidden because the POST never succeeds.
- Core Phase 1 must not add Dragon routes, Reverb assist jobs, or Shop Dragon credentials.
- Phase 1c may stop issuing the unregistered POST when the picker is already being edited, as dead-call cleanup. That cleanup is optional and must not grow into an assist feature.
- Independent QA: picker apply/recall still works when the assist POST 404s.

Do not treat this finding as authorization to implement Dragon in Core.
