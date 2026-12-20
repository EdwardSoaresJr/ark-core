# Communications data integrity remaining requirement

Remediation worktree, 2026-12-19/20. Independent re-audit has not verified this record.

## What was available

The acceptance audit established only local fixture preservation. This workstream did not receive an approved isolated copy of representative historical production data, and it did not receive owner-authorized read-only production diagnostics.

No production records were read or modified. No production transcript import was run.

## Local compatibility evidence

Local hosted tests imported historical `saas_text_*` rows into Core once, and a second import skipped the same provider ids. Dry-run import counted the same rows and wrote nothing. Restricted-operation reply checks read Core conversation messages first, including a known customer's hub, and still accept a historical transcript inbound when that is the remaining record. Existing hosted provider configuration was not changed. Hosted numbers still call the Core webhook URLs.

Local shops in this workstream had no production transcript-only history. That is not production preservation proof.

## Read-only production evidence needed for H-06

An owner-authorized read-only pass must still verify preservation of:

- Conversations
- Messages
- Calls
- Recording associations
- Provider identifiers
- Attachments
- Archived conversations
- Customer associations
- Repair order associations
- Existing usage records
- Live Core and SaaS SHAs
- Hosted `saas_text_threads` and `saas_text_messages` counts versus Core conversation and message counts
- Transcript provider ids that have no matching Core `provider_message_id` or `twilio_message_sid`
- Transcript rows whose phone cannot be normalized
- Delivery-status mismatches between a historical transcript row and the Core message with the same provider id
- Shop provider mode, assigned number, and webhook URL, without printing credentials

That pass must use isolated copies or aggregate production evidence without exposing customer content. Until it exists, H-06 stays open. Local fixture tests are not production integrity proof.

Do not run `communications:import-hosted-transcript --apply` against production unless the owner separately authorizes that write.
