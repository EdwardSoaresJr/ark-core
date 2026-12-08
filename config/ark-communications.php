<?php

/**
 * Alternative A communications gates. Rollback: set ARK_COMMS_CANONICAL_AUTHORITY=false
 * to stop writing redirects/bindings/activity (read helpers still tolerate missing columns).
 */
return [
    /*
    | Canonical conversation authority (Stage 1).
    | When true: redirects, channel bindings, call_session.conversation_id, last_communication_at.
    */
    'canonical_authority' => (bool) env('ARK_COMMS_CANONICAL_AUTHORITY', true),
];
