@if ($full ?? false)
    @include('operations.communications.partials.channel-tabs')
@endif

@include('operations.work.partials.queue-comms-attention')

@if ($full ?? false)
    <div
        id="ops-work-recent-activity"
        class="card"
        data-fragment-url="{{ route('operations.communications.recent-activity.fragment', request()->only('channel')) }}"
    >
        <div class="card-header">
            <div>
                <h3 class="card-title">
                    Recent Activity
                    <span
                        data-recent-activity-count
                        class="text-secondary fw-normal"
                        @if (($recent_activity ?? []) === []) hidden @endif
                    >
                        @if (($recent_activity ?? []) !== [])
                            ({{ count($recent_activity) }})
                        @endif
                    </span>
                </h3>
                <div class="card-subtitle">Calls and messages in the last {{ \App\Ark\Operations\Communications\CommunicationsQueueWindow::HOURS }} hours.</div>
            </div>
        </div>
        <div data-recent-activity-list>
            @include('operations.communications.partials.recent-activity-list', [
                'rows' => $recent_activity ?? [],
            ])
        </div>
    </div>
@endif
