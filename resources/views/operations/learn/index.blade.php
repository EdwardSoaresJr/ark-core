@php
    use App\Ark\Operations\Learn\LearnArkCurriculum;
    use App\Ark\Operations\Learn\LearnArticleKey;
    use App\Ark\Runtime\Authorization\ArkCapability;
    use App\Support\Branding\Branding;

    $learnName = Branding::learnName();
    $pageTitle = $article['title'] ?? $learnName;
@endphp

<x-operations.app :title="$pageTitle" ui="tabler">
    <x-tabler.page
        layout="fluid"
        :title="$pageTitle"
        :pretitle="$learnName"
        actions-label="ARKademy Actions"
    >
        <x-slot:actions>
            @can(ArkCapability::StaffManage->value)
                <x-tabler.page-action :href="route('operations.learn.team-progress')" icon="users" label="Team Progress" />
            @endcan
            <x-tabler.page-action :href="route('operations.learn.print')" icon="printer" label="Print Guides" />
        </x-slot:actions>

        @if (session('learn_gate'))
            <div class="alert alert-info" role="status">
                <div class="fw-semibold">Complete required guides before using the workboard</div>
                <div>
                    @if (! empty(session('learn_gate.next_title')))
                        Next up: <strong>{{ session('learn_gate.next_title') }}</strong>.
                    @endif
                    {{ session('learn_gate.summary.completed') }} of {{ session('learn_gate.summary.required') }} required guides finished.
                </div>
                @if ($canSnoozeTraining ?? false)
                    <form method="POST" action="{{ route('operations.learn.progress.snooze') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary">
                            Snooze {{ $snoozeHours }}H - Back to Workboard
                        </button>
                    </form>
                @elseif (($trainingSummary['required'] ?? 0) > ($trainingSummary['completed'] ?? 0))
                    <p class="mb-0 mt-2">Read at least one section to snooze again.</p>
                @endif
            </div>
        @endif

        @if (session('learn_snooze_blocked'))
            <div class="alert alert-warning" role="status">{{ session('learn_snooze_blocked') }}</div>
        @endif

        @if (session('learn_gate_control'))
            <div class="alert alert-info" role="status">{{ session('learn_gate_control') }}</div>
        @endif

        <p class="text-secondary mb-3" data-learn-guidance>{{ $article['summary'] ?? 'Role-based training for how this shop uses ARK. Progress is tracked; workboard access is not blocked by a shop-wide gate.' }}</p>

        <div class="row g-3" data-learn-layout>
            <div class="col-lg-8 {{ $article !== null ? 'order-1' : 'order-2 order-lg-1' }}">
                <article
                    class="card"
                    data-learn-article
                    @if ($article !== null && ($articleProgress['required'] ?? false) && ! ($articleProgress['completed'] ?? false))
                        x-data="arkLearnProgress({
                            articleKey: @js($articleProgress['article_key']),
                            minActiveSeconds: @js($articleProgress['min_active_seconds']),
                            checkpointMinActiveSeconds: @js($articleProgress['checkpoint_min_active_seconds']),
                            idleSeconds: @js($articleProgress['idle_seconds']),
                            completed: @js($articleProgress['completed']),
                            activeSeconds: @js($articleProgress['active_seconds']),
                            reachedCheckpointKeys: @js(collect($articleProgress['checkpoints'] ?? [])->pluck('key')->values()->all()),
                            heartbeatUrl: @js(route('operations.learn.progress.heartbeat')),
                            checkpointUrl: @js(route('operations.learn.progress.checkpoint')),
                            completeUrl: @js(route('operations.learn.progress.complete')),
                            resumeUrl: @js(route('operations.index')),
                        })"
                        x-init="init()"
                    @endif
                >
                    @if ($article === null)
                        <div class="card-body">
                            <h2 class="card-title">Pick a Guide</h2>
                            <p class="mb-0 text-secondary">Select a topic from the guide list. Owners, advisors, technicians, and admins each have their own section.</p>
                        </div>
                    @else
                        <div class="card-header">
                            <div>
                                <div class="subheader">{{ $article['section']->label }}</div>
                                <h2 class="card-title">{{ $article['title'] }}</h2>
                                <div class="card-subtitle">{{ $article['summary'] }}</div>
                            </div>
                        </div>
                        <div class="card-body">
                            @if ($canManageLearnMedia ?? false)
                                @include('operations.learn.partials.media-manager', [
                                    'role' => $article['section']->key,
                                    'article' => $article,
                                    'articleMedia' => $articleMedia ?? collect(),
                                ])
                            @endif

                            @include($article['view'])
                        </div>

                        @if ($articleProgress !== null && ($articleProgress['required'] ?? false))
                            <div class="card-footer">
                                @if ($articleProgress['completed'] ?? false)
                                    <p class="mb-0 text-success">Guide complete. You can return to the workboard anytime.</p>
                                @else
                                    <div>
                                        @if ($articleProgress['content_stale'] ?? false)
                                            <p class="text-warning">This guide was updated. Re-read each section to complete again.</p>
                                        @endif
                                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                                            <div>
                                                <div class="fw-semibold">Required Guide - Read Each Section</div>
                                                <div class="small text-secondary">Active time only. Idle tabs stop the clock. Sections unlock in order.</div>
                                            </div>
                                        </div>

                                        <ul class="list-unstyled mb-3">
                                            <template x-for="heading in headings" :key="heading.key">
                                                <li class="d-flex align-items-start gap-2 mb-1">
                                                    <span aria-hidden="true" x-text="heading.reached ? '✓' : '○'"></span>
                                                    <span x-text="heading.label"></span>
                                                </li>
                                            </template>
                                        </ul>

                                        <div class="d-flex flex-wrap gap-3 small mb-2">
                                            <span>Active reading: <strong style="font-variant-numeric: tabular-nums" x-text="activeSeconds"></strong>s</span>
                                            <span x-show="remainingActiveSeconds() > 0">
                                                Need <strong style="font-variant-numeric: tabular-nums" x-text="remainingActiveSeconds()"></strong>s more active time
                                            </span>
                                        </div>

                                        <p class="small mb-2" x-show="statusMessage" x-text="statusMessage"></p>
                                        <p class="small text-danger mb-2" x-show="errorMessage" x-text="errorMessage"></p>

                                        <div class="btn-list">
                                            <button
                                                type="button"
                                                class="btn btn-primary"
                                                :disabled="! canComplete()"
                                                @click="completeArticle()"
                                            >
                                                <span x-show="! completing">Mark Guide Complete</span>
                                                <span x-show="completing">Saving…</span>
                                            </button>

                                            @if ($canSnoozeTraining ?? false)
                                                <form method="POST" action="{{ route('operations.learn.progress.snooze') }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline-secondary">
                                                        Snooze {{ $snoozeHours }}H - Workboard
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endif
                    @endif
                </article>
            </div>

            <div class="col-lg-4 {{ $article !== null ? 'order-2' : 'order-1 order-lg-2' }}">
                <nav aria-label="{{ $learnName }} guides" class="card mb-3" data-learn-nav>
                    <div class="card-header">
                        <h2 class="card-title">Training Guides</h2>
                    </div>
                    <div class="list-group list-group-flush">
                        @forelse ($visibleSections as $visibleSection)
                            @php
                                $roleArticles = $articlesByRole[$visibleSection->key] ?? [];
                            @endphp
                            @if ($roleArticles !== [])
                                <div class="list-group-item bg-transparent">
                                    <div class="subheader">{{ $visibleSection->label }}</div>
                                </div>
                                @foreach ($roleArticles as $navArticle)
                                    @php
                                        $navArticleKey = LearnArticleKey::make($visibleSection->key, $navArticle['slug']);
                                        $navRequired = LearnArkCurriculum::isRequired($navArticleKey);
                                        $navCompleted = in_array($navArticleKey, $completedArticleKeys, true);
                                        $navStale = in_array($navArticleKey, $staleArticleKeys ?? [], true);
                                        $navActive = $article !== null
                                            && $article['section']->key === $visibleSection->key
                                            && $article['slug'] === $navArticle['slug'];
                                    @endphp
                                    <a
                                        href="{{ route('operations.learn.show', ['role' => $visibleSection->key, 'article' => $navArticle['slug']]) }}"
                                        @class(['list-group-item list-group-item-action', 'active' => $navActive])
                                        @if ($navActive) aria-current="page" @endif
                                    >
                                        <div class="d-flex justify-content-between gap-2">
                                            <span>{{ $navArticle['title'] }}</span>
                                            @if ($navRequired)
                                                <span @class([
                                                    'badge',
                                                    'bg-green-lt' => $navCompleted,
                                                    'bg-yellow-lt' => $navStale,
                                                    'bg-azure-lt' => ! $navCompleted && ! $navStale,
                                                ])>{{ $navStale ? 'Updated' : ($navCompleted ? 'Done' : 'Required') }}</span>
                                            @endif
                                        </div>
                                        <div class="small {{ $navActive ? '' : 'text-secondary' }}">{{ $navArticle['summary'] }}</div>
                                    </a>
                                @endforeach
                            @endif
                        @empty
                            <div class="list-group-item text-secondary">No training guides are assigned to your account yet. Ask a manager to confirm your staff role.</div>
                        @endforelse
                    </div>
                </nav>

                @if (($trainingSummary['required'] ?? 0) > 0)
                    <div class="card mb-3" data-learn-progress>
                        <div class="card-body">
                            <div class="d-flex justify-content-between small mb-2">
                                <span>Track Progress</span>
                                <span style="font-variant-numeric: tabular-nums">{{ $trainingSummary['completed'] }}/{{ $trainingSummary['required'] }}</span>
                            </div>
                            <div class="progress" role="progressbar" aria-valuenow="{{ $trainingSummary['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="progress-bar" style="width: {{ $trainingSummary['percent'] }}%"></div>
                            </div>
                            @if (($trainingSummary['stale'] ?? 0) > 0)
                                <p class="small text-warning mb-0 mt-2">{{ $trainingSummary['stale'] }} guide(s) updated - re-read required.</p>
                            @endif
                        </div>
                    </div>
                @endif

                @can(ArkCapability::StaffManage->value)
                    @if (($nextWaveArticles ?? collect())->isNotEmpty())
                        <div class="card" data-learn-next-wave>
                            <div class="card-header">
                                <div>
                                    <h2 class="card-title">Next Required Wave</h2>
                                    <div class="card-subtitle">Promote these optional guides when the floor is ready for the next training gate.</div>
                                </div>
                            </div>
                            <div class="list-group list-group-flush">
                                @foreach ($nextWaveArticles as $nextArticle)
                                    <a
                                        href="{{ route('operations.learn.show', ['role' => $nextArticle['role'], 'article' => $nextArticle['slug']]) }}"
                                        class="list-group-item list-group-item-action d-flex justify-content-between gap-2"
                                    >
                                        <span>{{ $nextArticle['title'] }}</span>
                                        <span class="text-secondary">{{ $nextArticle['section_label'] }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endcan
            </div>
        </div>
    </x-tabler.page>
</x-operations.app>
