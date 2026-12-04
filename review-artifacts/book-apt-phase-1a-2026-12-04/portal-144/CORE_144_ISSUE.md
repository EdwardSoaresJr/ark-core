title:	Booking 2.0: reuse verified customer portal session instead of sending a second SMS code
state:	OPEN
author:	EdwardSoaresJr (Edward Soares Jr.)
labels:	
comments:	0
assignees:	
projects:	
milestone:	
number:	144
--
## Bug report

A customer signs in to the existing customer portal using their phone number and an SMS one-time code. They are authenticated and can view their vehicles/service records. Clicking **Request Appointment** launches Booking 2.0, which requests **another SMS verification code for the same phone number**.

Expected: Booking 2.0 recognizes the existing verified portal identity and does not repeat verification solely because the customer entered the appointment flow. Prefill/offer the authenticated customer's eligible saved vehicles and verified contact details.

Actual: Redundant SMS challenge, unnecessary customer friction and SMS usage.

## Investigation

- Trace portal authentication/session guards and how Booking 2.0 is launched (same-origin page, popup, iframe, or separate origin).
- Determine whether Booking 2.0 intentionally uses a separate verification state, cannot access the portal session, or does not recognize an already-verified identity.
- Check shop/tenant-scoped identity matching; do **not** treat a matching phone number or arbitrary client-side flag as sufficient authorization.
- Examine whether the same behavior affects email-verified users, returning customers, embedded booking, and sessions with expired authentication.
- Note that browser third-party cookie restrictions may prevent iframe-based access to portal cookies: design a secure server-validated handoff if needed, rather than weakening session protections.

## Acceptance criteria

- [ ] Authenticated customer with currently verified phone can open Request Appointment and proceed without another SMS challenge for the same identity.
- [ ] Existing verified details and eligible saved vehicles are correctly available for that shop, subject to appropriate permissions.
- [ ] Unauthenticated visitor still completes the normal Booking 2.0 verification flow.
- [ ] Expired/revoked portal sessions require verification again.
- [ ] Changing to a different, unverified phone/email requires verification of the new contact method.
- [ ] No cross-tenant access, account enumeration, phone-number-only identity assumption, or session fixation.
- [ ] Works for same-site customer portal → booking flow; separately document expected behavior for off-site embedded booking.
- [ ] Add regression tests for both authorized reuse and required verification cases.
- [ ] Avoid duplicate SMS delivery and unnecessary one-time-code costs.

## Scope / boundaries

Prefer a small shared identity/session integration fix in **public Core**. If private SaaS domain routing or embedding configuration is a dependency, open a linked SaaS task rather than placing hosted infrastructure logic in Core. Do not redesign Booking 2.0 or deploy independently of the designated release owner.

**Priority: P1 usability defect** — verified returning customers are challenged twice during the core appointment conversion workflow.

