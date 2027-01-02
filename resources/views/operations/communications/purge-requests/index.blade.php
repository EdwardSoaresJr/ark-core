<x-operations.app title="Permanent Deletion Requests" ui="tabler">
    <x-tabler.page
        layout="fluid"
        title="Permanent Deletion Requests"
    >
        <p class="text-secondary mb-3" data-purge-requests-guidance>Review soft-deleted messages before ARK permanently removes their content. External provider copies may still exist.</p>

        @if (session('status'))
            <div class="alert alert-success" role="status">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Requestor</th>
                            <th>Message</th>
                            <th>Reason</th>
                            <th>Requested</th>
                            <th>Eligibility</th>
                            <th class="w-1">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($requests as $row)
                            <tr>
                                <td>{{ $row['requestor'] }}</td>
                                <td>
                                    <a href="{{ $row['conversation_url'] }}">Conversation #{{ $row['conversation_id'] }}</a>
                                    <div class="text-secondary small">Message #{{ $row['message_id'] }}</div>
                                </td>
                                <td class="text-wrap">{{ $row['reason'] }}</td>
                                <td class="text-nowrap">{{ $row['requested_at']?->timezone(config('app.display_timezone'))->format('M j, g:i A') }}</td>
                                <td>
                                    @if ($row['eligible'])
                                        <span class="badge bg-green-lt">Eligible</span>
                                    @else
                                        <span class="badge bg-red-lt">Protected</span>
                                        <div class="small text-secondary text-wrap">{{ implode(' ', $row['eligibility_reasons']) }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn-list flex-nowrap">
                                        <form method="POST" action="{{ route('operations.communications.purge-requests.approve', $row['id']) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-primary" @disabled(! $row['eligible'])>Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('operations.communications.purge-requests.reject', $row['id']) }}" class="d-flex gap-1">
                                            @csrf
                                            <input type="text" name="review_reason" class="form-control form-control-sm" placeholder="Reject reason" required>
                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Reject</button>
                                        </form>
                                        @can(\App\Ark\Runtime\Authorization\ArkCapability::CommunicationsExecutePurge->value)
                                            <form method="POST" action="{{ route('operations.communications.purge-requests.execute', $row['id']) }}" onsubmit="return confirm('Permanently delete this message content from ARK? Provider copies may remain.');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-danger" disabled title="Approve first, then execute from an approved request.">Execute</button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-secondary">No pending permanent-deletion requests.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($requests->hasPages())
                <div class="card-footer">{{ $requests->links() }}</div>
            @endif
        </div>
    </x-tabler.page>
</x-operations.app>
