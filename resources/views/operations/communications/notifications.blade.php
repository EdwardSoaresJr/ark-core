@php
    /** @var \Illuminate\Support\Collection<int, \App\Ark\Operations\Conversations\StaffNotification> $notifications */
    $unread = $notifications->whereNull('read_at')->count();
@endphp

<x-operations.app title="Notifications" ui="tabler">
    <x-tabler.page layout="focused" pretitle="Communications" title="Notifications">
        <div class="d-flex flex-column gap-3" data-staff-notifications>
            @if (session('status'))
                <div class="alert alert-success mb-0" role="status">{{ session('status') }}</div>
            @endif

            <div class="d-flex align-items-center justify-content-between gap-2">
                <p class="text-secondary mb-0">Mentions, follow-ups, and internal notes for you. In-app only.</p>
                @if ($unread > 0)
                    <form method="POST" action="{{ route('operations.staff-notifications.read-all') }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-ghost-secondary" data-staff-notifications-read-all>Mark all read</button>
                    </form>
                @endif
            </div>

            <div class="list-group list-group-flush card">
                @forelse ($notifications as $notification)
                    <form
                        method="POST"
                        action="{{ route('operations.staff-notifications.read', $notification) }}"
                        class="list-group-item p-0"
                        data-staff-notification="{{ $notification->kind }}"
                    >
                        @csrf
                        <button type="submit" class="btn btn-link text-start text-reset text-decoration-none w-100 px-3 py-2">
                            <span @class(['d-block', 'fw-bold' => $notification->read_at === null])>{{ $notification->title }}</span>
                            @if (filled($notification->body))
                                <span class="d-block small text-secondary">{{ $notification->body }}</span>
                            @endif
                            <span class="d-block small text-secondary">{{ $notification->created_at?->diffForHumans() }}</span>
                        </button>
                    </form>
                @empty
                    <div class="list-group-item text-secondary">No notifications yet.</div>
                @endforelse
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
