@php
    $jobUrl = route('operations.repair-orders.jobs.show', [$repairOrder, $concern]);
    $completeView = request()->boolean('complete');
    $laborLines = $lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor);
    $partLines = $lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part);
    $noteLines = $lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Note);
    $progressLabel = $concern->productionStatus()->label();
    $linkedFinding = $recordedFindings->first();
@endphp
<div class="ark-ro-job-focus" data-job-focus>
    @if ($completeView)
        <div class="ark-ro-job-focus__identity">
            <a href="{{ $jobUrl }}" class="ark-ro-job-focus__back">{{ $concern->summary }}</a>
            <span>RO #{{ $repairOrder->repair_order_id }}</span>
        </div>
        <h2 class="ark-ro-job-focus__title">Complete job</h2>
        <p class="ark-ro-job-focus__meta">
            <strong>{{ $concern->summary }}</strong>
            <span class="badge bg-azure-lt">{{ $progressLabel }}</span>
        </p>
        <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
        <p class="text-secondary" data-job-complete-visit>
            {{ $repairOrder->assignedTechnician?->name ?: 'Unassigned' }}
            · {{ $repairOrder->shopBoardBayLabel() ?: 'Bay not recorded' }}
        </p>

        @php
            $completeRecommendations = $recommendationWorkspace['recommendations'] ?? collect();
            $presentedRecommendation = $completeRecommendations->first(fn ($row) => ! empty($row['was_presented']));
        @endphp
        @if ($presentedRecommendation)
            <div class="alert alert-success" data-job-complete-sent>
                Recommendation sent to {{ $repairOrder->serviceAdvisorName() ?: 'the advisor' }}
            </div>
        @elseif ($completeRecommendations->isNotEmpty())
            <div class="alert alert-info" data-job-complete-unsent>
                Recommendation not sent yet.
            </div>
        @endif

        <section class="card mb-2" data-job-complete-work>
            <div class="card-header">
                <h3 class="card-title">Work performed</h3>
            </div>
            <div class="card-body">
                <p class="mb-0">{{ filled($concern->verified_findings) ? $concern->verified_findings : $concern->summary }}</p>
            </div>
        </section>

        <section class="card mb-2" data-job-complete-photos>
            <div class="card-header">
                <h3 class="card-title">After-repair photos</h3>
                <div class="card-actions">{{ $recordedFindings->filter(fn ($finding) => filled($finding['first_photo_url'] ?? null))->count() }}</div>
            </div>
            <div class="card-body">
                <div class="ark-ro-job-focus__photos">
                    @if ($recordedFindings->contains(fn ($finding) => filled($finding['first_photo_url'] ?? null)))
                        @foreach ($recordedFindings as $finding)
                            @if (filled($finding['first_photo_url'] ?? null))
                                <img src="{{ $finding['first_photo_url'] }}" alt="{{ $finding['label'] }}" width="96" height="72">
                            @endif
                        @endforeach
                    @else
                        <p class="text-secondary mb-0">No recorded inspection photos yet.</p>
                    @endif
                    <a href="{{ route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}" class="ark-ro-job-focus__add-photo">Add photo</a>
                </div>
            </div>
        </section>

        <section class="card mb-2" data-job-complete-verification>
            <div class="card-header">
                <h3 class="card-title">Verification</h3>
            </div>
            <div class="list-group list-group-flush">
                <div class="list-group-item" data-job-complete-torque>Wheel torque not recorded</div>
                <div class="list-group-item" data-job-complete-pedal>Brake pedal not recorded</div>
                <div class="list-group-item" data-job-complete-road-test>Road test not recorded</div>
                <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern]) }}" data-job-complete-recommendation>Add recommendation</a>
            </div>
        </section>

        @if ($completeRecommendations->isNotEmpty())
            <section class="card mb-2" data-job-complete-review-status>
                <div class="card-header">
                    <h3 class="card-title">Recommendations</h3>
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($completeRecommendations as $completeRecommendation)
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.recommendations.review', [$repairOrder, $completeRecommendation['id'], 'concern_id' => $concern->id]) }}">
                            <div class="fw-medium">{{ $completeRecommendation['title'] }}</div>
                            <div class="small text-secondary">
                                {{ $completeRecommendation['was_presented'] ? 'Advisor review' : 'Not sent yet' }}
                                @if (filled($completeRecommendation['follow_up_owner_name'] ?? null))
                                    · Assigned to {{ $completeRecommendation['follow_up_owner_name'] }}
                                @endif
                            </div>
                        </a>
                    @endforeach
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern]) }}" data-job-complete-add-another>Add another</a>
                </div>
            </section>
        @endif

        <div class="ark-ro-job-focus__complete-footer" data-job-complete-footer>
            <p class="text-secondary mb-2">RO #{{ $repairOrder->repair_order_id }} will stay open.</p>
            @if (! $repairOrder->isTerminal() && (auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value) || auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::ProductionAccess->value)) && $concern->productionStatus() !== \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed)
                <form method="post" action="{{ route('operations.repair-orders.concerns.production-status', [$repairOrder, $concern]) }}" class="ark-ro-job-focus__complete" data-job-complete-confirm>
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                    <input type="hidden" name="return_to" value="job">
                    <button type="submit" name="production_status" value="completed" class="btn btn-primary">Confirm completion</button>
                    <a href="{{ $jobUrl }}" class="btn">Cancel</a>
                </form>
            @endif
        </div>
    @else
        <div class="ark-ro-job-focus__identity">
            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="ark-ro-job-focus__back">RO #{{ $repairOrder->repair_order_id }}</a>
        </div>
        <div class="ark-ro-job-focus__heading">
            <h2 class="ark-ro-job-focus__title">{{ $concern->summary }}</h2>
            <span class="badge bg-secondary-lt">{{ $statusLabel }}</span>
        </div>
        <p class="ark-ro-job-focus__meta">
            {{ $repairOrder->customer?->name }}
            @if ($vehicleLabel !== '')
                · {{ $vehicleLabel }}
            @endif
        </p>
        <p class="text-secondary">
            {{ $progressLabel }}
            · {{ $repairOrder->assignedTechnician?->name ?: 'Unassigned' }}
        </p>
        @php
            $phoneJobBay = $repairOrder->shopBoardBayLabel();
            $phoneJobDue = $repairOrder->operationalCommitments()->open()->orderBy('due_at')->orderBy('id')->first();
            $phoneJobDueLabel = $phoneJobDue?->due_at
                ? 'Due '.$phoneJobDue->due_at->timezone(config('app.display_timezone'))->format('g:i A')
                : 'Due not recorded';
        @endphp
        <p class="text-secondary" data-job-phone-visit>
            {{ $phoneJobBay ?: 'Bay not recorded' }}
            · {{ $phoneJobDueLabel }}
        </p>

        <section class="card mb-3" data-job-phone-details>
            <div class="card-header">
                <h3 class="card-title">Job details</h3>
                @if ($canEdit && ! $editing)
                    <div class="card-actions">
                        <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]) }}" class="btn btn-sm">Edit</a>
                    </div>
                @endif
            </div>
            <div class="card-body">
                <p class="mb-2">{{ filled($concern->customer_states) ? $concern->customer_states : $concern->summary }}</p>
                @if ($canUseTimeClock)
                    <a href="{{ route('operations.time-clock.index') }}" class="btn btn-sm">Time Clock</a>
                @endif
            </div>
        </section>

        <section class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Labor</h3>
                @if ($canSeeFinancials)
                    <div class="card-actions fw-bold">{{ $money($laborCents) }}</div>
                @endif
            </div>
            <div class="list-group list-group-flush">
                @forelse ($laborLines as $line)
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between gap-3">
                            <div>
                                <div>{{ $line->description }}</div>
                                <div class="small text-secondary">
                                    {{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }} hrs
                                    @if ($canSeeFinancials)
                                        × {{ $money((int) $line->unit_price_cents) }}/hr
                                    @endif
                                </div>
                            </div>
                            @if ($canSeeFinancials)
                                <div>{{ $money((int) $line->total_cents) }}</div>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="list-group-item text-secondary">No labor lines on this job.</div>
                @endforelse
            </div>
        </section>

        <section class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Parts</h3>
                @if ($canSeeFinancials)
                    <div class="card-actions fw-bold">{{ $money($partsCents) }}</div>
                @endif
            </div>
            <div class="list-group list-group-flush">
                @forelse ($partLines as $line)
                    <div class="list-group-item d-flex justify-content-between gap-3">
                        <div>
                            <div>{{ $line->description }}</div>
                            <div class="small text-secondary">
                                {{ rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.') }}
                                @if ($canSeeFinancials)
                                    × {{ $money((int) $line->unit_price_cents) }}
                                @endif
                            </div>
                        </div>
                        @if ($canSeeFinancials)
                            <div>{{ $money((int) $line->total_cents) }}</div>
                        @endif
                    </div>
                @empty
                    <div class="list-group-item text-secondary">No part lines on this job.</div>
                @endforelse
                @if ($canSeeFinancials)
                    <div class="list-group-item d-flex justify-content-between fw-bold">
                        <span>Approved subtotal</span>
                        <span>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span>
                    </div>
                @endif
            </div>
        </section>

        <section class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">Linked inspection</h3>
            </div>
            <a class="card-body d-flex gap-3 align-items-start text-reset text-decoration-none" href="{{ route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}">
                @if (filled($linkedFinding['first_photo_url'] ?? null))
                    <img src="{{ $linkedFinding['first_photo_url'] }}" alt="{{ $linkedFinding['label'] }}" width="72" height="72" style="object-fit: cover;" class="rounded">
                @endif
                <div>
                    @if ($linkedFinding)
                        <div class="fw-medium">{{ $linkedFinding['label'] }}@if (filled($linkedFinding['measurement'])) · {{ $linkedFinding['measurement'] }}@endif</div>
                        <div class="small text-secondary">
                            {{ $linkedFinding['photo_count'] ?? 0 }} {{ ($linkedFinding['photo_count'] ?? 0) === 1 ? 'photo' : 'photos' }}
                            @if (! empty($linkedFinding['has_video']))
                                · video
                            @endif
                        </div>
                    @else
                        <div class="text-secondary">No recorded findings yet.</div>
                    @endif
                </div>
            </a>
        </section>

        <section class="card mb-3" data-job-phone-notes>
            <div class="card-header">
                <h3 class="card-title">Technician notes</h3>
                @if ($canEdit)
                    <div class="card-actions">
                        <a href="{{ $jobUrl }}#job-note-description" class="btn btn-sm">Add note</a>
                    </div>
                @endif
            </div>
            <div class="list-group list-group-flush">
                @forelse ($noteLines as $line)
                    <div class="list-group-item">{{ $line->description }}</div>
                @empty
                    <div class="list-group-item text-secondary">No technician notes on this job.</div>
                @endforelse
            </div>
        </section>

        <button type="button" class="btn w-100 mt-2 mb-2" data-job-more-toggle aria-expanded="false">More job actions</button>
    @endif
</div>
