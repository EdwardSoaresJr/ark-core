# ShopBookingTest inquiry failure — resolution

**Test:** `ShopBookingTest::test_general_website_inquiries_persist_through_leads_without_booking`  
**Symptom:** `Target class [App\Ark\Website\Http\PublicWebsiteInquirySubmission] does not exist` → HTTP failure on POST `/leads` with `inquiry_kind=general`.

## Classification

**Stale local Core pin**, not a genuine production regression and not an incompatible SaaS package combination on the live pin.

| Pin | `PublicWebsiteInquirySubmission` |
| --- | --- |
| Local test vendor `fb602981…` | **Absent** |
| Production Core `c59e07cc…` | **Present** (class introduced in `5bcdb951`) |
| Overlay of class from Core workspace onto stale vendor | Test **passes** (1/1, 12 assertions) |

## Compatible matrix

Reproduce green inquiry behavior with SaaS + Core ≥ `5bcdb951` (includes production `c59e07cc`).  
Harness/mail PR does **not** change inquiry product behavior.

## Action

- Document pin skew; advance local `ark/core` pin when integrating SaaS tests against post-inquiry Core.
- No skip; no weakening of inquiry validation.
- Separately scoped if a product correction is ever needed on pins that include the SaaS test but omit the Core class (should not occur on production-compatible pins).
