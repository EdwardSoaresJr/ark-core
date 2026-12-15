# DRAFT ADR-CJ-004: Historical recall observes work groups

- **Status:** Owner-accepted — implemented in PR #381 (I0)  
- **Date:** 2026-12-14 (accepted / implemented 2026-12-15)  

## Context

Line-level samples, first-line defaults, and per-line hour duplication inflate prepared labor (verified 3.25→6.50).

## Decision (proposed)

One eligible Repair Action (work group) = one observation (sum sold labor hours). Template default hours = sum of template labor quantities. Auto-prepare uses proportional allocation with deterministic hundredth residual when labor-line counts match; otherwise display-only. Server re-resolves recall on apply. Never OEM/book time. No historical RO rewrites.

## Consequences

Fixes three related defects; requires UI copy and tests; advisor override path for exceptions.
