<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Platform\Communications\ManagedCommunicationsGate;
use Illuminate\Http\JsonResponse;

/**
 * Retired platform inbox send. Conversation history is a Core record, so this
 * route never delivers a message from the platform transcript.
 */
final class SendPlatformConversationMessageController
{
    public function __invoke(): JsonResponse
    {
        abort_unless(ManagedCommunicationsGate::platformInbox(), 404);

        abort(404);
    }
}
