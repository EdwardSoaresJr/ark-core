<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Directory\RepairOrderParticipant;
use App\Ark\Operations\Conversations\ConversationMessagePolicy;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Events\OperationalEventName;
use App\Ark\Operations\Events\OperationalEventRecorder;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderConcurrency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperationalCommunicationStoreController
{
    public function __invoke(
        Request $request,
        RepairOrder $repairOrder,
        OperationalEventRecorder $events,
        RepairOrderConcurrency $concurrency,
        ConversationRecorder $conversations,
        CommunicationEventRecorder $communicationEvents,
    ): RedirectResponse {
        $repairOrder->ensureOpenForEditing();
        $concurrency->guard($request, $repairOrder);

        $data = $request->validate([
            'communication_type' => ['required', Rule::enum(OperationalCommunicationType::class)],
            'channel' => ['required', Rule::enum(OperationalCommunicationChannel::class)],
            'direction' => ['required', Rule::enum(OperationalCommunicationDirection::class)],
            'summary' => ['required', 'string', 'max:1000'],
            // Optional third-party context (warranty company, adjuster, supplier on this visit).
            'participant_id' => ['nullable', 'integer'],
            'organization_id' => ['nullable', 'integer', 'exists:directory_organizations,id'],
            'person_id' => ['nullable', 'integer', 'exists:directory_people,id'],
        ]);

        $directoryContext = $this->directoryContext($repairOrder, $data);

        $eventType = OperationalCommunicationType::from($data['communication_type']);
        $channel = OperationalCommunicationChannel::from($data['channel']);
        $direction = OperationalCommunicationDirection::from($data['direction']);
        $summary = trim($data['summary']);

        $message = null;

        if (ConversationMessagePolicy::recordsFromManualLog($eventType)) {
            $message = $conversations->recordAdvisorLog(
                $repairOrder,
                $request->user(),
                $channel,
                $direction,
                $summary,
                $directoryContext,
            );
        }

        $event = $communicationEvents->record(
            $repairOrder,
            $eventType,
            $channel,
            $direction,
            $summary,
            actor: $request->user(),
            message: $message,
        );

        $events->record(
            OperationalEventName::OperationalCommunicationLogged,
            $repairOrder,
            actor: $request->user(),
            payload: [
                'communication_event_id' => $event->id,
                'communication_type' => $eventType->value,
                'channel' => $channel->value,
                'direction' => $direction->value,
            ],
        );

        return redirect()
            ->back()
            ->with('status', 'Communication logged.');
    }

    /**
     * Message metadata naming the directory participant/organization/person this log is about.
     * A participant must belong to this repair order; anything else is rejected rather than stored.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function directoryContext(RepairOrder $repairOrder, array $data): array
    {
        $participantId = isset($data['participant_id']) ? (int) $data['participant_id'] : null;
        $organizationId = isset($data['organization_id']) ? (int) $data['organization_id'] : null;
        $personId = isset($data['person_id']) ? (int) $data['person_id'] : null;

        if ($participantId === null && $organizationId === null && $personId === null) {
            return [];
        }

        if ($participantId !== null) {
            $participant = RepairOrderParticipant::query()
                ->where('repair_order_id', $repairOrder->id)
                ->find($participantId);

            if (! $participant instanceof RepairOrderParticipant) {
                throw ValidationException::withMessages(['participant_id' => 'That participant is not on this repair order.']);
            }

            $organizationId ??= $participant->organization_id;
            $personId ??= $participant->person_id;
        }

        return array_filter([
            'third_party' => true,
            'repair_order_id' => $repairOrder->id,
            'participant_id' => $participantId,
            'organization_id' => $organizationId,
            'person_id' => $personId,
        ], fn ($value): bool => $value !== null);
    }
}
