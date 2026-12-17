<?php

namespace App\Ark\Operations\Telephony;

use App\Ark\Operations\ShopExcellence\OwnerWorkspaceAccess;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Provider-neutral guard: ordinary staff cannot turn off call recording globally.
 * Only an active Admin (owner workspace) may disable, with an auditable reason.
 */
final class RecordingDisableGuard
{
    /**
     * @param  array{record_inbound_calls?: bool, record_outbound_calls?: bool}  $incoming
     * @param  array{record_inbound_calls?: bool, record_outbound_calls?: bool}  $existing
     * @return array{record_inbound_calls: bool, record_outbound_calls: bool}
     */
    public static function apply(array $incoming, array $existing, ?User $actor, ?string $reason): array
    {
        $nextInbound = (bool) ($incoming['record_inbound_calls'] ?? false);
        $nextOutbound = (bool) ($incoming['record_outbound_calls'] ?? false);
        $prevInbound = (bool) ($existing['record_inbound_calls'] ?? false);
        $prevOutbound = (bool) ($existing['record_outbound_calls'] ?? false);

        foreach ([
            'record_inbound_calls' => [$prevInbound, $nextInbound],
            'record_outbound_calls' => [$prevOutbound, $nextOutbound],
        ] as $flag => [$prev, $next]) {
            if ($prev && ! $next) {
                if (! OwnerWorkspaceAccess::allows($actor)) {
                    throw ValidationException::withMessages([
                        'telephony_call_flow.'.$flag => 'Only a shop admin can disable call recording. Recording stays on for compliance.',
                    ]);
                }

                $trimmed = trim((string) $reason);
                if (strlen($trimmed) < 8) {
                    throw ValidationException::withMessages([
                        'recording_disable_reason' => 'Provide a short reason (at least 8 characters) when disabling call recording.',
                    ]);
                }

                Log::info('telephony.recording_disabled', [
                    'flag' => $flag,
                    'reason' => $trimmed,
                    'staff_user_id' => $actor?->getAuthIdentifier(),
                ]);
            }
        }

        return [
            'record_inbound_calls' => $nextInbound,
            'record_outbound_calls' => $nextOutbound,
        ];
    }
}
