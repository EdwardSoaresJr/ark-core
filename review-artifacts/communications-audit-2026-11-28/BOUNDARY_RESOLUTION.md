# Sprint A — communications-boundary resolution

## CI failure

`communications-boundary` rejected:

1. New file `app/Ark/Operations/Messaging/OutboundSmsReadiness.php` (CODE_DIRS / Messaging).
2. New file `tests/Feature/Communications/CommunicationsSprintACorrectionsTest.php`.
3. Obsolete baseline entries for removed `twilioConfigured(` text needles (and a related `term` on `CustomerSmsSendEligibility`).

## Resolution (no guard disable, no broad exemption)

1. **Readiness stays in the existing workspace-exception class.**  
   `OutboundSmsReadiness` was deleted. `CoreCommunicationsWorkspaceSignals::messagingReady()` (already listed in `WORKSPACE_EXCEPTION`) answers whether an authorized Platform send path or a configured `OutboundSmsTransport` exists. That is workspace presentation only — not a sender, credential store, or consent decision.

2. **Sprint A tests fold into already-excepted tests.**  
   Compose / `filter=all` → `ComposeWithoutCustomerTest.php`.  
   Readiness / Platform delivery+consent projection → `CommunicationsWorkspaceSignalsTest.php`.  
   No new Communications test file.

3. **Baseline shrink only.**  
   `--write-baseline` removed five obsolete entries that no longer occur after replacing Core Twilio-env UI gates with `messagingReady()`. No new baseline entries were added. Count 1948 → 1943.

## Ownership reminder

Transport ownership and commercial messaging remain ARK Shop. Core keeps the shared workspace shell, signals contract, and presentation of readiness/consent/delivery supplied through that contract.
