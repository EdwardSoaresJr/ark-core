<?php

namespace App\Ark\Operations\RepairOrders;

use App\Ark\Operations\Conversations\ConversationLink;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationNoteMention;
use App\Ark\Operations\Conversations\StaffNotification;
use Illuminate\Support\Facades\Schema;

/**
 * Prefer RO Communications Team mode when a notification/message has a clear RO context.
 */
final class RepairOrderCommunicationsDeepLink
{
    public function url(RepairOrder $repairOrder, ?int $messageId = null, string $mode = 'team'): string
    {
        $query = array_filter([
            'comms_mode' => in_array($mode, ['customer', 'team', 'all'], true) ? $mode : 'team',
            'message' => $messageId !== null && $messageId > 0 ? $messageId : null,
        ], fn ($value): bool => $value !== null && $value !== '');

        return route('operations.repair-orders.show', $repairOrder).'?'.http_build_query($query).'#comms';
    }

    public function forNotification(StaffNotification $notification): ?string
    {
        $message = $this->messageForNotification($notification);
        $repairOrder = $this->repairOrderForMessage($message)
            ?? $this->repairOrderForConversation((int) ($notification->conversation_id ?? 0));

        if ($repairOrder === null) {
            return null;
        }

        return $this->url($repairOrder, $message?->id, 'team');
    }

    public function repairOrderForNotification(StaffNotification $notification): ?RepairOrder
    {
        return $this->repairOrderForMessage($this->messageForNotification($notification))
            ?? $this->repairOrderForConversation((int) ($notification->conversation_id ?? 0));
    }

    private function messageForNotification(StaffNotification $notification): ?ConversationMessage
    {
        if (! filled($notification->subject_type) || (int) $notification->subject_id <= 0) {
            return null;
        }

        $subjectType = (string) $notification->subject_type;
        $subjectId = (int) $notification->subject_id;

        if ($subjectType === ConversationMessage::class
            || $subjectType === (new ConversationMessage)->getMorphClass()) {
            return ConversationMessage::query()->withDeleted()->find($subjectId);
        }

        if ($subjectType === ConversationNoteMention::class
            || $subjectType === (new ConversationNoteMention)->getMorphClass()) {
            $mention = ConversationNoteMention::query()->find($subjectId);

            return $mention !== null
                ? ConversationMessage::query()->withDeleted()->find((int) $mention->conversation_message_id)
                : null;
        }

        return null;
    }

    private function repairOrderForMessage(?ConversationMessage $message): ?RepairOrder
    {
        if ($message === null) {
            return null;
        }

        $fromMetadata = (int) ($message->metadata['repair_order_id'] ?? 0);
        if ($fromMetadata > 0) {
            return RepairOrder::query()->find($fromMetadata);
        }

        return $this->repairOrderForConversation((int) $message->conversation_id);
    }

    private function repairOrderForConversation(int $conversationId): ?RepairOrder
    {
        if ($conversationId <= 0 || ! Schema::hasTable('conversation_links')) {
            return null;
        }

        $linkedIds = ConversationLink::query()
            ->where('conversation_id', $conversationId)
            ->where('linkable_type', (new RepairOrder)->getMorphClass())
            ->orderByDesc('id')
            ->limit(2)
            ->pluck('linkable_id')
            ->map(fn ($id): int => (int) $id)
            ->values();

        // Only deep-link when the conversation maps to exactly one RO (unambiguous).
        if ($linkedIds->count() !== 1) {
            return null;
        }

        return RepairOrder::query()->find($linkedIds->first());
    }
}
