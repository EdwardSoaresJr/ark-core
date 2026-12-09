<?php

/**
 * Alternative A communications gates.
 *
 * Write-gate / Stage-2 presentation activation:
 * - Standalone Core: set ARK_COMMS_CANONICAL_AUTHORITY=true (tenants list empty).
 * - Shared Stancl: set ARK_COMMS_CANONICAL_AUTHORITY=true and list tenant UUIDs in
 *   ARK_COMMS_CANONICAL_AUTHORITY_TENANTS (comma-separated). Unlisted tenants stay off.
 * - Rollback writes: set ARK_COMMS_CANONICAL_AUTHORITY=false (reads still honor redirects).
 */
return [
    /*
    | Canonical conversation authority (Stage 1 writes + Stage 2 list presentation).
    | Default false so shared hosts do not activate every shop by omission.
    */
    'canonical_authority' => (bool) env('ARK_COMMS_CANONICAL_AUTHORITY', false),

    /*
    | Optional tenant allowlist (Stancl tenant keys / UUIDs). Empty = every tenant follows
    | the master switch (dedicated host / standalone). Non-empty = only listed tenants,
    | and only while the master switch is true.
    */
    'canonical_authority_tenants' => array_values(array_filter(array_map(
        static fn (string $value): string => trim($value),
        explode(',', (string) env('ARK_COMMS_CANONICAL_AUTHORITY_TENANTS', '')),
    ), static fn (string $value): bool => $value !== '')),
];
