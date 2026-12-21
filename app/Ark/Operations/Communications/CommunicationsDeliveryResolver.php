<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Messaging\NotConfiguredOutboundMessengerTransport;
use App\Ark\Operations\Messaging\NotConfiguredOutboundSmsTransport;
use App\Ark\Operations\Messaging\OutboundMessengerTransport;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use App\Ark\Operations\Telephony\Contracts\TelephonyProvider;
use App\Ark\Operations\Telephony\Providers\NotConfiguredTelephonyProvider;
use App\Ark\Operations\Telephony\TelephonyProviderType;

/**
 * One application authority for the provider that is allowed to deliver.
 * Discovery stays on CommunicationChannelRegistry. Channel adapters do not send.
 */
final class CommunicationsDeliveryResolver
{
    public function __construct(
        private readonly CommunicationChannelRegistry $registry,
    ) {}

    public function selectedProvider(string $channelId): ?CommunicationProvider
    {
        $selected = null;

        foreach ($this->registry->providers($channelId) as $provider) {
            if (! $provider->configured()) {
                continue;
            }

            if ($this->implementationReady($channelId, $provider->id())) {
                $selected = $provider;
            }
        }

        return $selected;
    }

    public function channelReady(string $channelId): bool
    {
        return $this->selectedProvider($channelId) !== null;
    }

    public function smsReady(): bool
    {
        return $this->smsTransport()->isConfigured();
    }

    public function smsTransport(): OutboundSmsTransport
    {
        $provider = $this->selectedProvider('sms');
        if ($provider === null) {
            return new NotConfiguredOutboundSmsTransport;
        }

        $implementation = $this->registry->implementation('sms', $provider->id());

        return $implementation instanceof OutboundSmsTransport
            ? $implementation
            : new NotConfiguredOutboundSmsTransport;
    }

    public function emailReady(): bool
    {
        return $this->channelReady('email');
    }

    public function emailSender(): ?object
    {
        $provider = $this->selectedProvider('email');
        if ($provider === null) {
            return null;
        }

        $implementation = $this->registry->implementation('email', $provider->id());

        return is_object($implementation) ? $implementation : null;
    }

    public function messengerTransport(): OutboundMessengerTransport
    {
        $provider = $this->selectedProvider('messenger');
        if ($provider === null) {
            return new NotConfiguredOutboundMessengerTransport;
        }

        $implementation = $this->registry->implementation('messenger', $provider->id());

        return $implementation instanceof OutboundMessengerTransport
            ? $implementation
            : new NotConfiguredOutboundMessengerTransport;
    }

    public function telephony(): TelephonyProvider
    {
        $provider = $this->selectedProvider('phone');
        if ($provider === null) {
            return new NotConfiguredTelephonyProvider;
        }

        $implementation = $this->registry->implementation('phone', $provider->id());

        return $implementation instanceof TelephonyProvider
            ? $implementation
            : new NotConfiguredTelephonyProvider;
    }

    public function voiceReady(): bool
    {
        try {
            return $this->telephony()->type() !== TelephonyProviderType::None;
        } catch (\Throwable) {
            return false;
        }
    }

    private function implementationReady(string $channelId, string $providerId): bool
    {
        $implementation = $this->registry->implementation($channelId, $providerId);

        return match ($channelId) {
            'sms' => $implementation instanceof OutboundSmsTransport && $implementation->isConfigured(),
            'messenger' => $implementation instanceof OutboundMessengerTransport && $implementation->isConfigured(),
            'phone' => $implementation instanceof TelephonyProvider && $implementation->type() !== TelephonyProviderType::None,
            'email' => is_object($implementation) && method_exists($implementation, 'available') && $implementation->available(),
            default => $implementation !== null,
        };
    }
}
