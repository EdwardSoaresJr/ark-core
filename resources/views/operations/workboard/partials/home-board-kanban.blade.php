@php
    /** @var list<\App\Ark\Operations\Workboard\JobBoardListRow> $jobBoardListRows */
    /** @var \App\Ark\Operations\Workboard\JobBoardListPage $jobBoardListPage */
    $kanbanColumns = $jobBoardListPage->kanbanColumns;
    $hasAnyCards = collect($kanbanColumns)->contains(fn ($column) => $column->totalCount > 0);
@endphp

<div
    data-job-board-cards
    data-job-board-kanban
    class="ark-job-board-cards ark-job-board-kanban"
    data-phone-board="all"
    @if ($hasAnyCards && isset($kanbanColumns[0]))
        data-job-board-kanban-active-column="{{ $kanbanColumns[0]->key }}"
    @endif
>
    @php
        $phoneUserId = (string) (auth()->id() ?? '');
        $myJobsCount = $jobBoardListPage->repairOrders
            ->filter(function ($repairOrder) use ($phoneUserId): bool {
                if ($phoneUserId === '') {
                    return false;
                }
                $ownerId = $repairOrder->concerns
                    ->flatMap->workGroups
                    ->first(fn ($group) => $group->hasOwner())
                    ?->owner_user_id;

                return (string) ($ownerId ?? $repairOrder->assigned_technician_id ?? '') === $phoneUserId;
            })
            ->count();
        $inBayCount = collect($kanbanColumns)->firstWhere('key', 'work_in_progress')?->totalCount ?? 0;
        $waitingCount = collect($kanbanColumns)->firstWhere('key', 'waiting_approval')?->totalCount ?? 0;
        $phoneScope = $jobBoardListPage->techId !== '' && $jobBoardListPage->techId === $phoneUserId
            ? 'mine'
            : 'all';
    @endphp
    <div class="ark-job-board-phone-filters" data-job-board-phone-filters data-job-board-phone-scope="{{ $phoneScope }}" role="tablist" aria-label="Shop Board quick filters">
        @if ($phoneScope === 'mine')
            <a
                href="{{ route('operations.index', $jobBoardListPage->queryParams(['tech' => '', 'page' => 1, 'view' => 'cards'])) }}"
                class="ark-job-board-phone-filters__tab"
                data-job-board-phone-filter="all"
            >All <span>{{ $jobBoardListPage->query === '' ? $jobBoardListPage->queueTotal : $jobBoardListPage->kanbanFilteredTotal }}</span></a>
        @else
            <button type="button" class="ark-job-board-phone-filters__tab is-active" data-job-board-phone-filter="all" aria-selected="true">
                All <span>{{ $jobBoardListPage->kanbanFilteredTotal }}</span>
            </button>
        @endif
        <a
            href="{{ route('operations.index', $jobBoardListPage->queryParams(['tech' => $phoneUserId, 'page' => 1, 'view' => 'cards'])) }}"
            class="ark-job-board-phone-filters__tab{{ $phoneScope === 'mine' ? ' is-active' : '' }}"
            data-job-board-phone-filter="mine"
        >My jobs <span>{{ $myJobsCount }}</span></a>
        <button type="button" class="ark-job-board-phone-filters__tab" data-job-board-phone-filter="work_in_progress" data-job-board-status-tab="work_in_progress">
            In bay <span>{{ $inBayCount }}</span>
        </button>
        <button type="button" class="ark-job-board-phone-filters__tab" data-job-board-phone-filter="waiting_approval" data-job-board-status-tab="waiting_approval">
            Waiting <span>{{ $waitingCount }}</span>
        </button>
        @foreach ($kanbanColumns as $column)
            @continue(in_array($column->key, ['work_in_progress', 'waiting_approval'], true))
            <button
                type="button"
                class="ark-job-board-phone-filters__tab"
                data-job-board-phone-filter="{{ $column->key }}"
                data-job-board-status-tab="{{ $column->key }}"
            >
                {{ $column->label }} <span data-job-board-status-count="{{ $column->key }}">{{ $column->totalCount }}</span>
            </button>
        @endforeach
    </div>

    <div class="ark-job-board-status-tabs d-md-none" data-job-board-status-tabs role="tablist" aria-label="Shop Board status" hidden>
        @foreach ($kanbanColumns as $column)
            <button
                type="button"
                class="ark-job-board-status-tabs__tab{{ $loop->first ? ' is-active' : '' }}"
                role="tab"
                data-job-board-status-tab="{{ $column->key }}"
                aria-selected="{{ $loop->first ? 'true' : 'false' }}"
            >
                <span>{{ $column->label }}</span>
                <span class="ark-job-board-status-tabs__count" data-job-board-status-count="{{ $column->key }}">{{ $column->totalCount }}</span>
            </button>
        @endforeach
    </div>

    <div class="ark-job-board-kanban-column-select" data-job-board-kanban-mobile-nav>
        <label for="job-board-kanban-column" class="form-label mb-0 small text-secondary">Column</label>
        <select id="job-board-kanban-column" class="form-select form-select-sm" data-job-board-kanban-column-select aria-label="Kanban Column">
            @foreach ($kanbanColumns as $column)
                <option value="{{ $column->key }}">{{ $column->label }} ({{ $column->totalCount }})</option>
            @endforeach
        </select>
    </div>

    <p class="mb-2 text-secondary small" data-job-board-kanban-summary>
        @if (! $hasAnyCards)
            @if ($jobBoardListPage->hasBoardWideFilters())
                No repair orders match these filters.
            @else
                No open repair orders on the shop board.
            @endif
        @else
            {{ $jobBoardListPage->kanbanFilteredTotal }}
            @if ($jobBoardListPage->hasBoardWideFilters())
                matching across columns
            @else
                on the board
            @endif
            · Queue total {{ $jobBoardListPage->queueTotal }}
            @if ($jobBoardListPage->laneKey !== 'all')
                <span class="text-secondary">· List queue “{{ collect($jobBoardListPage->laneTabs)->firstWhere('key', $jobBoardListPage->laneKey)['label'] ?? $jobBoardListPage->laneKey }}” applies only in List view</span>
            @endif
        @endif
        @if ($jobBoardListPage->hasBoardWideFilters())
            <a href="{{ route('operations.index', $jobBoardListPage->queryParams(['q' => '', 'tech' => '', 'page' => 1])) }}" class="btn btn-sm btn-ghost-secondary ms-1" data-job-board-kanban-clear>Clear Filters</a>
        @endif
    </p>

    @if (! $hasAnyCards)
        <x-tabler.empty-state icon="{{ $jobBoardListPage->hasBoardWideFilters() ? 'search' : 'layout-grid' }}" :clear-url="$jobBoardListPage->hasBoardWideFilters() ? route('operations.index') : null">
            @if ($jobBoardListPage->hasBoardWideFilters())
                No repair orders match these filters.
            @else
                No open repair orders on the shop board.
            @endif
        </x-tabler.empty-state>
    @else
        <div class="ark-job-board-kanban-scroller" data-job-board-kanban-scroller tabindex="0" aria-label="Shop Board Kanban Columns">
            <div class="ark-job-board-kanban-track" data-job-board-kanban-track role="list">
                @foreach ($kanbanColumns as $column)
                    @php
                        $laneColor = \App\Ark\Operations\RepairOrders\Status\RepairOrderStatusColor::tablerColorForChipTone(
                            \App\Ark\Operations\RepairOrders\Status\RepairOrderStatusColor::chipTone($column->color),
                        );
                    @endphp
                    <section
                        id="ops-kanban-col-{{ $column->key }}"
                        class="ark-job-board-kanban-column card{{ $loop->first ? ' is-kanban-column-active' : '' }}"
                        data-job-board-kanban-column="{{ $column->key }}"
                        data-lane-key="{{ $column->key }}"
                        data-lane-color="{{ $column->color }}"
                        role="listitem"
                        aria-labelledby="ops-kanban-col-{{ $column->key }}-title"
                    >
                        <div class="card-status-top bg-{{ $laneColor }}" aria-hidden="true"></div>
                        <header class="ark-job-board-kanban-column-head card-header">
                            <a
                                href="{{ $column->focusUrl ?? $jobBoardListPage->focusUrl($column->key) }}"
                                class="ark-job-board-kanban-column-focus text-reset text-decoration-none"
                                data-job-board-kanban-focus="{{ $column->key }}"
                                aria-label="Focus {{ $column->label }} — {{ $column->totalCount }} repair {{ $column->totalCount === 1 ? 'order' : 'orders' }}"
                            >
                                <h2 class="card-title mb-0" id="ops-kanban-col-{{ $column->key }}-title">
                                    <span class="ark-job-board-phone-group__dot bg-{{ $laneColor }}" aria-hidden="true"></span>
                                    {{ $column->label }}
                                    <span
                                        class="badge bg-secondary-lt text-secondary ms-1"
                                        data-job-board-kanban-count="{{ $column->key }}"
                                        title="Matching repair orders in this column"
                                    >{{ $column->totalCount }}</span>
                                </h2>
                            </a>
                            <button
                                type="button"
                                class="ark-job-board-phone-group__toggle"
                                data-job-board-phone-collapse="{{ $column->key }}"
                                aria-expanded="true"
                                aria-controls="ops-kanban-col-{{ $column->key }}"
                            >Collapse {{ $column->label }}</button>
                        </header>
                        <div class="ark-job-board-kanban-column-body card-body" data-job-board-kanban-column-body>
                            @forelse ($column->rows as $row)
                                @include('operations.workboard.partials.home-board-card', ['row' => $row])
                            @empty
                                <p class="text-secondary small mb-0 py-3 text-center" data-job-board-kanban-empty>
                                    No repair orders
                                </p>
                            @endforelse
                            @if (count($column->rows) > 1)
                                <button
                                    type="button"
                                    class="ark-job-board-phone-more"
                                    data-job-board-phone-more="{{ $column->key }}"
                                >View {{ count($column->rows) - 1 }} more</button>
                            @endif
                        </div>
                        @if ($column->hiddenCount > 0 && $column->focusUrl)
                            <div class="card-footer">
                                <a
                                    href="{{ $column->focusUrl }}"
                                    class="btn btn-ghost-secondary w-100"
                                    data-job-board-kanban-more="{{ $column->key }}"
                                >+{{ $column->hiddenCount }} More — Focus Column</a>
                            </div>
                        @endif
                    </section>
                @endforeach
            </div>
        </div>
    @endif
</div>
