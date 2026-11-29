# Communications stabilization phase 2 — regression matrix (2026-11-29)

| Regression | Test | CI job | Required? |
| --- | --- | --- | --- |
| Inbox list attachment N+1 | `CommunicationsInboxPerformanceTest` — inbox list load does not issue per-row attachment queries | `targeted` | Yes |
| Selected inbox query budget (~146 baseline, ≤160) | `CommunicationsInboxPerformanceTest` — selected inbox thread stays under a stable query budget | `targeted` | Yes |
| Selected inbox HTTP query budget (~180, ≤195) | `QueryBudgetTest` — communications selected inbox stays within query budget | `focused` (when touched) | On changed files |
| Inbox list vehicle single-id N+1 | `CommunicationsInboxPerformanceTest` — inbox list does not grow per-row vehicle reloads | `targeted` | Yes |
| Selected thread vehicle single-id N+1 | `CommunicationsInboxPerformanceTest` — selected inbox thread does not grow vehicle reloads | `targeted` | Yes |
| Poll signature unchanged path cost | `CommunicationsInboxPerformanceTest` — compound poll signature unchanged path stays cheap | `targeted` | Yes |
| Background poll skips unchanged thread | `CommunicationsInboxPerformanceTest` — background poll refreshes list without rebuilding an unchanged thread | `targeted` | Yes |
| Internal note bubble presentation | `CommunicationsInternalNotePresentationTest` | `targeted` | Yes |
| Internal note vs customer details parity | `CommunicationsInternalNotePresentationTest` — customer-facing sms bubble still exposes details | `targeted` | Yes |
| Public notice mobile tap target (link sibling of text) | `PublicNoticeMobileTapTargetTest` | `targeted` | Yes |
| Comms inbox list HTTP budget (no selection) | `QueryBudgetTest` — communications inbox stays within query budget | `focused` (when touched) | On changed files |
| Public Core communications boundary | `CommunicationsBoundaryTest` + `assert-no-communications.php` | `communications-boundary` | Yes |