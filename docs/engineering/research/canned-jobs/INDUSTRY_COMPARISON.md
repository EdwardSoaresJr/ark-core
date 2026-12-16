# Industry comparison — canned jobs / canned services

**Method:** primary support docs and official product pages only. Marketing claims without procedure detail marked **inferred / thin evidence**.  
**Date:** 2026-12-14/15.

## Sources used

| Vendor | Sources |
| --- | --- |
| Tekmetric | [Smart vs Regular](https://support.tekmetric.com/hc/en-us/articles/360036942274-Smart-vs-Regular-Canned-Jobs-Set-up), [Package Pricing](https://support.tekmetric.com/hc/en-us/articles/360038709793-Package-Pricing-on-Canned-Jobs), [Extra oil](https://support.tekmetric.com/hc/en-us/articles/25786021130647-Charge-for-Extra-Oil-Added-to-Vehicles), [Smart oil setup](https://support.tekmetric.com/hc/en-us/articles/40555719218711-How-to-Set-Up-a-Smart-Canned-Job-for-Oil-Changes) |
| Shopmonkey | [Create Canned Service](https://support.shopmonkey.io/hc/en-us/articles/38743415099924-Create-a-Canned-Service), [Canned Orders](https://support.shopmonkey.io/hc/en-us/articles/41801372410260-Canned-Orders) |
| Shop-Ware | [Edit parts on canned jobs](https://support.shop-ware.com/s/article/Editing-and-Changing-Parts-on-Canned-Jobs), [AI Parts Matrix: Canned Jobs](https://support.shop-ware.com/s/article/AI-Parts-Matrix-Canned-Jobs), [Make Money guide PDF](https://shop-ware.com/wp-content/uploads/Shop-Ware-Guide-How-to-Make-Money-in-Auto-Repair.pdf) |
| Mitchell 1 Manager SE | [Canned Jobs help](https://www.buymitchell1.net/managerhelp/Cannedjobs.htm) |
| AutoLeap | [Estimates feature](https://autoleap.com/features/estimates/), [FAQ canned services](https://autoleap.com/faq/), [Pricing plans](https://autoleap.com/pricing/) — thinner operational detail |

Enterprise Shop-Ware “part replacement flow” article did not return readable content during this pass — **not claimed**.

## Feature matrix

Legend: **Y** documented · **P** partial · **N** not evidenced · **?** insufficient evidence · **ARK** current Core

| Capability | Tekmetric | Shopmonkey | Shop-Ware | Mitchell 1 | AutoLeap | ARK now |
| --- | --- | --- | --- | --- | --- | --- |
| First-class library nav | Y (left menu) | Y (Lists) | Y (“Cannery”) | Y (Utilities) | ? | P (Settings) |
| Create from scratch | Y | Y | Y | Y | Y (stated) | Y |
| Save from estimate/RO | Y (support article exists) | Y (Save as Canned Service) | ? | N (copy/edit list) | ? | **N** |
| Duplicate | Y | ? | ? | Y | ? | Y |
| Categories | Y | Y | ? | Y (filter) | ? | **N** |
| Search | Y | Y | Y (by part #) | Y | ? | Y (title/desc) |
| Favorites / recent | ? | ? | ? | Y (Quick Canned) | ? | **N** |
| Labor + parts + fees | Y | Y (+ tires, subcontracts) | Y | Y | Y (stated) | Y (no sublet) |
| Package / lump / fixed price | Y (lock subtotal; distribution methods) | Y (Lump Sum display) | Y (matrix off for fixed) | ? | P (fixed times/rates stated) | **P** (per-line explicit prices / menu labor only) |
| Smart / vehicle-specific parts & labor lookup | Y (Smart jobs) | ? | Y (vehicle-specific learning — guide) | Y (vehicle on search) | P (MOTOR labor — marketing) | **N** (Historical recall only) |
| Generic part placeholders | Y (regular canned) | ? | ? | ? | ? | P (desc-only parts; no unresolved state) |
| Extra qty beyond package (oil) | Y (Smart) | ? | ? | ? | ? | **N** |
| Bulk update | Y (support section) | ? | Y (part search across jobs) | ? | ? | **N** |
| Recommended / deferred presentation | ? | Y (Recommended not in total) | ? | ? | ? | P (recommendation intent on new concern) |
| Sublet / subcontract in template | ? | Y | ? | ? | ? | **N** |
| Inventory-linked parts | ? | ? | Y | ? | ? | **N** (future) |
| Reporting by job category | Y (encouraged) | ? | Y (GP focus) | ? | ? | **P** (provenance FK only) |
| Multi-location | ? | ? | ? | ? | ? | Core single-shop; SaaS TBD separately |
| Historical shop labor median | ? | ? | ? | ? | ? | **Y** (differentiator) |

## Common industry expectations

1. Named library outside deep settings.  
2. Apply from estimate in few clicks.  
3. Save a good RO service as a reusable job.  
4. Categories + search at scale.  
5. Mix of dynamic pricing and locked package/menu price.  
6. Placeholders that force sourcing for vehicle-specific parts.  
7. Optional labor-guide / catalog enrichment (often paid).

## Where ARK already meets or exceeds

- **Apply-and-detach** financial integrity (template ≠ live sync) — strong.  
- **Historical Work Recall** from own sold labor — uncommon differentiator without paid OEM data.  
- Recommendation intent/priority on new concerns.  
- Integration with modern RO concern / Repair Action model.  
- Menu labor price + program conflict messaging (RepairPal) already tested.  
- Vendor Management 1.0 ready for *future* preferred-vendor suggestions on lines.

## Meaningful gaps vs peers

- Save from RO (Shopmonkey/Tekmetric documented).  
- First-class library + categories (nearly universal).  
- Explicit package pricing with transparent allocation (Tekmetric documented methods).  
- Vehicle-dependent placeholder / smart lookup (Tekmetric Smart; Shop-Ware vehicle-specific).  
- Sublet on templates (Shopmonkey).  
- Bulk management at 2,000-job scale.  
- Price visibility before apply.

## What not to copy blindly

- Paid “smart” catalog lock-in as Phase 1.  
- Silent package discounts that obscure profitability.  
- Treating canned jobs as website menu items by default.  
- Live template→RO synchronization.

## AutoLeap note

Public materials confirm “canned services/jobs” existence and estimate workflow role; detailed package/allocation mechanics **not** established from primary support depth comparable to Tekmetric/Shopmonkey. Mark advanced AutoLeap behaviors as **?**.
