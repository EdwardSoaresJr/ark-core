<?php

namespace App\Ark\Operations\Payments\Capture;

/**
 * Context-aware availability for permanent Terminal / Keyed positions.
 * Layout stays fixed; capability and merchant state decide muted vs actionable.
 */
final class PaymentMethodAvailability
{
    /**
     * @param  array<string, mixed>  $readiness  From PaymentCaptureReadinessProjection::current()
     * @return array{
     *   terminal: array{available: bool, reason: string, message: string, action: string},
     *   keyed: array{available: bool, reason: string, message: string, action: string},
     *   ark_pay: array{show_cta: bool, title: string, body: string, primary_label: string, primary_url: ?string, secondary_label: string}
     * }
     */
    public static function fromReadiness(array $readiness): array
    {
        $status = (string) ($readiness['status'] ?? '');
        $provider = strtolower((string) ($readiness['provider'] ?? ''));
        $ready = (bool) ($readiness['ready'] ?? false);
        $supportsTerminal = (bool) ($readiness['supports_terminal'] ?? false);
        $supportsKeyed = (bool) ($readiness['supports_keyed'] ?? false);
        $devices = is_array($readiness['devices'] ?? null) ? $readiness['devices'] : [];
        $onlineDevices = array_values(array_filter(
            $devices,
            static fn ($d): bool => is_array($d) && ($d['ready'] ?? true) === true,
        ));
        $boardingCta = (bool) ($readiness['boarding_cta'] ?? false);
        $boardingUrl = filled($readiness['boarding_url'] ?? null) ? (string) $readiness['boarding_url'] : null;
        $canManageBoarding = (bool) ($readiness['boarding_authorized'] ?? false);
        $message = filled($readiness['message'] ?? null) ? (string) $readiness['message'] : null;

        $terminal = self::terminalState(
            $ready,
            $supportsTerminal,
            $devices,
            $onlineDevices,
            $status,
            $provider,
            $message,
        );
        $keyed = self::keyedState(
            $ready,
            $supportsKeyed,
            $status,
            $provider,
            $message,
        );

        $offerOnboarding = $boardingCta
            && $boardingUrl !== null
            && in_array($status, ['boarding_required', 'cloud_disconnected', 'unavailable', 'not_configured', ''], true)
            && $provider !== 'square'
            && ! $ready;

        return [
            'terminal' => $terminal,
            'keyed' => $keyed,
            'ark_pay' => [
                'show_cta' => $offerOnboarding && $canManageBoarding,
                'title' => 'Accept payments with ARK Pay',
                'body' => $offerOnboarding && $canManageBoarding
                    ? 'Accept card payments directly within ARK, simplify checkout, and keep your payments connected to your repair orders and invoices.'
                    : ($offerOnboarding
                        ? 'Ask your shop owner or administrator to enable ARK Pay for integrated card payments.'
                        : ($message ?? 'Integrated card processing is not available for this payment method right now.')),
                'primary_label' => 'Get Started with ARK Pay',
                'primary_url' => $offerOnboarding && $canManageBoarding ? $boardingUrl : null,
                'secondary_label' => 'Maybe Later',
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $devices
     * @param  list<array<string, mixed>>  $onlineDevices
     * @return array{available: bool, reason: string, message: string, action: string}
     */
    private static function terminalState(
        bool $ready,
        bool $supportsTerminal,
        array $devices,
        array $onlineDevices,
        string $status,
        string $provider,
        ?string $message,
    ): array {
        if ($ready && $supportsTerminal && $onlineDevices !== []) {
            return [
                'available' => true,
                'reason' => 'ready',
                'message' => '',
                'action' => 'capture',
            ];
        }

        if ($ready && $supportsTerminal && $devices !== [] && $onlineDevices === []) {
            return [
                'available' => false,
                'reason' => 'terminal_offline',
                'message' => 'Payment terminal is offline. Reconnect the reader or choose another payment method.',
                'action' => 'explain',
            ];
        }

        if ($ready && $provider !== '' && ! $supportsTerminal) {
            return [
                'available' => false,
                'reason' => 'processor_no_terminal',
                'message' => 'Terminal payments are not currently supported by the selected processor.',
                'action' => 'explain',
            ];
        }

        if ($ready && $supportsTerminal && $devices === []) {
            return [
                'available' => false,
                'reason' => 'no_terminal_configured',
                'message' => 'No payment terminal is configured.',
                'action' => 'explain',
            ];
        }

        return self::unavailableIntegrated('terminal', $status, $provider, $message);
    }

    /**
     * @return array{available: bool, reason: string, message: string, action: string}
     */
    private static function keyedState(
        bool $ready,
        bool $supportsKeyed,
        string $status,
        string $provider,
        ?string $message,
    ): array {
        if ($ready && $supportsKeyed) {
            return [
                'available' => true,
                'reason' => 'ready',
                'message' => '',
                'action' => 'capture',
            ];
        }

        if ($ready && $provider !== '' && ! $supportsKeyed) {
            return [
                'available' => false,
                'reason' => 'processor_no_keyed',
                'message' => 'Keyed card payments are not currently supported by the selected processor.',
                'action' => 'explain',
            ];
        }

        return self::unavailableIntegrated('keyed', $status, $provider, $message);
    }

    /**
     * @return array{available: bool, reason: string, message: string, action: string}
     */
    private static function unavailableIntegrated(string $method, string $status, string $provider, ?string $message): array
    {
        if ($provider === 'square' || $status === 'connected') {
            return [
                'available' => false,
                'reason' => 'processor_temporarily_unavailable',
                'message' => $message ?: 'Integrated card processing is temporarily unavailable.',
                'action' => 'explain',
            ];
        }

        return match ($status) {
            'verification_required', 'application_in_progress', 'under_review' => [
                'available' => false,
                'reason' => 'application_in_progress',
                'message' => 'Your ARK Pay application is being reviewed.',
                'action' => 'explain',
            ],
            'additional_information_required' => [
                'available' => false,
                'reason' => 'additional_information_required',
                'message' => 'Additional information is needed to continue your ARK Pay application.',
                'action' => 'explain',
            ],
            'activation_required', 'merchant_approved_not_ready' => [
                'available' => false,
                'reason' => 'merchant_not_ready',
                'message' => 'Payment processing is not yet available for this shop.',
                'action' => 'explain',
            ],
            'boarding_required', 'not_configured', 'cloud_disconnected', 'unavailable', '' => [
                'available' => false,
                'reason' => 'no_processor',
                'message' => $message ?: 'Integrated card processing is not configured for this shop.',
                'action' => 'onboard',
            ],
            default => [
                'available' => false,
                'reason' => 'processor_temporarily_unavailable',
                'message' => $message ?: 'Integrated card processing is temporarily unavailable.',
                'action' => 'explain',
            ],
        };
    }
}
