# Unified Inbox — feature parity map

Survives in the new layout (no removals):

| Capability | Location |
|---|---|
| Conversation list + selection | Left Inbox panel |
| Channel filters (All/SMS/Email/Portal/Calls&VM) | Channel pills |
| Status filters (All/Needs/Waiting/Resolved) | Status dropdown (no longer top-level lanes) |
| Everyone / Mine / Unassigned | Assignment button group |
| Search conversations | Header search |
| Compose new | Compose control |
| Thread timeline (SMS/email/portal/calls/VM/notes) | Center panel |
| Recording / voicemail playback | Existing event controls |
| Attachments / MMS | Composer + event details |
| Templates / canned / quick replies | Composer |
| Estimate/Scheduling/Running behind/Financing | Composer quick actions |
| Resolve / Assign / Follow-up / Waiting / Check In / Mark unread | Context action grid (+ thread decision panel) |
| Customer match / create | Context Customer section |
| Vehicle / RO links | Context + thread identity |
| Recent visits | Context |
| Calls library | Status bar link |
| History / internal sections | Retained secondary routes (not All Inbox lanes) |
| Poll / live refresh | Existing workspace poll |
| Delivery / consent / server enforcement | Unchanged backend |
| SMS unavailable explanation | **Only** read-only SMS composer input |

## Root causes corrected (Gate A)

1. **Hidden by filtering:** default/redirects opened `filter=needs`; `all` previously meant needs∪waiting and excluded resolved.
2. **Query membership:** `ConversationWork::applyLane('all')` now open+resolved; resolve `in_list` stays true on All.
3. **Retention window:** Platform list page raised 80→500; Core `LIST_MAX` remains 10000 with page increments.
4. Not fabricated / not deleted data.
