# Regression remediation backlog

Recorded 2026-12-26 during canonical release qualification. This file is separate from `.github/regression-known-failures.txt`. Do not expand the known-failure baseline to hide remaining items.

This backlog contains no secrets, credentials, or private customer data.

## Qualification evidence

- Full Core Pest on the dirty qualification tree after conversation, document, website, and test-isolation repairs: 6027 tests, 5863 passed, 6 failed, 10 errors, 148 skipped, 42930 assertions.
- Regression report: 0 failures outside the known-failure baseline.
- Full hosted PHPUnit on the matching Stancl qualification tree: 1678 tests, 19819 assertions, 0 failures, 0 errors, 5 skipped, 1 deprecation.
- Unfinished deposit/payment recovery branches and tags remain excluded.

## Staging QA 2026-12-27

Standalone Core now skips Dragon overlay tests when `packages/ark-shop` is absent. The same tests run when `ARK_SHOP_OVERLAY` points at the Shop overlay, or when Core is pinned at Stancl `vendor/ark/core`. The Tabler leftover-class assertion passes after the financial listbox classes moved from `ops-fin-*` to `ark-fin-*`. Inbox lead-linked conversations now render Mark Contacted, Mark Lost, and Mark Spam on the existing workspace context panel. Live Shop Settings chrome now uses `ark-settings-nav`, `ark-financial-master-detail`, `ark-parts-pricing-*`, and `ark-help-tip`.

## Remaining Core known failures

None. The 16 qualification leftovers were ownership or leftover-class defects, not accepted failures.

### Dragon overlay absent from standalone Core (resolved)

Standalone Core does not ship `Ark\Saas\Dragon\...`. Those classes and station Dragon routes belong to the hosted Shop overlay.

- `tests/Feature/Desk/ArkDeskApiTest.php::desk dragon uses staff hosted chat and stays useful when Dragon is down`
- `tests/Feature/Operations/RepairOrderAppointmentSchedulingTest.php::dragon can read appointments and cannot write through the tool`
- `tests/Feature/Operations/RepairOrderBuilderWorkspaceModalTest.php::builder Dragon generate is labeled Generate and is not gated on empty field lists`
- `tests/Feature/Operations/RepairOrderBuilderWorkspaceModalTest.php::builder workspace modal keeps dormant rose text in Dragon slots without treating them as field errors`
- `tests/Feature/Station/AdvisorStationApiTest.php::Dragon unavailable returns 503 and the glass dashboard still loads`
- `tests/Feature/Station/AdvisorStationApiTest.php::advisor_tasks.query tool is read only`
- `tests/Feature/Station/AdvisorStationApiTest.php::dragon service principal cannot use station Ask Dragon`
- `tests/Feature/Station/AdvisorStationApiTest.php::staff Sanctum cannot use the station Dragon chat route`
- `tests/Feature/Station/AdvisorStationApiTest.php::station Ask Dragon can answer an open-RO count without a staff PAT`
- `tests/Feature/Station/AdvisorStationApiTest.php::station Dragon conversation_id continues the same hosted thread`
- `tests/Feature/Station/AdvisorStationApiTest.php::station Dragon keeps the live Glass thread even without conversation_id`
- `tests/Feature/Station/AdvisorStationApiTest.php::station dashboard rejects Dragon machine tokens`
- `tests/Feature/Station/AdvisorStationApiTest.php::station token can start a hosted Dragon conversation without a staff PAT`
- `tests/Feature/Station/StationAttentionProjectionTest.php::hosted attention nudge uses snapshot only and failure does not break dashboard`
- `tests/Feature/Tech/TechApiTest.php::dragon rewrite failure leaves original text for manual dvi`

These tests now skip on standalone Core and keep the hosted Dragon contract when the overlay is present. Dragon was not added to public Core.

### Tabler leftover operational finance classes (resolved)

The workspace modal leftover-class assertion still requires zero `ops-*` classes. Financial listbox chrome now uses `ark-fin-*`.

## Corrected during this qualification

These were genuine defects or obsolete assertions with independently verified replacement behavior:

- Inbox read/unread now applies across the customer discussion that the grouped Inbox row represents.
- Pending outbound SMS stores a provider SID only when one is present.
- Issued invoices and `legacy_import` estimate snapshots stay frozen when PDF metadata is refreshed.
- Public website tests pin the hosted HTTPS application URL so generated links keep the request host and TLS scheme.
- Host-canonical website tests emit Vite `/build/assets/` URLs on the request host. CI checkouts have no gitignored `public/build`, so the test installs a fixture manifest when needed and removes only that fixture afterward.
- Oil-change sticker print still asserts HTTP 200. GitHub focused and regression jobs now install Node and Chromium so that route can return a real PDF. The known-failure baseline was not expanded.
- Kanban card-height measurement still asserts each card stays under 320px. The hermetic fixture now uses Arial / Liberation Sans so Mac and Linux Chromium measure the same content height.
- Surface-domain tests restore process environment so a later public-demo request still sees a non-demo shop front door.
- A missed call marked handled leaves the conversation waiting on the shop. The call leaves the call list; the shop-turn row remains.
- Hosted unit tests that create Core tables on the central schema now drop only the tables they created, so later tenancy assertions still see a central database without `repair_orders`.

## Nonblocking follow-ups

1. Production `ark-prod-diagnostics status` still prints `saas_sha=unavailable` because that reader expects `.git/HEAD` as a directory path. Release directories use a gitfile. Communications diagnostics, `ark-prod-approve status`, and `ark-prod-release status` independently report the running Stancl SHA.
2. Hosted capture and bulk-scale tests still skip unless their explicit environment flags are set. Those flags write review artifacts or run timing rehearsals; they are not default-suite coverage.
3. Keep unfinished deposit/payment work on the preserve branches until a separate authorized merge.
4. Unused advisor workboard triage markup and `/app/api/workboard/triage` still emit legacy `ops-*` classes. Canonical Shop Board is `/app/shop-board`. Remaining reachable staff `ops-*` classes outside settings chrome stay on the UI audit list until each surface is independently verified.
5. Production diagnostics remain out of scope for this staging pass.

## Out of scope for this release

- Deposit and payment recovery development
- Activating shop pricing
- Production deployment
