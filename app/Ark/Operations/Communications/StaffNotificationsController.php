<?php

namespace App\Ark\Operations\Communications;

use App\Ark\Operations\Conversations\ConversationCollaborationAccess;
use App\Ark\Operations\Conversations\StaffNotification;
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
            ->orderByRaw('read_at is null desc')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return view('operations.communications.notifications', [
            'notifications' => $notifications,
            'hasFullInbox' => $access->hasFullInbox($user),
        ]);
    }

    public function markRead(Request $request, StaffNotification $notification, ConversationCollaborationAccess $access): RedirectResponse
    {
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 404);

        $notification->forceFill(['read_at' => $notification->read_at ?? now()])->save();

        $conversation = $notification->conversation;

        if ($conversation === null || ! $access->canViewConversation($request->user(), $conversation)) {
            return redirect()->route('operations.staff-notifications.index');
        }

        return redirect()->to(
            $access->hasFullInbox($request->user())
                ? CommunicationsInbox::url(['conversation' => $conversation->id])
                : route('operations.communications.involved', ['conversation' => $conversation->id]),
        );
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
