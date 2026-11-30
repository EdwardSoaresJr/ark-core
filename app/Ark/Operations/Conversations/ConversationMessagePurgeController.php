<?php

namespace App\Ark\Operations\Conversations;

use App\Ark\Operations\Communications\CommunicationsWorkspaceRedirect;
use App\Ark\Runtime\Authorization\ArkCapability;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ConversationMessagePurgeController
{
    public function __construct(
        private readonly ConversationMessageDeletion $deletion,
        private readonly ConversationMessagePurgeProtection $protection,
    ) {}

    public function request(Request $request, Conversation $conversation, int $message): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $model = ConversationMessage::query()
            ->withDeleted()
            ->where('conversation_id', $conversation->id)
            ->whereKey($message)
            ->firstOrFail();

        $this->deletion->requestPurge($model, $actor, $validated['reason']);

        return CommunicationsWorkspaceRedirect::forConversation(
            $conversation,
            'inbox',
            'Permanent deletion requested for review.',
        );
    }

    public function index(Request $request): View
    {
        $actor = $request->user();
        abort_unless($actor !== null && $actor->can(ArkCapability::CommunicationsReviewPurge->value), 403);

        $requests = ConversationMessagePurgeRequest::query()
            ->with(['requestor:id,name', 'message' => fn ($q) => $q->withDeleted()])
            ->where('state', ConversationMessagePurgeRequest::STATE_PENDING)
            ->latest('id')
            ->paginate(25);

        $rows = $requests->getCollection()->map(function (ConversationMessagePurgeRequest $row): array {
            $message = $row->message;
            $eligibility = $message instanceof ConversationMessage
                ? $this->protection->evaluate($message)
                : ['eligible' => false, 'reasons' => ['Message missing.']];

            return [
                'id' => $row->id,
                'requestor' => $row->requestor?->name ?? 'Former staff',
                'reason' => $row->reason,
                'requested_at' => $row->created_at,
                'conversation_id' => $row->conversation_id,
                'message_id' => $row->conversation_message_id,
                'eligible' => $eligibility['eligible'],
                'eligibility_reasons' => $eligibility['reasons'],
                'conversation_url' => route('operations.communications.inbox', [
                    'conversation' => $row->conversation_id,
                ]),
            ];
        });

        $requests->setCollection($rows);

        return view('operations.communications.purge-requests.index', [
            'requests' => $requests,
        ]);
    }

    public function approve(Request $request, ConversationMessagePurgeRequest $purgeRequest): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 403);

        $this->deletion->approvePurge(
            $purgeRequest,
            $actor,
            $request->string('review_reason')->toString() ?: null,
        );

        return back()->with('status', 'Permanent deletion approved.');
    }

    public function reject(Request $request, ConversationMessagePurgeRequest $purgeRequest): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 403);

        $validated = $request->validate([
            'review_reason' => ['required', 'string', 'max:2000'],
        ]);

        $this->deletion->rejectPurge($purgeRequest, $actor, $validated['review_reason']);

        return back()->with('status', 'Permanent deletion request rejected.');
    }

    public function execute(Request $request, ConversationMessagePurgeRequest $purgeRequest): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor !== null, 403);

        $this->deletion->executePurge($purgeRequest, $actor);

        return back()->with('status', 'Permanent deletion executed in ARK. External provider copies may still exist.');
    }
}
