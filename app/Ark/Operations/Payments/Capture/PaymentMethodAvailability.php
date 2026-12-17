<?php

namespace App\Ark\Operations\Payments\Capture;

/**
 * Context-aware availability for permanent Terminal / Keyed positions.
 * Layout stays fixed; capability and merchant state decide muted vs actionable.
 * Core stays processor-neutral: boarding destinations come from Platform readiness.
 */
final class PaymentMethodAvailability
{
    /**
     * @param  array<string, mixed>  $readiness  From PaymentCaptureReadinessProjection::current()
     * @return array{
     *   terminal: array{available: bool, reason: string, message: string, action: string},
     *   keyed: array{available: bool, reason: string, message: string, action: string},
     *   ark_pay: array{
     *     show_cta: bool,
     *     title: string,
     *     body: string,
     *     primary_label: string,
     *     primary_url: ?string,
     *     secondary_label: string,
     *     learn_more_label: ?string,
     *     learn_more_url: ?string
     *   }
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
        $learnMoreUrl = filled($readiness['learn_more_url'] ?? null) ? (string) $readiness['learn_more_url'] : null;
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
        if (! $keyed['available'] && self::hasReadyProcessorChoice($readiness)) {
            $keyed = [
                'available' => true,
                'reason' => 'recovery_processor',
                'message' => 'The preferred card processor is unavailable. Choose the remaining ready processor for this payment.',
                'action' => 'recover',
            ];
        }

        $applicationStatuses = [
            'verification_required',
            'application_in_progress',
            'under_review',
            'additional_information_required',
            'activation_required',
            'merchant_approved_not_ready',
        ];
        $onboardingStatuses = ['boarding_required', 'cloud_disconnected', 'unavailable', 'not_configured', ''];

        $offerOnboarding = $boardingCta
            && $boardingUrl !== null
            && in_array($status, $onboardingStatuses, true)
            && $provider !== 'square'
            && ! $ready;

        $offerContinue = $boardingUrl !== null
            && in_array($status, $applicationStatuses, true)
            && $provider !== 'square'
            && ! $ready;

        $showPrimary = ($offerOnboarding || $offerContinue) && $canManageBoarding && $boardingUrl !== null;
        // Unauthorized staff still see owner/admin guidance when Platform offered boarding, without a clickable start link.
        $showOwnerGate = ($offerOnboarding || $offerContinue) && ! $canManageBoarding;
        // Learn more only when Platform supplies a destination — never invent SaaS links on self-hosted Core.
        $showLearnMore = $learnMoreUrl !== null
            && ! $ready
            && $provider !== 'square'
            && in_array($status, [...$onboardingStatuses, ...$applicationStatuses], true);

        $title = $offerContinue
            ? 'Continue your ARK Pay application'
            : 'Accept payments with ARK Pay';

        $body = match (true) {
            $offerContinue && $canManageBoarding => 'Your ARK Pay application is in progress. Continue where you left off, or check its current status.',
            $offerContinue && ! $canManageBoarding => 'Ask your shop owner or administrator to continue the ARK Pay application for this shop.',
            $offerOnboarding && $canManageBoarding => 'Accept card payments directly within ARK, simplify checkout, and keep payments connected to your repair orders and invoices.',
            $offerOnboarding && ! $canManageBoarding => 'Ask your shop owner or administrator to enable ARK Pay for integrated card payments.',
            $showLearnMore => 'Integrated card processing is not configured for this shop. Learn more about ARK Pay, or ask your shop owner to get started.',
            default => $message ?? 'Integrated card processing is not available for this payment method right now.',
        };

        return [
            'terminal' => $terminal,
            'keyed' => $keyed,
            'ark_pay' => [
                'show_cta' => $showPrimary || $showLearnMore || $showOwnerGate,
                'title' => $title,
                'body' => $body,
                'primary_label' => $offerContinue ? 'Continue application' : 'Get started with ARK Pay',
                'primary_url' => $showPrimary ? $boardingUrl : null,
                'secondary_label' => 'Not now',
                'learn_more_label' => $showLearnMore ? 'Learn more' : null,
                'learn_more_url' => $showLearnMore ? $learnMoreUrl : null,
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
                'message' => 'Payment terminal is offline. Check the reader power and network connection, then try again. Or choose another payment method.',
                'action' => 'troubleshoot',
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
                'message' => 'No payment terminal is configured. Connect a reader in payment settings, or choose another payment method.',
                'action' => 'troubleshoot',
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
        unset($method);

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
                'action' => 'continue',
            ],
            'additional_information_required' => [
                'available' => false,
                'reason' => 'additional_information_required',
                'message' => 'Additional information is needed to continue your ARK Pay application.',
                'action' => 'continue',
            ],
            'activation_required', 'merchant_approved_not_ready' => [
                'available' => false,
                'reason' => 'merchant_not_ready',
                'message' => 'Payment processing is not yet available for this shop.',
                'action' => 'continue',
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

    /**
     * @param  array<string, mixed>  $readiness
     */
    private static function hasReadyProcessorChoice(array $readiness): bool
    {
        foreach ($readiness['processor_choices'] ?? [] as $choice) {
            if (is_array($choice) && ($choice['available'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }
}
