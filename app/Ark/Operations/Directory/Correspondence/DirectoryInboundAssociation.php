<?php

declare(strict_types=1);

namespace App\Ark\Operations\Directory\Correspondence;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use Throwable;

/**
 * After an inbound message lands on a phone or email thread, links the one active directory person or
 * organization that owns that endpoint. An endpoint that several records hold stays unlinked and is left
 * to staff (same rule as UnambiguousCustomerLookup). Customer hubs are never touched: the customer keeps
 * the thread identity, and staff may still link a directory record by hand.
 */
final class DirectoryInboundAssociation
{
    public function __construct(
        private readonly UnambiguousDirectoryLookup $lookup,
        private readonly DirectoryContactLinker $linker,
    ) {}

    /** Returns true when a new directory link was made. Never throws: message ingestion must not fail on this. */
    public function associate(Conversation $conversation): bool
    {
        if (! in_array($conversation->contact_surface, [ConversationContactSurface::Phone, ConversationContactSurface::Email], true)) {
            return false;
        }

        try {
            $address = (string) $conversation->contact_address;
            $owner = $conversation->contact_surface === ConversationContactSurface::Phone
                ? $this->lookup->forPhone($address)
                : $this->lookup->forEmail($address);

            return $owner !== null && $this->linker->link($conversation, $owner, null, 'auto');
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
