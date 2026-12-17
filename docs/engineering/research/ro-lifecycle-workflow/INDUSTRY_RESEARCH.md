# Industry research

Verification date: 15 December 2026. Official help/docs preferred. Marketing pages and third-party notes are labeled. Product behavior was not exercised in vendor UIs during this review.

## Tekmetric

**Sources (verified page text):**

- [RO Labels and Workflow Statuses](https://support.tekmetric.com/hc/en-us/articles/360039292193-RO-Labels-and-Workflow-Statuses) — official support article.
- [Tekmetric FAQs](https://support.tekmetric.com/hc/en-us/articles/34977202334615-Tekmetric-FAQs) — official.
- [Digital Signature & Authorization Process](https://support.tekmetric.com/hc/en-us/articles/4421125978391-Digital-Signature-Authorization-Process) — official.
- [Release Date & Feature Notes](https://support.tekmetric.com/hc/en-us/articles/360041785434-Release-Date-Feature-Notes) — official changelog, including 2020–2021 share-link items.
- [Tekmetric Notifications](https://support.tekmetric.com/hc/en-us/articles/35152561700631-Tekmetric-Notifications) — official.
- [Job Board marketing post](https://www.tekmetric.com/post/repairs-management-software-job-board) — vendor blog, used only where it matches the support article.

**Verified behavior:**

- Job Board columns discussed in official support: Estimates, Work-In-Progress, Completed. Statuses are dynamic and partly automatic; labels are column-specific and customizable.
- Configurable labels: add/delete/rename/reorder/recolor; max 22 characters; max 20 labels per column; deleted label reassigns open ROs to that column’s default label. Shop Settings permission required.
- Estimates statuses: Requires authorization (job added, estimate not yet shared); Pending (sent by email, text, or direct link); Declined (all jobs declined).
- Approval automatically moves Estimates → Work-In-Progress. If all jobs declined, the RO stays in Estimates as Declined / Declined All.
- WIP: Not started until Job Clock starts; then X of Y hours / sublets. Manual labels such as Waiting on Parts / Waiting on Sublet appear in the vendor blog; official support says labels are customizable, not that those names are immutable.
- Completed: Balance due vs Ready to post. Posting is required for reports. Payment statuses (credit due, partially paid, paid) can apply on Estimates and WIP as well as Completed.
- Authorization methods: digital signature, paper, verbal in-person, phone, text, email. Optional shop setting to require digital signature for digital authorization.
- Authorization history keeps point-in-time records. Jobs can be un-approved.
- FAQ: inspection and estimate links expire within 30 days; invoice links after 6 months.
- Changelog V.2.32: live estimate links can have access removed while building additional jobs; estimate link can be copied. V.3.11.1: unshare inspection or estimate link.
- Notifications include customer viewed estimate, authorized/declined, status change, label change, completed, reopened. Viewing is distinct from send.
- FAQ: reopen posted RO to return a part. A/R send requires Complete Work.

**Not verified from official docs in this review:** exact additional-recommendation share/unshare UX beyond changelog “expire live links while building additional jobs”; whether draft jobs are hidden until share (blog/support “Requires authorization” plus “not yet shared” supports that interpretation).

**Friction / lessons for ARK:**

- Labels vs immutable statuses is the right split. ARK currently uses one slug for both.
- Sharing/unsharing the estimate is the customer-visibility control. ARK has living tokens and no staff unshare action.
- Declined-all stays in Estimates rather than inventing a new primary stage.
- Post vs paid vs complete are distinct. ARK already has posting, but reports blur completed and closed.

## Shopmonkey

**Sources (verified official help):**

- [Workflow Views](https://support.shopmonkey.io/hc/en-us/articles/38743858598676-Workflow-Views)
- [Repair Order Status](https://support.shopmonkey.io/hc/en-us/articles/38743969407124-Repair-Order-Status)
- [Order Settings](https://support.shopmonkey.io/hc/en-us/articles/38742958853012-Order-Settings)
- [Request Customer Authorization](https://support.shopmonkey.io/hc/en-us/articles/38743372579988-Request-Customer-Authorization)
- [Convert Estimates to Invoices](https://support.shopmonkey.io/hc/en-us/articles/38743626549780-Convert-Estimates-to-Invoices)

**Verified behavior:**

- Commercial order status for reporting is one of Estimate, Repair Order (optional), Invoice.
- Workflow columns are customizable: add, rename, reorder, hide per user. Column settings include Archive Paid Orders, Archive When Inactive, Convert to Repair Order, Convert to Invoice.
- Moving an estimate into a Convert-to-Repair-Order column converts commercial status. Checklist items may be required before conversion.
- Authorization is per service. Customer can approve/decline services after send. Shop can record authorization by method. Setting: reset authorization when service price increases, keeping history.
- Fully paid orders can auto-convert to invoice if the shop enables that setting. Payment location does not matter.

**Do not copy:** column drop converting commercial document type. That silently changes financial identity. ARK card movement must remain operational.

**Useful:** per-service authorization and price-increase reset. ARK already re-requires approval for added/raised approved lines (`PortalEstimateAuthorization::approvedWorkAwaitingApproval`).

## Mitchell 1 Manager SE

**Sources (verified official help):**

- [Order Overview — Estimates, Repair Orders, Invoices](https://managerhelp.buymitchell1.net/Estimtesordinv.htm)
- [Creating Sub-Estimates](https://www.managerhelp.buymitchell1.net/Createasubestimate.htm)
- [Revision Authorization / Sell Revision](https://www.managerhelp.buymitchell1.net/Revisionauthoriztion.htm)
- [Changing Order/Status Revision](https://www.buymitchell1.net/managerhelp/chgordstatusrev.htm) (search index; page not fully re-fetched)

**Verified behavior:**

- One order record with three commercial statuses: Estimate, Repair Order, Invoice.
- Customer agreement converts Estimate → Repair Order. Additional discovered work is a Sub-Estimate, not a rewind of the whole order.
- Sell Revision presents combinations; Transfer adds selected sub-estimates to the order. Authorization metadata includes date, initiator, writer, authorizer, reason, phone, time.
- Completed work converts to Invoice. Adding parts/labor to an Invoice converts it back to Repair Order so items can be confirmed or approved.
- Posted invoice writes vehicle history.

**Lesson for ARK:** additional work stays off the authorized package until a deliberate sell/transfer. ARK’s living token currently does the opposite.

## Shop-Ware

**Official help attempted:** `support.shop-ware.com` articles often returned a Salesforce “Loading / CSS Error” shell. Indexed article text was used where the body was unavailable.

**Indexed official article text:**

- [Create an Estimate](https://support.shop-ware.com/s/article/Create-an-Estimate): a job begins as an Estimate; once the customer approves, it becomes a Work Order.
- [Getting Started — Appointments and Estimates](https://support.shop-ware.com/s/article/Getting-Started-Repair-Orders-and-Appointments): Estimate phase gathers customer/vehicle/reason and services; recommendations can be added from findings.
- [The Expeditor](https://support.shop-ware.com/s/article/The-Expeditor): ROs are held by one person; transfer updates status and notifies the recipient. Workflow tab shows who holds the job.
- TechApp transfer article: technicians transfer completed jobs from the phone.

**Third-party (not official Shop-Ware help):** AutoVitals integration article describes Estimate (Start Job visible) → Work Order → Invoice when Picked Up. Autoflow training says Start Job converts to Repair Order. These match the indexed official “approved estimate becomes Work Order” statement but are not used as proof of custom-status catalogs.

**Vendor marketing** [digital workflow](https://shop-ware.com/features/digital-workflow/) claims color-coded labels and workflow overview. Treat custom status lists in third-party reviews as unverified.

**Lesson:** Expeditor-style possession/assignment is a useful secondary signal and is not a primary lifecycle state.

## AutoLeap

**Sources:** vendor marketing/feature pages only (`autoleap.com/features/estimates/`, `work-order/`, `work-board/`, FAQ). No help-center technical article was retrieved.

**Unverified marketing claims:** estimate/work order/invoice conversion; per-service approve/defer with e-signature; Kanban work board with drag-and-drop; technician filters. These are not used as architectural authority.

## Cross-platform comparison

| Topic | Tekmetric | Shopmonkey | Mitchell 1 | ARK today |
| --- | --- | --- | --- | --- |
| Primary stages | Estimates / WIP / Completed (+ post) | Estimate / RO / Invoice | Estimate / RO / Invoice | 12 catalog statuses |
| Custom labels | Yes, per column | Custom workflow columns | Sub-estimate tabs | Custom RO statuses + lanes |
| Job-level auth | Per job | Per service | Sub-estimate transfer | Per concern |
| Additional work | Unshare/re-share links; jobs | Recommended services | Sub-estimates until sold | Living snapshot auto-exposes Recommended |
| Board move | Status/label, approval auto-move | Can convert commercial status | N/A (order screen) | Home board is a projection with no drag writer. Queue chips PATCH lifecycle. |
| Post vs paid | Explicit Ready to post | Optional paid→invoice | Post writes history | Paid close posts; on-account AR |
| Customer view event | Notification + board icons (blog) | Not verified | Not verified | First portal open recorded |

## What ARK should keep from industry without copying

- Separate commercial close from operational completion (Tekmetric post, Mitchell invoice vs posted).
- Job/concern-level authorization (all mature platforms).
- Additional work as a presented package, not a visit rewind (Mitchell).
- Share/unshare or equivalent release (Tekmetric).
- Custom labels that do not redefine lifecycle (Tekmetric).

## What ARK should not copy

- Shopmonkey drop-to-convert commercial status.
- A mandatory long chain of intermediate RO statuses.
- Equating clock start with authorization.
- Treating send success as customer review.
