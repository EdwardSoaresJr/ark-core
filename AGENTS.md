# ARK Core

Public Core runs the shop. Private ARK Shop sells the extras. Private Landlord runs the infrastructure.

The policy is [docs/PRODUCT_BOUNDARY.md](docs/PRODUCT_BOUNDARY.md). Do not copy it into another instruction file.

How we work: [docs/engineering/OPERATING_DIRECTIVE.md](docs/engineering/OPERATING_DIRECTIVE.md). The product boundary, release protocol, and production-protection rule take precedence. Accessibility targets WCAG 2.2 AA: [docs/engineering/ACCESSIBILITY.md](docs/engineering/ACCESSIBILITY.md).

Development operations: Landlord `docs/DEVELOPMENT_OPERATIONS.md`. Develop locally, run automated tests locally, push to `develop`, deploy to staging, obtain owner acceptance at `https://staging.arksms.com`, then promote to production when authorized. Do not use Alpha or other tenant-specific testing hostnames for acceptance. Do not create disposable cloud testing tenants; local fixtures are fine. Local verification: `bash scripts/local-ci.sh` and [docs/engineering/LOCAL_FIRST_CHECKS.md](docs/engineering/LOCAL_FIRST_CHECKS.md). GitHub Actions is optional. Do not use historical conversation notes as the SSH or deploy procedure.

Communications architecture (owner Inbox contract, comparative research, doctrine index): [docs/communications/README.md](docs/communications/README.md). Read that index and the owner contract before proposing Inbox changes. Do not treat local research directories as authoritative.

A change belongs here when a shop needs it to operate with no ARK Shop account. If that is unclear, stop and ask the project owner. Do not add SMS, MMS, voice, SIP, voicemail, recordings, proprietary provider SDKs, commercial credential stores, Square, PartsTech, or the legacy Platform texting client. Native customer email via installation-controlled SMTP/sendmail is allowed in standalone Core (never as a hosted SaaS fallback). `scripts/assert-no-communications.php` enforces the communications rule.

## Release

Say one of these. The procedure is [docs/engineering/RELEASE_PROTOCOL.md](docs/engineering/RELEASE_PROTOCOL.md).

- Implement and PR this.
- Prepare this for release.
- Deploy the approved release.

The first never deploys. The second stops at READY FOR DEPLOYMENT. The third needs the artifact and the production target in that same message.

End every feature response with its release state: `Release: IMPLEMENTED`, `PR OPEN`, `READY FOR RELEASE`, `READY FOR DEPLOYMENT`, `DEPLOYED AND HEALTHY`, `ROLLED BACK`, or `BLOCKED BEFORE CUTOVER`. Only `DEPLOYED AND HEALTHY` means `lugsnplugs.arksms.com` is running it. `lnp.arksms.com` is an older deployment.

Work-item delivery status is separate: `IMPLEMENTED`, `MERGED`, `DEPLOYED`, `OWNER VERIFIED`, or `BLOCKED`. Do not describe work as released when it has only been merged. The operating rules are in the directive above.

## Owner acceptance — staging only

Follow the [ARK Engineering Governance Owner Acceptance Environment Policy](https://github.com/EdwardSoaresJr/ark-engineering-governance/blob/main/docs/OWNER_ACCEPTANCE_ENVIRONMENT_POLICY.md). **Staging is the sole default owner-facing acceptance environment** (hosted ARK: https://staging.arksms.com; mobile/non-browser: approved review build against staging). Local, Alpha and Bravo are engineering-only by default. Never ask the owner to log into them, reproduce routine defects, gather routine logs/screenshots or perform engineering QA. Independently verify the authorized staging candidate and exercise the changed behavior before presenting it for owner acceptance; provide the serving revision, evidence and a verified staging link. If staging or authorization is unavailable, report the blocker rather than redirect the owner. Only an explicit owner instruction for a named review permits an exception. Preserve existing safeguards; staging acceptance never authorizes production deployment.
