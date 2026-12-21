<?php

namespace App\Ark\Operations\Messaging;

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\InboundConversationPayload;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\Telephony\TwilioWebhookVerifier;
use App\Ark\Platform\Communications\ManagedCommunicationsGate;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class TwilioMessagingWebhookController
{
    public function incoming(
        Request $request,
        TwilioWebhookVerifier $verifier,
        InboundSmsConversationIngress $ingress,
    ): Response {
        if (! $verifier->isValid($request)) {
            return response('Invalid signature.', 401);
        }

        if (ManagedCommunicationsGate::rejectCoreTwilioMessagingWebhooks()) {
            return response('', 204);
        }

        $from = PhoneNumber::normalize((string) $request->input('From', '')) ?? '';
        $sid = trim((string) $request->input('MessageSid', ''));
        $media = $this->mediaFromRequest($request);

        $ingress->ingest(new InboundConversationPayload(
            contactSurface: ConversationContactSurface::Phone,
            contactKey: $from,
            providerMessageId: $sid,
            channel: OperationalCommunicationChannel::Sms,
            body: (string) $request->input('Body', ''),
            media: $media,
            metadata: [
                'provider_message_id' => $sid,
                'twilio_message_sid' => $sid,
                'to' => (string) $request->input('To', ''),
            ],
        ));

        return response('', 200);
    }

    public function status(Request $request, TwilioWebhookVerifier $verifier): Response
    {
        if (! $verifier->isValid($request)) {
            return response('Invalid signature.', 401);
        }

        if (ManagedCommunicationsGate::rejectCoreTwilioMessagingWebhooks()) {
            return response('', 204);
        }

        return response('', 204);
    }

    /**
     * @return list<array{url: string, content_type: string, provider_media_sid: ?string}>
     */
    private function mediaFromRequest(Request $request): array
    {
        $count = (int) $request->input('NumMedia', 0);
        $media = [];

        for ($index = 0; $index < $count; $index++) {
            $url = trim((string) $request->input('MediaUrl'.$index, ''));
            if ($url === '') {
                continue;
            }

            $media[] = [
                'url' => $url,
                'content_type' => trim((string) $request->input('MediaContentType'.$index, 'application/octet-stream')) ?: 'application/octet-stream',
                'provider_media_sid' => null,
            ];
        }

        return $media;
    }
}
