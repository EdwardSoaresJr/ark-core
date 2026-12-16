# Phase 1a closure

**Recorded:** 2026-12-16  
**Scope:** Architecture PR [#383](https://github.com/EdwardSoaresJr/ark-core/pull/383) and Phase 1a implementation PR [#384](https://github.com/EdwardSoaresJr/ark-core/pull/384).  
**This record is closure evidence.** It does not authorize production deploy, staging deploy, or a SaaS Core pin.

## Accepted SHAs

| Artifact | Accepted SHA | Independent disposition |
| --- | --- | --- |
| Architecture packet | `362e02a4b02f744bc0d8eaad519eb6f4fe42e251` | PASS. Independent architecture re-review. |
| Phase 1a implementation | `8cd026c72c0754005d12cbe07aaa963858737cbe` | PASS. [Independent final re-review](https://github.com/EdwardSoaresJr/ark-core/pull/384#issuecomment-7760868221). |

The independent comment at `8cd026c7` accepted the exact HEAD. It did not itself authorize merge. Merge authorization was the owner request to close Phase 1a after that comment.

## Pre-merge verification

Performed before merge:

- PR #384 HEAD was exactly `8cd026c72c0754005d12cbe07aaa963858737cbe`.
- The branch contained four commits and no later unreviewed commit: `cab713f5`, `336e5d6f`, `534a9959`, `8cd026c7`.
- PR #383 HEAD was exactly `362e02a4b02f744bc0d8eaad519eb6f4fe42e251`.
- Both PRs were based on then-main `9001a417`. They did not overlap files.
- PR #384 merge state was CLEAN at verification time. After #383 merged, GitHub briefly reported UNKNOWN; merge still used `--match-head-commit`.
- Classic branch-protection API returned 404. Protection is ruleset `main` (id `24318596`): pull request required, deletion and non-fast-forward blocked, required status check `gitleaks`, empty bypass list.
- Required and related checks on the accepted HEADs: `gitleaks`, `lint`, `security`, `targeted`, `focused`, `communications-boundary` succeeded. Nightly `pest` was skipped without the full-regression label.
- No branch-protection bypass was used. No unrelated commits were introduced.

## Merge order and canonical main

Architecture first, then the accepted implementation.

| Step | Result |
| --- | --- |
| Merge #383 | 2026-12-16T05:58:00Z. Merge commit `4ee1390f4e52a588c82a2bfd6fe31e81507ff6ae`. |
| Merge #384 | 2026-12-16T05:58:10Z. Merge commit `4e41b9f8556b8cb542117fe6db16113bbc85d9c0`. |
| Canonical `origin/main` tip | `4e41b9f8556b8cb542117fe6db16113bbc85d9c0` — `Merge pull request #384`. Parents: `4ee1390f` and accepted implementation `8cd026c7`. |

Both accepted SHAs are ancestors of that tip. Canonical main therefore contains the accepted architecture packet and the accepted Phase 1a implementation.

## What main now runs in source

Phase 1a source is on canonical main: `canned_jobs.create`, `canned_jobs.manage`, `canned_jobs.pricing`, one-shot SettingsManage backfill, Staff Additional Permissions, identity-safe line updates, concurrent-write tokens, create-only review with atomic confirmation, strict catalog money validation, and a first-class Records destination `/app/canned-jobs`.

Hosted shops are not running this source until a later authorized deploy and pin. `lugsnplugs.arksms.com` is unchanged by this closure. `lnp.arksms.com` is an older deployment.

## Explicit non-actions

- No production or staging deployment.
- No SaaS Core pin advancement.
- No Phase 1b implementation.
- No freeze, unfreeze, worker stop, or host restart.

## Remaining historical packet language

Several packet files still say “implementation unauthorized” or “CONDITIONAL PASS”. Those headers describe the pre-merge review state. This closure record and the merge SHAs above are the post-merge truth for Phase 1a. Phase 1b discovery treats the merged code as current state, not those stale headers.
