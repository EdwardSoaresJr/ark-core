<?php

namespace App\Ark\Operations\Payments;

use App\Ark\Platform\Payments\ArkPaymentsClient;
use App\Ark\Platform\Payments\ManagedPaymentsGate;

/**
 * Staff card-present buttons and Web Payments SDK public config.
 * Hosted reads Platform readiness; self-host reads Core Square settings.
 *
 * Portal pay is enabled for Square Web Payments (application_id + location_id)
 * or for hosted Elements processors (public_key + elements SDK + session URL).
 */
final class CardPresentCaptureProjection
{
    /** @var array<string, mixed>|null */
    private ?array $readiness = null;

    public function __construct(
        private readonly ArkPaymentsClient $payments,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function publicConfig(): array
    {
        if (! ManagedPaymentsGate::platformCapture()) {
            return [
                'enabled' => false,
                'applicationId' => '',
                'locationId' => '',
                'environment' => 'sandbox',
                'terminalEnabled' => false,
                'keyedEnabled' => false,
                'portalPayEnabled' => false,
                'emailPayEnabled' => false,
                'webPaymentsSdkUrl' => '',
                'publicKey' => '',
                'elementsSdkUrl' => '',
                'elementsSessionUrl' => '',
                'accountId' => '',
                'savedCardsEnabled' => false,
                'supports_saved_cards' => null,
            ];
        }

        $ready = $this->readiness();
        $public = is_array($ready['public_config'] ?? null) ? $ready['public_config'] : [];
        $connected = ($ready['status'] ?? '') === 'connected';
        $hostedElements = $this->hostedElementsReady($public);
        $squareWebPayments = filled($public['application_id'] ?? null)
            && filled($public['location_id'] ?? null);

        return [
            'enabled' => $connected,
            'applicationId' => (string) ($public['application_id'] ?? ''),
            'locationId' => (string) ($public['location_id'] ?? ''),
            'environment' => (string) ($public['environment'] ?? 'sandbox'),
            'terminalEnabled' => $connected && (bool) ($ready['supports_terminal'] ?? false),
            'keyedEnabled' => $connected && (bool) ($ready['supports_keyed'] ?? false),
            'portalPayEnabled' => $connected
                && (bool) ($ready['supports_portal'] ?? false)
                && (bool) ($ready['supports_keyed'] ?? false)
                && ($squareWebPayments || $hostedElements),
            'emailPayEnabled' => false,
            'webPaymentsSdkUrl' => (string) ($public['web_payments_sdk_url'] ?? ''),
            'publicKey' => (string) ($public['public_key'] ?? ''),
            'elementsSdkUrl' => (string) ($public['elements_sdk_url'] ?? ''),
            'elementsSessionUrl' => (string) ($public['elements_session_url'] ?? $public['session_url'] ?? ''),
            'accountId' => (string) ($public['account_id'] ?? ''),
            // Only when Platform readiness explicitly advertises cards-on-file support.
            'savedCardsEnabled' => $connected && (bool) ($ready['supports_saved_cards'] ?? false),
            'supports_saved_cards' => array_key_exists('supports_saved_cards', $ready)
                ? (bool) $ready['supports_saved_cards']
                : null,
        ];
    }

    /**
     * Snake-case Web Payments SDK public config for Square.js mounts.
     * Null when keyed capture is not ready — callers must not invent tokens.
     *
     * @return array{application_id: string, location_id: string, environment: string, web_payments_sdk_url: string}|null
     */
    public function webPaymentsPublicConfig(): ?array
    {
        if (! $this->keyedEnabled()) {
            return null;
        }

        $ready = $this->readiness();
        $public = is_array($ready['public_config'] ?? null) ? $ready['public_config'] : [];
        $applicationId = (string) ($public['application_id'] ?? '');
        $locationId = (string) ($public['location_id'] ?? '');
        if ($applicationId === '' || $locationId === '') {
            return null;
        }

        return [
            'application_id' => $applicationId,
            'location_id' => $locationId,
            'environment' => (string) ($public['environment'] ?? 'sandbox'),
            'web_payments_sdk_url' => (string) ($public['web_payments_sdk_url'] ?? ''),
        ];
    }

    public function savedCardsEnabled(): bool
    {
        return (bool) ($this->publicConfig()['savedCardsEnabled'] ?? false);
    }

    public function savedCardsBlocker(): string
    {
        if ($this->savedCardsEnabled()) {
            return '';
        }

        $advertised = $this->publicConfig()['supports_saved_cards'] ?? null;
        if ($advertised === false) {
            return 'Platform reports saved cards are not available for this shop.';
        }

        return 'Platform readiness does not currently advertise authorized cards on file for staff AR capture.';
    }

    public function terminalEnabled(): bool
    {
        return (bool) $this->publicConfig()['terminalEnabled'];
    }

    public function keyedEnabled(): bool
    {
        return (bool) $this->publicConfig()['keyedEnabled'];
    }

    public function portalPayEnabled(): bool
    {
        return (bool) $this->publicConfig()['portalPayEnabled'];
    }

    /**
     * @return list<array{device_ref: string, label: string, ready: bool}>
     */
    public function readyDevices(): array
    {
        if (! ManagedPaymentsGate::platformCapture()) {
            return [];
        }

        $devices = $this->readiness()['available_devices'] ?? [];
        if (! is_array($devices)) {
            return [];
        }

        $out = [];
        foreach ($devices as $device) {
            if (! is_array($device) || ! ($device['ready'] ?? false)) {
                continue;
            }
            $ref = (string) ($device['device_ref'] ?? '');
            if ($ref === '') {
                continue;
            }
            $out[] = [
                'device_ref' => $ref,
                'label' => (string) ($device['label'] ?? $ref),
                'ready' => true,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $public
     */
    private function hostedElementsReady(array $public): bool
    {
        return filled($public['elements_sdk_url'] ?? null)
            && filled($public['public_key'] ?? null)
            && filled($public['elements_session_url'] ?? $public['session_url'] ?? null);
    }

    /**
     * @return array<string, mixed>
     */
    private function readiness(): array
    {
        if ($this->readiness !== null) {
            return $this->readiness;
        }

        $this->readiness = $this->payments->readiness();

        return $this->readiness;
    }
}
