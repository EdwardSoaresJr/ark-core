# Architecture options and open decisions

Research only; no owner approval implied.

Working preference: extend WorkTemplate and WorkTemplateLine, reuse existing Repair Action/Concern/RO line financial authority, preserve template provenance without live sync. Compare against a structured reusable definition if existing model cannot support requirements cleanly.

Separate applicability (universal, vehicle-dependent, vehicle-specific) from pricing policy (dynamic/current rate, explicit fixed price, unresolved/quoted). Do not assume separate tables/types are needed. Evaluate fixed-price package allocation, explicit discount and rounding; preserve accurate direct costs and tax/fee treatment. Unknown acquisition cost is distinct from intentional zero. Historical sold labor guidance is not OEM/book time or actual technician hours; inspect multi-line override allocation.

Vendor Management 1.0 merged in Core #375; preferred vendor is a sourcing suggestion, not the actual acquisition vendor. Reuse existing vendor directory and historical snapshot behavior. Future inventory item may have many vendors; generic requirements, confirmed catalog part, stock item, quote and actual purchase are distinct. No premature inventory schema or purchasing side effects.

Open owner decisions: user-facing Canned Jobs vs Job Templates; operational library vs Settings; roles for create/edit/apply; save from RO and explicit update; categories/tags/favorites; dynamic/fixed pricing behavior; missing cost approval safeguards; applicability and fitment; historical recall confidence/allocation; sublet; tax/fee inheritance; reporting provenance/versioning; inspection and booking relationships; migration; scope and sequence.

Industry research starting points (verify current official content, do not treat as confirmed feature claims):
- Tekmetric: https://support.tekmetric.com/hc/en-us/articles/360036942274-Smart-vs-Regular-Canned-Jobs-Set-up
- Tekmetric package pricing: https://support.tekmetric.com/hc/en-us/articles/360038709793-Package-Pricing-on-Canned-Jobs
- Shopmonkey: https://support.shopmonkey.io/hc/en-us/articles/38743415099924-Create-a-Canned-Service
- Shop-Ware: https://support.shop-ware.com/s/article/How-Does-the-Part-Replacement-Flow-Work-with-Enterprise-Canned-Services
- Mitchell 1: https://www.buymitchell1.net/managerhelp/Cannedjobs.htm

Compare source-backed features and actual ARK browser behavior. Record alternatives, evidence, trade-offs, migration plan, proposed phases and draft ADRs. Preserve existing IDs, historical work, financial snapshots and note audience. No implementation before joint review.
