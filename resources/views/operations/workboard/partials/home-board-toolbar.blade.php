@php
    /** @var \App\Ark\Operations\Workboard\JobBoardListPage $jobBoardListPage */
    /** @var string $jobBoardLayoutMode */
    $listActive = $jobBoardLayoutMode === \App\Ark\Operations\Workboard\JobBoardLayout::List->value;
    $cardsActive = $jobBoardLayoutMode === \App\Ark\Operations\Workboard\JobBoardLayout::Cards->value;
@endphp

<form
    method="get"
    action="{{ route('operations.index') }}"
    class="row g-2 align-items-end ark-job-board-toolbar"
    aria-label="Shop Board Filters"
    role="search"
    data-job-board-filters
    data-job-board-list-search
>
    @if ($jobBoardListPage->laneKey !== 'all')
        <input type="hidden" name="lane" value="{{ $jobBoardListPage->laneKey }}">
    @endif
    @if ($jobBoardListPage->isFocused())
        <input type="hidden" name="focus" value="{{ $jobBoardListPage->focusKey }}">
        @if ($jobBoardListPage->focusLimit > \App\Ark\Operations\Workboard\JobBoardListPage::FOCUS_BATCH_SIZE)
            <input type="hidden" name="focus_limit" value="{{ $jobBoardListPage->focusLimit }}">
        @endif
    @endif
    @if ($jobBoardListPage->sortKey !== 'updated')
        <input type="hidden" name="sort" value="{{ $jobBoardListPage->sortKey }}">
    @endif
    @if ($jobBoardListPage->sortDir !== 'desc')
        <input type="hidden" name="dir" value="{{ $jobBoardListPage->sortDir }}">
    @endif

    <div class="col-12 col-lg">
        <label class="form-label visually-hidden" for="job-board-search">Search Shop Board</label>
        <div class="input-icon">
            <span class="input-icon-addon" aria-hidden="true">
                <x-tabler.icon name="search" />
            </span>
            <input
                id="job-board-search"
                type="search"
                name="q"
                value="{{ $jobBoardListPage->query }}"
                class="form-control"
                placeholder="Search RO #, customer, vehicle, concern"
                aria-label="Search Shop Board"
                autocomplete="off"
                spellcheck="false"
            >
        </div>
    </div>

    <button
        type="button"
        class="btn btn-outline-secondary ark-job-board-filter-toggle{{ $jobBoardListPage->hasBoardWideFilters() ? ' is-filtered' : '' }}"
        data-job-board-filter-toggle
        aria-expanded="false"
        aria-controls="job-board-filter-drawer"
    >
        <x-tabler.icon name="adjustments-horizontal" />
        Filters
    </button>

    <div id="job-board-filter-drawer" class="ark-job-board-filter-drawer" data-job-board-filter-drawer>
        <div class="ark-job-board-filter-drawer__head">
            <strong>Filters</strong>
            <button type="button" class="btn btn-ghost-secondary btn-sm" data-job-board-filter-close>Close</button>
        </div>
        <div class="col-12 col-sm-6 col-md-4 col-lg-auto ark-job-board-toolbar-tech">
            <label class="form-label ark-job-board-filter-drawer__label" for="job-board-tech">Employee</label>
            <select
                id="job-board-tech"
                name="tech"
                class="form-select"
                aria-label="Employee"
                data-job-board-tech-select
            >
                <option value="">All Employees</option>
                @foreach ($homeBoardTechnicians as $technician)
                    <option value="{{ $technician->id }}" @selected((string) $jobBoardListPage->techId === (string) $technician->id)>{{ $technician->name }}</option>
                @endforeach
            </select>
        </div>

        <div class="col-auto ark-job-board-toolbar-search-btn">
            <button type="submit" class="btn btn-outline-secondary" data-job-board-filter-apply>Search</button>
        </div>

        @if ($jobBoardListPage->hasFilters() || $jobBoardListPage->hasBoardWideFilters())
            <a href="{{ route('operations.index') }}" class="btn btn-ghost-secondary" data-job-board-filter-clear>Clear Filters</a>
        @endif
    </div>

    <div class="col-auto ark-job-board-toolbar-layout">
        <div class="d-flex flex-column align-items-stretch gap-1">
            <div
                class="nav nav-segmented justify-content-stretch ark-job-board-layout-toggle"
                role="group"
                aria-label="Shop Board Layout"
                data-job-board-layout-toggle
            >
                <button
                    type="button"
                    class="nav-link flex-fill{{ $listActive ? ' active' : '' }}"
                    data-job-board-layout-option="list"
                    aria-pressed="{{ $listActive ? 'true' : 'false' }}"
                    @if ($listActive) aria-current="true" @endif
                >List</button>
                <button
                    type="button"
                    class="nav-link flex-fill{{ $cardsActive ? ' active' : '' }}"
                    data-job-board-layout-option="cards"
                    aria-pressed="{{ $cardsActive ? 'true' : 'false' }}"
                    @if ($cardsActive) aria-current="true" @endif
                >Cards</button>
            </div>
            <div
                class="small text-danger d-none"
                role="status"
                aria-live="polite"
                data-job-board-layout-status
            ></div>
        </div>
    </div>

    @can('repair_orders.manage')
        <div class="col-auto ark-job-board-toolbar-checkin ms-auto">
            <a href="{{ route('operations.intake.create') }}" class="btn btn-primary w-100 w-sm-auto" data-ark-workspace="off">
                <x-tabler.icon name="plus" />
                Check In
            </a>
        </div>
    @endcan
</form>
