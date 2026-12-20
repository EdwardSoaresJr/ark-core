<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * Capability-specific email reply contract. Channel adapters do not send.
 */
interface ConversationEmailReplySender
{
    public function available(): bool;

    /**
     * @param  list<string>  $cc
     * @param  list<string>  $bcc
     * @param  list<UploadedFile>  $attachments
     */
    public function send(
        Conversation $conversation,
        User $actor,
        string $body,
        ?string $subject = null,
        array $cc = [],
        array $bcc = [],
        array $attachments = [],
        ?string $idempotencyKey = null,
    ): ConversationMessage;
}
