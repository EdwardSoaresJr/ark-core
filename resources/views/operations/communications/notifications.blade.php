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

            <section class="card" data-staff-my-follow-ups>
                <div class="card-header py-2"><h3 class="card-title mb-0">My follow-ups</h3></div>
                <div class="list-group list-group-flush">
                    @forelse ($myFollowUps ?? [] as $row)
                        <div class="list-group-item d-flex align-items-start gap-2 py-2" data-staff-my-follow-up>
                            <div class="flex-fill" style="min-width: 0">
                                <div class="fw-medium">{{ $row['notes'] }}</div>
                                <div class="small text-secondary">
                                    @if (filled($row['due_label']))
                                        <span @class(['text-danger' => $row['overdue']])>due {{ $row['due_label'] }}</span>
                                    @endif
                                    @if ($row['open_url'])
                                        · <a href="{{ $row['open_url'] }}">Open conversation</a>
                                    @endif
                                </div>
                            </div>
                            <form method="POST" action="{{ $row['complete_url'] }}" class="flex-shrink-0">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="redirect" value="{{ route('operations.staff-notifications.index') }}">
                                <button type="submit" class="btn btn-sm btn-outline-secondary">Done</button>
                            </form>
                        </div>
                    @empty
                        <div class="list-group-item text-secondary small">Nothing assigned to you.</div>
                    @endforelse
                </div>
            </section>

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
