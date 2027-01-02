@php
    use App\Support\Branding\Branding;

    $learnName = Branding::learnName();
@endphp

<x-operations.app :title="$learnName.' · Team Progress'" ui="tabler">
    <x-tabler.page
        layout="fluid"
        title="Team Progress"
        :pretitle="$learnName"
        actions-label="ARKademy Actions"
    >
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.learn.index')" icon="arrow-left" label="Back to Guides" />
        </x-slot:actions>

        <p class="text-secondary mb-3" data-team-progress-guidance>Who has finished required training guides. Progress is tracked; workboard access is not blocked shop-wide.</p>

        <div class="card">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Staff</th>
                            <th>Role</th>
                            <th>Progress</th>
                            <th>Status</th>
                            <th>Outstanding</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            @php
                                $outstanding = collect($row['progress'])->where('completed', false)->values();
                            @endphp
                            <tr>
                                <td>{{ $row['user']->name }}</td>
                                <td>{{ $row['role_label'] }}</td>
                                <td style="font-variant-numeric: tabular-nums">
                                    {{ $row['summary']['completed'] }}/{{ $row['summary']['required'] }}
                                    @if ($row['summary']['required'] > 0)
                                        <span class="text-secondary">({{ $row['summary']['percent'] }}%)</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row['current'])
                                        <span class="badge bg-green-lt">Current</span>
                                    @elseif ($row['snooze'])
                                        <span class="badge bg-yellow-lt">Snoozed Until {{ $row['snooze']['snoozed_until_label'] }}</span>
                                    @elseif ($row['summary']['required'] === 0)
                                        <span class="badge bg-secondary-lt">N/A</span>
                                    @else
                                        <span class="badge bg-azure-lt">Required</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($outstanding->isEmpty())
                                        <span class="text-secondary">-</span>
                                    @else
                                        <ul class="mb-0 ps-3">
                                            @foreach ($outstanding as $article)
                                                <li>{{ $article['title'] }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-secondary">No active staff accounts found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
