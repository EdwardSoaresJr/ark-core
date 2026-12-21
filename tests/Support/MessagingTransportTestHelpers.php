<?php

use App\Ark\Operations\Messaging\OutboundSmsTransport;
use Tests\Support\FakeOutboundSmsTransport;

function bindFakeOutboundSms(string $messageId = 'SMfake0001', string $status = 'queued'): FakeOutboundSmsTransport
{
    // Core outbound fakes still pass ShopIntegrationCredentials::twilioConfigured().
    config([
        'services.twilio.account_sid' => config('services.twilio.account_sid') ?: 'ACfakeoutboundsmssuite',
        'services.twilio.auth_token' => config('services.twilio.auth_token') ?: 'fake-outbound-sms-test-token',
        'services.twilio.from' => config('services.twilio.from') ?: '+17195559999',
    ]);

    $transport = new FakeOutboundSmsTransport($messageId, $status);
    app()->instance(OutboundSmsTransport::class, $transport);

    return $transport;
}

function bindFailingOutboundSms(string $message = 'Outbound SMS failed.'): FakeOutboundSmsTransport
{
    $transport = new FakeOutboundSmsTransport(fail: true, failureMessage: $message);
    app()->instance(OutboundSmsTransport::class, $transport);

    return $transport;
}

function fakeOutboundSmsCode(FakeOutboundSmsTransport $transport): string
{
    foreach ($transport->sent as $sent) {
        if (preg_match('/(\d{6})/', (string) ($sent['body'] ?? ''), $matches) === 1) {
            return $matches[1];
        }
    }

    throw new RuntimeException('The shop SMS port did not send a verification code.');
}
