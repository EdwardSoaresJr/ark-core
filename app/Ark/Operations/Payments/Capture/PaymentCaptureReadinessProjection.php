<?php

namespace App\Ark\Operations\Payments\Capture;

use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Platform\PlatformConnection;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Support\Facades\Auth;

/**
 * Disposable readiness projection for Take Payment (devices + public SDK config).
 * Never includes provider secrets.
 */
final class PaymentCaptureReadinessProjection
{
    /** @var array<string, mixed>|null */
    private static ?array $memo = null;

    /**
     * @return array{
     *   ready: bool,
     *   status: string,
     *   supports_terminal: bool,
     *   supports_keyed: bool,
     *   supports_portal: bool,
     *   devices: list<array{device_ref: string, label: string, ready: bool}>,
     *   public_config: array<string, mixed>|null,
     *   message: ?string,
     *   provider: ?string,
     *   boarding_cta: bool,
     *   boarding_url: ?string,
     *   learn_more_url: ?string,
     *   boarding_authorized: bool,
     *   billing_country: string
     * }
     */
    public function current(): array
    {
        if (self::$memo !== null) {
            return self::$memo;
        }

        $billingCountry = ShopSettings::current()->paymentBillingCountry();
        $boardingAuthorized = (bool) Auth::user()?->can(ArkCapability::SettingsManage->value);

        $response = app(ArkPaymentsClient::class)->readiness();
        if (($response['reason_code'] ?? null) === 'cloud_unavailable') {
            // A shop without integrated card processing gets no message: recorded payment methods are its normal path.
            $connection = PlatformConnection::current();
            $configured = $connection->isConnected() && filled($connection->credential());

            return self::$memo = $this->withDefaults([
                'ready' => false,
                'status' => 'cloud_disconnected',
                'supports_terminal' => false,
                'supports_keyed' => false,
                'supports_portal' => false,
                'devices' => [],
                'public_config' => null,
                'message' => $configured ? 'Card processing is temporarily unavailable.' : null,
                'provider' => null,
                'boarding_cta' => false,
                'boarding_url' => null,
                'learn_more_url' => null,
                'boarding_authorized' => $boardingAuthorized,
                'billing_country' => $billingCountry,
            ], $billingCountry, $boardingAuthorized);
        }

        if (($response['unavailable'] ?? false) === true || ($response['ok'] ?? false) !== true) {
            $body = is_array($response['body'] ?? null) ? $response['body'] : [];

            return self::$memo = $this->withDefaults([
                'ready' => false,
                'status' => (string) ($body['status'] ?? $response['reason_code'] ?? 'cloud_unavailable'),
                'supports_terminal' => false,
                'supports_keyed' => false,
                'supports_portal' => false,
                'devices' => [],
                'public_config' => is_array($body['public_config'] ?? null) ? $body['public_config'] : null,
                'message' => isset($body['message']) ? (string) $body['message'] : 'Card processing is temporarily unavailable.',
                'provider' => isset($body['provider']) ? (string) $body['provider'] : null,
                'boarding_cta' => (bool) ($body['boarding_cta'] ?? false),
                'boarding_url' => filled($body['boarding_url'] ?? null) ? (string) $body['boarding_url'] : null,
                'learn_more_url' => filled($body['learn_more_url'] ?? null) ? (string) $body['learn_more_url'] : null,
                'boarding_authorized' => $boardingAuthorized,
                'billing_country' => $billingCountry,
                'processor_choices' => is_array($body['processor_choices'] ?? null) ? $body['processor_choices'] : [],
                'preferred_processor' => isset($body['preferred_processor']) ? (string) $body['preferred_processor'] : null,
            ], $billingCountry, $boardingAuthorized);
        }

        $body = $response['body'];
        $names = ShopSettings::current()->paymentReaderNames();
        $devices = is_array($body['available_devices'] ?? null)
            ? $body['available_devices']
            : (is_array($body['devices'] ?? null) ? $body['devices'] : []);
        $public = is_array($body['public_config'] ?? null) ? $body['public_config'] : null;
        $status = (string) ($body['status'] ?? 'disconnected');
        $supportsTerminal = (bool) ($body['supports_terminal'] ?? false);
        $supportsKeyed = (bool) ($body['supports_keyed'] ?? false);
        if (is_array($public)) {
            $public['billing_country'] = $public['billing_country'] ?? $billingCountry;
        }

        return self::$memo = $this->withDefaults([
            'ready' => $status === 'connected' && ($supportsTerminal || $supportsKeyed),
            'status' => $status,
            'supports_terminal' => $supportsTerminal,
            'supports_keyed' => $supportsKeyed,
            'supports_portal' => (bool) ($body['supports_portal'] ?? false),
            'devices' => array_values(array_filter(array_map(static function ($d) use ($names): ?array {
                if (! is_array($d)) {
                    return null;
                }
                $ref = (string) ($d['device_ref'] ?? '');
                if ($ref === '') {
                    return null;
                }

                return [
                    'device_ref' => $ref,
                    'label' => $names[$ref] ?? (string) ($d['label'] ?? $ref),
                    'ready' => (bool) ($d['ready'] ?? true),
                ];
            }, $devices))),
            'public_config' => $public,
            'message' => isset($body['message']) ? (string) $body['message'] : null,
            'provider' => isset($body['provider']) ? (string) $body['provider'] : null,
            'processor_choices' => is_array($body['processor_choices'] ?? null) ? $body['processor_choices'] : [],
            'preferred_processor' => isset($body['preferred_processor']) ? (string) $body['preferred_processor'] : null,
            'boarding_cta' => (bool) ($body['boarding_cta'] ?? false),
            'boarding_url' => filled($body['boarding_url'] ?? null) ? (string) $body['boarding_url'] : null,
            'learn_more_url' => filled($body['learn_more_url'] ?? null) ? (string) $body['learn_more_url'] : null,
            'boarding_authorized' => $boardingAuthorized,
            'billing_country' => $billingCountry,
        ], $billingCountry, $boardingAuthorized);
    }

    public static function resetMemo(): void
    {
        self::$memo = null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withDefaults(array $payload, string $billingCountry, bool $boardingAuthorized): array
    {
        $payload['boarding_authorized'] = $boardingAuthorized;
        $payload['billing_country'] = $billingCountry;
        $payload['learn_more_url'] = filled($payload['learn_more_url'] ?? null)
            ? (string) $payload['learn_more_url']
            : null;

        return $payload;
    }
}
