# DRAFT ADR-CJ-002: Apply-and-detach financial boundary

- **Status:** Owner-accepted direction — formal ADR promotion pending  
- **Date:** 2026-12-14 (accepted 2026-12-15)  

## Context

Templates that live-sync into historical ROs corrupt approvals and snapshots.

## Decision (proposed)

Applying a canned job authors ordinary RO work and retains provenance only. Template edits affect future applies. RO edits do not rewrite templates unless an explicit Save/Update action runs. No live synchronization.

## Consequences

Predictable finance; requires separate Save as / Update flows for library evolution.
