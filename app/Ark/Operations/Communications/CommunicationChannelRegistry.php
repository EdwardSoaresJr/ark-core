<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Messaging\OutboundMessengerTransport;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use App\Ark\Operations\Telephony\Contracts\TelephonyProvider;
use App\Ark\Platform\Communications\ManagedCommunicationsGate;
use App\Ark\Platform\Communications\PlatformOutboundSmsTransport;

/**
 * Discovers channels and the providers bound to them.
 * Delivery selection lives on CommunicationsDeliveryResolver.
 * Conversation identity, recording, and Inbox presentation stay on the
 * existing conversation authorities.
 */
final class CommunicationChannelRegistry
{
    /** @var array<string, CommunicationChannelAdapter> */
    private array $adapters = [];

    /** @var array<string, CommunicationProvider> */
    private array $providers = [];

    /** @var array<string, mixed> */
    private array $implementations = [];

    private bool $builtinsRegistered = false;

    public function register(CommunicationChannelAdapter $adapter): void
    {
        $this->adapters[$adapter->id()] = $adapter;
    }

    public function registerProvider(CommunicationProvider $provider, mixed $implementation = null): void
    {
        $key = $provider->channelId().':'.$provider->id();
        $this->providers[$key] = $provider;
        if ($implementation !== null) {
            $this->implementations[$key] = $implementation;
        }
    }

    public function implementation(string $channelId, string $providerId): mixed
    {
        $this->ensureBuiltins();

        $implementation = $this->implementations[$channelId.':'.$providerId] ?? null;

        return $implementation instanceof \Closure ? $implementation() : $implementation;
    }

    public function adapter(string $channelId): ?CommunicationChannelAdapter
    {
        $this->ensureBuiltins();

        return $this->adapters[$channelId] ?? null;
    }

    /**
     * @return list<CommunicationChannelAdapter>
     */
    public function adapters(): array
    {
        $this->ensureBuiltins();

        return array_values($this->adapters);
    }

    /**
     * @return list<CommunicationProvider>
     */
    public function providers(?string $channelId = null): array
    {
        $this->ensureBuiltins();

        $providers = array_values($this->providers);
        if ($channelId === null) {
            return $providers;
        }

        return array_values(array_filter(
            $providers,
            fn (CommunicationProvider $provider): bool => $provider->channelId() === $channelId,
        ));
    }

    public function dispatchAllowed(string $channelId): bool
    {
        $adapter = $this->adapter($channelId);

        return $adapter instanceof CommunicationChannelAdapter
            && $adapter->capabilities()->dispatchAllowed();
    }

    /**
     * True when the selected provider for the channel can actually deliver.
     * History stays visible when this is false; composition uses it for availability.
     * A registered provider that cannot deliver does not make the channel ready.
     */
    public function channelConfigured(string $channelId): bool
    {
        return app(CommunicationsDeliveryResolver::class)->channelReady($channelId);
    }

    /**
     * Existing Inbox channel filters, plus any registered surface that is ready.
     *
     * @return list<CommunicationsSurfaceChannel>
     */
    public function inboxFilterTabs(): array
    {
        $this->ensureBuiltins();

        $tabs = CommunicationsSurfaceChannel::filterTabs();

        foreach ($this->adapters as $adapter) {
            $surface = $adapter->surfaceChannel();
            if ($surface === null || ! $adapter->available() || in_array($surface, $tabs, true)) {
                continue;
            }

            $tabs[] = $surface;
        }

        return $tabs;
    }

    public function ensureBuiltins(): void
    {
        if ($this->builtinsRegistered) {
            return;
        }

        $this->builtinsRegistered = true;

        $this->register(new BuiltinCommunicationChannelAdapter(
            'sms',
            'SMS',
            CommunicationsSurfaceChannel::Sms,
            new CommunicationChannelCapabilities(
                text: true,
                attachments: true,
                deliveryReceipts: true,
                reply: true,
            ),
            fn (): bool => true,
        ));
        $this->registerProvider(new CallableCommunicationProvider(
            'configured_sms',
            'sms',
            managed: false,
            configured: function (): bool {
                try {
                    return $this->smsImplementation()->isConfigured();
                } catch (\Throwable) {
                    return false;
                }
            },
        ), fn (): OutboundSmsTransport => $this->smsImplementation());

        $this->register(new BuiltinCommunicationChannelAdapter(
            'email',
            'Email',
            CommunicationsSurfaceChannel::Email,
            new CommunicationChannelCapabilities(
                text: true,
                attachments: true,
                deliveryReceipts: true,
                threading: true,
                reply: true,
            ),
            fn (): bool => true,
        ));
        $this->registerProvider(new CallableCommunicationProvider(
            'native_mail',
            'email',
            managed: false,
            configured: function (): bool {
                try {
                    return app(SendNativeConversationEmailReply::class)->available();
                } catch (\Throwable) {
                    return false;
                }
            },
        ), fn (): SendNativeConversationEmailReply => app(SendNativeConversationEmailReply::class));

        $this->register(new BuiltinCommunicationChannelAdapter(
            'phone',
            'Phone',
            CommunicationsSurfaceChannel::Phone,
            new CommunicationChannelCapabilities(
                calls: true,
                recordings: true,
                voicemail: true,
            ),
            fn (): bool => true,
        ));
        $this->registerProvider(new CallableCommunicationProvider(
            'configured_voice',
            'phone',
            managed: false,
            configured: function (): bool {
                try {
                    return app(TelephonyProvider::class)->type() !== \App\Ark\Operations\Telephony\TelephonyProviderType::None;
                } catch (\Throwable) {
                    return false;
                }
            },
        ), fn (): TelephonyProvider => app(TelephonyProvider::class));

        $this->register(new BuiltinCommunicationChannelAdapter(
            'messenger',
            'Messenger',
            CommunicationsSurfaceChannel::Messenger,
            new CommunicationChannelCapabilities(
                text: true,
                attachments: true,
                deliveryReceipts: true,
                readReceipts: true,
                reply: true,
            ),
            function (): bool {
                try {
                    return app(CommunicationsDeliveryResolver::class)->messengerTransport()->isConfigured();
                } catch (\Throwable) {
                    return false;
                }
            },
        ));
        $this->registerProvider(new CallableCommunicationProvider(
            'configured_messenger',
            'messenger',
            managed: false,
            configured: function (): bool {
                try {
                    return app(OutboundMessengerTransport::class)->isConfigured();
                } catch (\Throwable) {
                    return false;
                }
            },
        ), fn (): OutboundMessengerTransport => app(OutboundMessengerTransport::class));

        $this->register(new BuiltinCommunicationChannelAdapter(
            'portal',
            'Portal',
            CommunicationsSurfaceChannel::Portal,
            new CommunicationChannelCapabilities(
                text: true,
                reply: true,
            ),
            fn (): bool => true,
        ));

        $this->register(new BuiltinCommunicationChannelAdapter(
            'internal',
            'Internal note',
            null,
            new CommunicationChannelCapabilities(
                text: true,
                internalOnly: true,
            ),
            fn (): bool => true,
        ));
    }

    private function smsImplementation(): OutboundSmsTransport
    {
        if (ManagedCommunicationsGate::platformSend()) {
            return app(PlatformOutboundSmsTransport::class);
        }

        return app(OutboundSmsTransport::class);
    }
}
