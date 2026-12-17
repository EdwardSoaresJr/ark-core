# Slice I-B Ready Pickup `closed_at` reader audit

**Status:** Source audit on canonical main `3359a555f096b1a683963e5a82d5a77a8e08f7df`. Not implemented. I-B overlapping lifecycle and financial writer implementation remains HOLD until the accepted payment collection-reservation authority is integrated into canonical Core main.
**Requirement:** Ready Pickup is not financial closeout and must not stamp `closed_at`.

## Writers

| Source | Behavior |
| --- | --- |
| `RepairOrderLifecycleTransition` | Writes `closed_at` when the target is Ready Pickup or any terminal slug |
| `RepairOrderOperationalDates::receivesCloseDate` | True for terminal status or Ready Pickup |
| `RepairOrderOperationalDates::applyClose` | Sets `closed_at` if empty |
| Import date backfill | `ark:backfill-imported-repair-order-dates` can write imported `closed_at` |

I-B changes the Ready Pickup writer. It does not rewrite historical Ready Pickup `closed_at` values during migration. Those rows belong in the historical inventory.

## Readers that can treat Ready Pickup as closed if `closed_at` is set

| Reader | Current use | I-B requirement |
| --- | --- | --- |
| `OperationalReportDateScope::closedAtSql` | `COALESCE(closed_at, updated_at)` for completed statuses, including Ready Pickup | A completed-status window must not treat Ready Pickup as Closed |
| `OperationalReportDateScope::closedBetween` | Completed statuses in a `closed_at` window | Stop counting Ready Pickup as a closed completion |
| `OperationalReportDateScope::archiveClosedBetween` | Already limited to Closed | Keep Closed-only |
| `RepairOrder::displayClosedAt` | Returns `closed_at` for terminal or Ready Pickup | Ready Pickup must not present a close date |
| Repair order show workspace | Editing gated when `closed_at` is blank | Ready Pickup must remain editable according to current non-terminal rules |
| `CustomerVehicleDetailProjection::visitOccurredAt` | Prefers `closed_at` | A Ready Pickup stamp must not become the visit-closed time |
| `CustomerRecognitionProjection` | Last visit uses Closed plus `closed_at` | Keep Closed-only. Do not let Ready Pickup look like a completed visit close |
| `OilChangeStickerPrintContext` | Falls back to `closed_at` | Ready Pickup must not become the sticker close date |
| Portal vehicle document and detail tests | Read `closed_at` | Re-verify after Ready Pickup stops writing the stamp |
| Reporting financial tab and operational reports | Closed windows and posted sales | Posted sales stay on `posted_at`. Closed windows stay Closed |
| Archive field config | Includes `closed_at` | Archive meaning remains financial or terminal close |

## Readers that already distinguish Closed

| Reader | Note |
| --- | --- |
| Posted sales | Uses `posted_at`, not Ready Pickup `closed_at` |
| Closure list in range metrics | Uses posted repair orders and labels `closed_at` from `posted_at` |
| AR outstanding | Uses invoice AR fields and remaining balance |
| `ensureOpenForEditing` | Uses terminal status, not `closed_at` |

## Reporting that currently treats Ready Pickup as a completed status

`OperationalReportDateScope::completedStatuses` includes Closed, Ready Pickup, Invoiced, and Completed. That list is not the same as financial close. I-B must stop using that mixed completed set as a Closed window wherever the report means the repair order was closed.

Do not introduce four-state lifecycle reporting in I-B. Correct the Ready Pickup versus Closed distinction on the current lifecycle.

## Acceptance

After implementation:

- A Ready Pickup move leaves `closed_at` empty
- Reports and customer last-visit labels do not treat that repair order as Closed
- Historical Ready Pickup rows that already have `closed_at` remain unchanged until a separately authorized recovery
