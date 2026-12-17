<?php

namespace App\Ark\Operations\Telephony;

use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Customers\CustomerSmsSendEligibility;
use App\Ark\Operations\Messaging\OutboundSmsTransport;
use App\Ark\Operations\Messaging\ResolvePhoneSmsCapabilityAction;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Settings\ShopIntegrationCredentials;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Platform\Communications\ArkCommunicationsClient;
use App\Ark\Platform\Communications\ManagedCommunicationsGate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SendMissedCallRescueSmsAction
{
    public function __construct(
        private readonly OutboundSmsTransport $transport,
        private readonly ConversationRecorder $recorder,
        private readonly ConversationResolver $conversations,
        private readonly InboundCallerDisplayPhone $callerPhone,
        private readonly ResolvePhoneSmsCapabilityAction $smsCapability,
    ) {}

    public function execute(CallSession $session): bool
    {
        $session = $session->fresh() ?? $session;

        if ($session->direction !== CallSessionDirection::Inbound) {
            return false;
        }

        if (! $this->isUnansweredMiss($session)) {
            return false;
        }

        $flow = TelephonyCallFlowSettings::fromShopSettings();

        if (! $flow->missedCallRescueEnabled()) {
            return false;
        }

        $credentials = ShopIntegrationCredentials::forCurrentShop();
        $platformSend = ManagedCommunicationsGate::platformSend();

        if (! $platformSend && ! $credentials->twilioConfigured()) {
            return false;
        }

        if (! filled(ShopSettings::current()->telephony_inbound_number)) {
            return false;
        }

        $normalizedPhone = $this->callerPhone->normalizedForSession($session)
            ?? PhoneNumber::normalize($session->normalized_from)
            ?? PhoneNumber::normalize($session->from_number);

        if ($normalizedPhone === null || strlen($normalizedPhone) < 10) {
            return false;
        }

        $cooldownKey = $this->cooldownCacheKey($normalizedPhone);

        if (Cache::has($cooldownKey)) {
            return false;
        }

        if ($this->recentRescueExists($normalizedPhone, $flow->missedCallRescueCooldownMinutes())) {
            Cache::put($cooldownKey, true, now()->addMinutes($flow->missedCallRescueCooldownMinutes()));

            return false;
        }

        $customer = $session->customer_id !== null
            ? Customer::query()->find($session->customer_id)
            : Customer::query()->where('phone', $normalizedPhone)->first();

        if ($customer instanceof Customer) {
            $eligibility = CustomerSmsSendEligibility::for($customer, $credentials, $normalizedPhone);

            if ($eligibility->optedOut() || ! $eligibility->canSend()) {
                return false;
            }
        }

        $capability = $this->smsCapability->execute($normalizedPhone);

        if ($capability !== null && ! $capability->sms_capable) {
            Log::info('missed_call_rescue_sms_skipped_not_capable', [
                'call_session_id' => $session->id,
                'phone' => $normalizedPhone,
                'reason' => $capability->reason,
            ]);

            return false;
        }

        $body = MissedCallRescueCopy::bodyFor($session, $flow);

        try {
            $providerMessageId = $platformSend
                ? $this->sendViaPlatform($normalizedPhone, $body, $session)
                : $this->transport->send($normalizedPhone, $body)->messageId;

            if (ManagedCommunicationsGate::coreMirrorEnabled()) {
                $conversation = $this->conversations->forPhone($normalizedPhone);

                $this->recorder->recordSystemOutboundSms(
                    $conversation,
                    $body,
                    $providerMessageId,
                    metadata: [
                        'missed_call_rescue' => true,
                        'call_session_id' => $session->id,
                    ],
                );
            }

            Cache::put($cooldownKey, true, now()->addMinutes($flow->missedCallRescueCooldownMinutes()));

            return true;
        } catch (Throwable $exception) {
            Log::warning('missed_call_rescue_sms_failed', [
                'call_session_id' => $session->id,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function sendViaPlatform(string $normalizedPhone, string $body, CallSession $session): string
    {
        $platform = app(ArkCommunicationsClient::class)->sendConversationMessage(
            toPhone: $normalizedPhone,
            body: $body,
            idempotencyKey: 'core-missed-rescue-'.$session->id.'-'.Str::uuid(),
            domainObjectType: 'call_session',
            domainObjectId: (string) $session->id,
        );

        if (! ($platform['ok'] ?? false)) {
            throw new \RuntimeException(
                (string) ($platform['message'] ?? 'ARK Communications could not send the missed-call rescue.'),
            );
        }

        $providerSid = (string) ($platform['provider_message_id'] ?? '');
        if ($providerSid === '') {
            $providerSid = 'platform:'.($platform['message_id'] ?? Str::uuid());
        }

        return $providerSid;
    }

    private function isUnansweredMiss(CallSession $session): bool
    {
        if ($session->status !== CallSessionStatus::Missed) {
            return false;
        }

        if ($session->answered_at !== null) {
            return false;
        }

        if ($session->hosted_outcome === HostedCallOutcome::Answered) {
            return false;
        }

        if ((int) $session->dial_duration_seconds > 0) {
            return false;
        }

        return ! $this->hasNormalCallRecording($session);
    }

    private function hasNormalCallRecording(CallSession $session): bool
    {
        if ((int) $session->recording_duration_seconds <= 0 || ! filled($session->recording_url)) {
            return false;
        }

        if (filled($session->voicemail_url)) {
            return false;
        }

        return ! in_array($session->hosted_outcome, [
            HostedCallOutcome::VoicemailLeft,
            HostedCallOutcome::VoicemailOffered,
        ], true);
    }

    private function cooldownCacheKey(string $normalizedPhone): string
    {
        return 'missed_call_rescue:cooldown:'.$normalizedPhone;
    }

    private function recentRescueExists(string $normalizedPhone, int $cooldownMinutes): bool
    {
        $conversation = $this->conversations->findForPhone($normalizedPhone);

        if ($conversation === null) {
            return false;
        }

        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('created_at', '>=', now()->subMinutes($cooldownMinutes))
            ->get(['metadata'])
            ->contains(fn (ConversationMessage $message): bool => ($message->metadata['missed_call_rescue'] ?? false) === true);
    }
}
