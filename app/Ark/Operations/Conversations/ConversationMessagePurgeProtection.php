<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\CommunicationEvent;
use Illuminate\Support\Facades\Schema;

/**
 * Permanent deletion eligibility from authoritative relationships — not a lone boolean.
 * When uncertain, block the purge.
 */
final class ConversationMessagePurgeProtection
{
    /**
     * @return array{eligible: bool, reasons: list<string>}
     */
    public function evaluate(ConversationMessage $message): array
    {
        $message = ConversationMessage::query()->withDeleted()->findOrFail($message->id);
        $reasons = [];

        if ($message->isPurged()) {
            $reasons[] = 'Message content was already permanently deleted.';
        }

        $metadata = is_array($message->metadata) ? $message->metadata : [];

        foreach ([
            'estimate_authorization_id' => 'Linked to a customer estimate authorization.',
            'authorization_id' => 'Linked to a customer authorization record.',
            'invoice_id' => 'Linked to an invoice.',
            'payment_id' => 'Linked to a payment or receipt.',
            'financial_event_id' => 'Linked to a financial audit event.',
            'repair_order_authorization_id' => 'Linked to repair-order authorization evidence.',
            'portal_signature_id' => 'Linked to a portal signature / approval.',
            'document_id' => 'Linked to a retained document delivery.',
        ] as $key => $reason) {
            if (filled($metadata[$key] ?? null)) {
                $reasons[] = $reason;
            }
        }

        if (($metadata['protected'] ?? false) === true || ($metadata['retention_required'] ?? false) === true) {
            $reasons[] = 'Message is marked retention-required.';
        }

        if (($metadata['kind'] ?? null) === 'authorization' || ($metadata['kind'] ?? null) === 'estimate_approval') {
            $reasons[] = 'Message kind is a protected customer authorization.';
        }

        if (Schema::hasTable('communication_events')) {
            $protectedEvent = CommunicationEvent::query()
                ->where('conversation_message_id', $message->id)
                ->where(function ($query): void {
                    $query->whereIn('type', [
                        'authorization_captured',
                        'estimate_approved',
                        'payment_received',
                        'invoice_sent',
                        'portal_signature',
                    ])->orWhere('summary', 'like', '%authorization%')
                        ->orWhere('summary', 'like', '%approved estimate%')
                        ->orWhere('summary', 'like', '%payment%');
                })
                ->exists();

            if ($protectedEvent) {
                $reasons[] = 'Related communication event records require retention.';
            }
        }

        // Prefer authoritative table links over optional metadata alone.
        foreach ([
            'estimate_authorizations' => ['conversation_message_id', 'Linked to a customer estimate authorization.'],
            'portal_estimate_authorizations' => ['conversation_message_id', 'Linked to a portal estimate authorization.'],
            'repair_order_authorizations' => ['conversation_message_id', 'Linked to a repair-order authorization.'],
            'payments' => ['conversation_message_id', 'Linked to a payment record.'],
            'invoices' => ['conversation_message_id', 'Linked to an invoice.'],
            'financial_events' => ['conversation_message_id', 'Linked to a financial audit event.'],
        ] as $table => [$column, $reason]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $exists = \Illuminate\Support\Facades\DB::table($table)
                ->where($column, $message->id)
                ->exists();

            if ($exists) {
                $reasons[] = $reason;
            }
        }

        $documentId = (int) ($metadata['document_id'] ?? 0);
        if ($documentId > 0 && Schema::hasTable('documents')) {
            if (\Illuminate\Support\Facades\DB::table('documents')->where('id', $documentId)->exists()) {
                $reasons[] = 'Linked to a retained document delivery.';
            }
        }

        return [
            'eligible' => $reasons === [],
            'reasons' => array_values(array_unique($reasons)),
        ];
    }
}
