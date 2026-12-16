# Phase 1c industry workflow research

**Date:** 2026-12-16  
**Method:** Official support documentation and product pages. Marketing claims without a procedure are marked thin evidence. Competitor screens are not a design source.

Earlier comparison remains in [INDUSTRY_COMPARISON.md](INDUSTRY_COMPARISON.md). This note covers selection, preview, and application only.

## Tekmetric

Verified from [Smart Jobs 101](https://support.tekmetric.com/hc/en-us/articles/27373807531287-Smart-Jobs-101) and [Smart vs Regular Canned Jobs](https://support.tekmetric.com/hc/en-us/articles/360036942274-Smart-vs-Regular-Canned-Jobs-Set-up):

- Advisors add canned and smart jobs from the estimate, including a search bar labeled for canned and smart jobs.
- Smart jobs populate vehicle-specific labor and parts after the job is added. That depends on decoded vehicle data and paid labor/parts lookup. ARK Core does not have that catalog.
- Regular canned jobs are placeholders. The advisor still looks up labor and parts for the vehicle.
- Job category is retained when the job is added from the RO search bar.
- Package pricing on canned jobs is a separate Tekmetric setup path. Phase 1c must not import package allocation.

Not verified in this pass: keyboard shortcuts, exact preview contents before add, and mobile layout.

## Shopmonkey

Verified from [Create a Canned Service](https://support.shopmonkey.io/hc/en-us/articles/38743415099924-Create-a-Canned-Service) and [Mobile App: Add Canned Services to Orders](https://support.shopmonkey.io/hc/en-us/articles/55828397841172-Mobile-App-Add-Canned-Services-to-Orders):

- Desktop estimate has a Canned Services control. The advisor searches and selects Add Service.
- Categories organize the library.
- A canned service can be added as-is or modified after it is on the estimate.
- Recommended services stay out of the customer total until the customer chooses them.
- Lump-sum display is a customer presentation option, not an ARK Phase 1c pricing model.
- Mobile: open the order, Add Canned Service, search by name, tap plus. Filter by canned service group. Only users who can edit orders see the control.

Not verified: whether desktop add requires a separate preview confirmation, and whether multiple services can be added in one action.

## Shop-Ware

Verified procedure is thinner.

- [Estimating feature page](https://shop-ware.com/features/estimating/) says canned jobs surface first and can be added to the RO in one click. Vehicle-demand ranking and learning are marketing claims unless a support procedure confirms them.
- [Editing parts on canned jobs](https://support.shop-ware.com/s/article/Editing-and-Changing-Parts-on-Canned-Jobs) confirms the library is called the Cannery and can be searched by part number. That is library maintenance, not estimate application.
- AutoVitals support notes that inspection recommendations can land in Shop-Ware as recommended canned jobs. That is an inspection integration, not the advisor picker.

Not verified: preview-before-add, mobile apply, and category filter behavior on the estimate.

## Mitchell 1 Manager SE

Verified from [Canned Jobs](https://www.buymitchell1.net/managerhelp/Cannedjobs.htm) and [Quick Canned Jobs](https://www.buymitchell1.net/managerhelp/Quickcannedjobs.htm):

- Order panels have a Canned Jobs button. The advisor selects category, job number, or description, searches, selects one job, and transfers it to the order.
- Search can use the selected vehicle year, make, and model.
- Quick Canned Jobs are shop-marked frequent jobs, available from a Quick Menu. That is an explicit favorite list, not an inferred usage rank.
- After transfer, the job’s labor and parts appear on the estimate for ordinary editing.

Not verified: a separate financial preview before transfer.

## AutoLeap

Thin evidence.

- [Estimates feature page](https://autoleap.com/features/estimates/) says shops create canned jobs with labor, parts, and fees and use quick-add on an estimate.
- No support article in this pass documents search fields, category filters, preview, or mobile apply.
- MOTOR, Mitchell 1, and PartsTech references are integration marketing, not ARK Core scope.

Do not treat AutoLeap timing claims as verified workflow.

## What ARK should take from this

Useful patterns:

- Add from the estimate the advisor is already writing.
- Search plus category or group filter.
- Select, then deliberately add. Transfer is a separate action from highlight.
- Edit after the job is on the estimate.
- Mobile uses the same add action with a short search and filter.
- A shop-marked quick list is a known pattern. An inferred “frequently used” rank is not required to match competitors.

Do not copy:

- Smart labor and parts lookup.
- Package or lump-sum pricing.
- Vehicle-learning rank.
- Competitor chrome.

ARK already has historical labor recall from the shop’s own sold work. That remains the Core differentiator. It is not a labor-guide subscription.
