<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationPinning;
use App\Ark\Operations\Conversations\ConversationReadTracker;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\Conversations\StaleConversationWorkException;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ConversationWorkController
{
    private const ORGANIZE_ACTIONS = ['archive', 'restore_archive', 'spam', 'restore_spam'];

    private const PIN_ACTIONS = ['pin_personal', 'unpin_personal', 'pin_shop', 'unpin_shop'];

    private const WORK_ACTIONS = ['assign', 'follow_up', 'wait', 'resolve', 'reopen', 'unread'];

    public function __invoke(
        Request $request,
        Conversation $conversation,
        ConversationWork $work,
        ConversationReadTracker $reads,
        ConversationPinning $pinning,
    ): RedirectResponse|JsonResponse {
        $allowed = array_merge(self::WORK_ACTIONS, self::ORGANIZE_ACTIONS, self::PIN_ACTIONS);

        $data = $request->validate([
            'action' => ['required', Rule::in($allowed)],
            'assign_to' => ['nullable', Rule::in(['me', 'user', 'unassign'])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'due_at' => ['nullable', 'date'],
            'filter' => ['nullable', Rule::in(['needs', 'waiting', 'resolved', 'all', 'archived', 'spam'])],
            'owner' => ['nullable', Rule::in(['everyone', 'mine', 'unassigned'])],
            'posture_changed_at' => ['nullable', 'string', 'max:64'],
        ]);

        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        if ($data['action'] === 'unread') {
            $reads->markUnread($conversation, $actor);

            if ($request->expectsJson()) {
                return response()->json(['ok' => true, 'action' => 'unread', 'status' => 'Marked unread.', 'in_list' => true, 'leave' => true]);
            }

            return redirect()
                ->route('operations.communications.inbox', array_filter([
                    'filter' => $this->workingFilter($data['filter'] ?? null),
                    'owner' => ($data['owner'] ?? 'everyone') !== 'everyone' ? $data['owner'] : null,
                ]))
                ->with('status', 'Marked unread.');
        }

        if (in_array($data['action'], self::ORGANIZE_ACTIONS, true)) {
            abort_unless($actor->can(ArkCapability::CommunicationsOrganize->value), 403);
        }

        if (in_array($data['action'], ['pin_personal', 'unpin_personal'], true)) {
            abort_unless($actor->can(ArkCapability::CommunicationsPinPersonal->value), 403);
        }

        if (in_array($data['action'], ['pin_shop', 'unpin_shop'], true)) {
            abort_unless($actor->can(ArkCapability::CommunicationsPinShop->value), 403);
        }

        // Pin preferences do not change shared posture; skip stale check.
        if (! in_array($data['action'], self::PIN_ACTIONS, true)) {
            try {
                $work->assertCurrent($conversation, $data['posture_changed_at'] ?? null);
            } catch (StaleConversationWorkException $exception) {
                return $request->expectsJson()
                    ? response()->json(['ok' => false, 'message' => 'Someone else just updated this conversation. It now shows the latest; try again if it still needs it.'], 409)
                    : back()->with('error', $exception->getMessage());
            }
        }

        if ($data['action'] === 'assign' && ($data['assign_to'] ?? 'me') === 'user'
            && ! User::query()->active()->role([ArkRole::Admin->value, ArkRole::Advisor->value])->whereKey((int) ($data['user_id'] ?? 0))->exists()) {
            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => 'Choose an active advisor to assign.'], 422)
                : back()->with('error', 'Choose an active advisor to assign.');
        }

        match ($data['action']) {
            'assign' => $work->assign($conversation, $this->owner($data, $actor)),
            'follow_up' => $work->followUp(
                $conversation,
                $actor,
                filled($data['due_at'] ?? null)
                    ? ShopDisplayTimezone::parseLocal((string) $data['due_at'])
                    : ShopDisplayTimezone::now()->addDay()->setTime(8, 0),
            ),
            'wait' => $work->wait($conversation, $actor),
            'resolve' => $work->resolve($conversation, $actor),
            'reopen' => $work->markNeedsAttention($conversation),
            'archive' => $work->archive($conversation, $actor),
            'restore_archive' => $work->restoreFromArchive($conversation, $actor),
            'spam' => $work->markSpam($conversation, $actor),
            'restore_spam' => $work->restoreFromSpam($conversation, $actor),
            'pin_personal' => $pinning->pinPersonal($conversation, $actor),
            'unpin_personal' => $pinning->unpinPersonal($conversation, $actor),
            'pin_shop' => $pinning->pinShop($conversation, $actor),
            'unpin_shop' => $pinning->unpinShop($conversation, $actor),
        };

        $conversation = $conversation->fresh() ?? $conversation;
        $filter = $this->workingFilter($data['filter'] ?? null);
        $status = match ($data['action']) {
            'assign' => $conversation->owned_by_user_id === null ? 'Unassigned.' : 'Assigned.',
            'follow_up' => 'Follow-up scheduled.',
            'wait' => 'Marked waiting.',
            'resolve' => 'Conversation resolved.',
            'archive' => 'Conversation archived.',
            'restore_archive' => 'Conversation restored from archive.',
            'spam' => 'Conversation marked as spam.',
            'restore_spam' => 'Conversation restored from spam.',
            'pin_personal' => 'Pinned for you.',
            'unpin_personal' => 'Unpinned for you.',
            'pin_shop' => 'Pinned for the shop.',
            'unpin_shop' => 'Shop pin removed.',
            default => 'Conversation reopened.',
        };

        if ($request->expectsJson()) {
            $listFilter = $this->workingFilter($data['filter'] ?? null);
            $lane = $work->lane($conversation);
            $activeLanes = ['needs', 'waiting', 'resolved'];

            $inList = match ($listFilter) {
                'archived' => $lane === 'archived',
                'spam' => $lane === 'spam',
                'all' => in_array($lane, [...$activeLanes, 'archived'], true),
                default => $lane === $listFilter,
            } && match ($data['owner'] ?? 'everyone') {
                'mine' => (int) $conversation->owned_by_user_id === (int) $actor->id,
                'unassigned' => $conversation->owned_by_user_id === null,
                default => true,
            };

            return response()->json([
                'ok' => true,
                'action' => $data['action'],
                'status' => $status,
                'lane' => $lane,
                'in_list' => $inList,
                'leave' => in_array($data['action'], ['archive', 'spam'], true) && ! $inList,
                'pin' => [
                    'personal' => $pinning->isPinnedPersonal($conversation, $actor),
                    'shop' => $pinning->isPinnedShop($conversation),
                ],
            ]);
        }

        return redirect()
            ->route('operations.communications.inbox', array_filter([
                'filter' => $filter,
                'conversation' => $conversation->id,
                'owner' => ($data['owner'] ?? 'everyone') !== 'everyone' ? $data['owner'] : null,
            ]))
            ->with('status', $status);
    }

    private function workingFilter(?string $filter): string
    {
        return in_array($filter, ['needs', 'waiting', 'resolved', 'all', 'archived', 'spam'], true)
            ? $filter
            : 'all';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function owner(array $data, User $actor): ?User
    {
        return match ((string) ($data['assign_to'] ?? 'me')) {
            'unassign' => null,
            'user' => User::query()->findOrFail((int) $data['user_id']),
            default => $actor,
        };
    }
}
