<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\StaffNotification;
use App\Ark\Operations\Conversations\StaffNotifier;
use App\Ark\Operations\Work\AdvisorFollowUp;
use App\Support\Database\DatabaseDialect;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class StaffNotificationsController
{
    public function index(Request $request, ConversationCollaborationAccess $access): View
    {
        $user = $request->user();

        $notifications = StaffNotification::query()
            ->where('user_id', $user->id)
            ->orderByRaw(DatabaseDialect::conditionOrder('read_at is null', new StaffNotification).' desc')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $myFollowUps = AdvisorFollowUp::query()
            ->with('conversation')
            ->where('assigned_to_user_id', $user->id)
            ->where('status', 'pending')
            ->whereNull('completed_at')
            ->orderBy('due_at')
            ->limit(25)
            ->get()
            ->map(fn (AdvisorFollowUp $followUp): array => [
                'id' => $followUp->id,
                'notes' => (string) $followUp->notes,
                'due_label' => $followUp->due_at?->diffForHumans(),
                'overdue' => $followUp->due_at !== null && $followUp->due_at->isPast(),
                'open_url' => $followUp->conversation !== null && $access->canViewConversation($user, $followUp->conversation)
                    ? ($access->hasFullInbox($user)
                        ? CommunicationsInbox::url(['conversation' => $followUp->conversation_id])
                        : route('operations.communications.involved', ['conversation' => $followUp->conversation_id]))
                    : null,
                'complete_url' => route('operations.communications.follow-ups.complete', $followUp),
            ])
            ->all();

        return view('operations.communications.notifications', [
            'myFollowUps' => $myFollowUps,
            'notifications' => $notifications,
            'hasFullInbox' => $access->hasFullInbox($user),
        ]);
    }

    public function unreadCount(Request $request, StaffNotifier $notifier): JsonResponse
    {
        return response()->json(['count' => $notifier->unreadCount($request->user())]);
    }

    public function markRead(
        Request $request,
        StaffNotification $notification,
        ConversationCollaborationAccess $access,
        StaffNotificationDeepLink $inboxDeepLinks,
        \App\Ark\Operations\RepairOrders\RepairOrderCommunicationsDeepLink $deepLinks,
    ): RedirectResponse {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 404);

        $notification->forceFill(['read_at' => $notification->read_at ?? now()])->save();

        $conversation = $notification->conversation;

        if ($conversation === null || ! $access->canViewConversation($request->user(), $conversation)) {
            return redirect()->route('operations.staff-notifications.index');
        }

        $roUrl = $deepLinks->forNotification($notification);
        if (is_string($roUrl) && $roUrl !== '') {
            $repairOrder = $deepLinks->repairOrderForNotification($notification);
            if ($repairOrder !== null
                && ($request->user()->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersView->value)
                    || $request->user()->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value))) {
                return redirect()->to($roUrl);
            }
        }

        $inboxUrl = $inboxDeepLinks->forNotification($notification, $request->user());

        return $inboxUrl !== null
            ? redirect()->to($inboxUrl)
            : redirect()->route('operations.staff-notifications.index');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        StaffNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return redirect()->route('operations.staff-notifications.index')->with('status', 'Notifications marked read.');
    }
}
