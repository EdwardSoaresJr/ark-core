# Issue #388 coordination

GitHub Issue #388 is the later attention, automation, notification, and system-wide header redesign. Lifecycle remediation must expose the facts #388 needs. It must not implement #388.

The former five-column Shop Board proposal in #388 and in earlier packet drafts is superseded by:

- a dedicated Estimates workspace
- a four-column production Shop Board: Waiting Parts, Ready for Work, In Progress, Completed
- independent estimate and production projections of the same repair order

All other #388 requirements remain:

- Customer Activity and Needs Attention panels
- Global attention drawer
- Technician-to-advisor handoffs
- Configurable workflow automation
- Proactive inactivity reminders
- Configurable priorities and notification rules
- Universal snoozing
- Selective desktop pop-ups, mobile push, and staff SMS
- System-wide header redesign, including Molly’s hands-on acceptance

The attention system must eventually read both Estimates and Shop Board contexts. One RO may appear in a normal lane, the Estimates workspace, and an attention view without a duplicate record.

## Do not build now

- No Needs Attention engine
- No header redesign
- No proactive timer engine
- No staff SMS, push, or desktop pop-up delivery
- No second snooze store beyond preserving existing Today snooze behavior until #388 replaces it

## Facts lifecycle work should expose

#388 should consume recorded events and timestamps, not infer them from a slug rename.

| Fact | Current source | Needed later |
| --- | --- | --- |
| Estimate presented | send/view records; recommendation `Presented` events; I-A concern presentation rows and presented revision | `presented_at`, presenter, revision fingerprint, concern scope, complete customer-visible commercial snapshot. Send/view is not presentation. |
| Customer viewed estimate | portal first-open | keep distinct from send |
| Authorization / decline / defer | concern disposition, `ApprovalEvent`, recommendation decisions | per concern, with revision |
| Unanswered recommendation | Recommended after presentation, no decision | follow-up opportunity, including after Closed |
| Vehicle arrived / checked in | appointment Arrived, `VisitCheckInAction`, `ArrivalPostureProjection` | availability, not production start. Mobile service window and fleet release are availability analogues. Future appointments are not immediately dispatchable. |
| Production started | concern `production_status`, Repair Action start, Start Work | commencement timestamp that survives later Waiting Parts |
| Parts received | procurement state | do not treat receipt as commencement |
| Concern / authorized work completed | concern Completed after work-completion authorization | one concern complete does not complete the RO |
| Diagnostic findings need advisor review | inspection complete / findings | handoff, not an automatic lifecycle rewind |
| Invoice issued / payment / posted / closed | financial authorities | Completed is not paid or posted |
| Promised completion | existing promise fields if present | overdue attention |
| Meaningful progress | production, presentation, authorization, documented communication | inactivity timers must not use incidental open/save |

Automation modes requested by #388 and by this packet: Automatic, Ask advisor, Notify only. Ask appears as an actionable attention item later. Confirmation must revalidate current state. Mandatory authorization, completion, invoice, posting, payment, permission, and financial gates cannot be disabled.

Lifecycle slices should emit the operational events already used for audit, and add presentation, commencement, and vehicle-availability timestamps where they do not exist. They should not create a parallel notification outbox.