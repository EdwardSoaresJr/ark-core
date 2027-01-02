@php
    $jobUrl = route('operations.repair-orders.jobs.show', [$repairOrder, $concern]);
    $completeView = request()->boolean('complete');
    $laborLines = $lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor);
    $partLines = $lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part);
    $noteLines = $lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Note);
    $progressLabel = $concern->productionStatus()->label();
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
        @php
            $phoneJobBay = $repairOrder->shopBoardBayLabel();
            $phoneJobDue = $repairOrder->operationalCommitments()->open()->orderBy('due_at')->orderBy('id')->first();
            $phoneJobDueLabel = $phoneJobDue?->due_at
                ? 'Due '.$phoneJobDue->due_at->timezone(config('app.display_timezone'))->format('g:i A')
                : 'Due not recorded';
            $phoneJobStatus = $concern->productionStatus();
            $phoneJobApproved = $concern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved;
            $phoneJobVehicle = collect([$vehicleLabel, $repairOrder->vehicle?->trim])->filter()->implode(' ');
            $phoneJobDescription = collect([$concern->recommendation, $concern->customer_states, $concern->verified_findings])->first(fn ($text) => filled($text)) ?? $concern->summary;
            $phoneJobInspection = route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]);
            $phoneJobQuantity = fn ($line): string => rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.');
            $phoneJobExtra = $lines->reject(fn ($line) => in_array($line->type, [\App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor, \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part, \App\Ark\Operations\RepairOrders\RepairOrderLineType::Note], true));
            $phoneJobIncludes = collect([(int) $lines->sum('shop_fee_cents') !== 0 ? 'fees' : null, (int) $lines->sum('tax_cents') !== 0 ? 'tax' : null])->filter()->implode(' and ');
            $phoneJobGroups = [
                ['Labor', 'clock', $laborLines, $laborCents, 'hrs', '/hr', 'No labor lines on this job.'],
                ['Parts', 'package', $partLines, $partsCents, '', '', 'No part lines on this job.'],
            ];
            if ($phoneJobExtra->isNotEmpty()) {
                $phoneJobGroups[] = ['Other lines', 'receipt', $phoneJobExtra, (int) $phoneJobExtra->sum('total_cents'), '', '', ''];
            }
            $phoneJobClock = $jobClock['seconds'] ?? null;
        @endphp
        <x-tabler.heading
            :title="$concern->summary"
            :level="2"
            :back-url="route('operations.repair-orders.show', $repairOrder)"
            :back-label="'RO #'.$repairOrder->repair_order_id"
            :context="\App\Ark\Operations\Settings\ShopSettings::current()->displayName()"
            :support="collect([$repairOrder->customer?->name, $phoneJobVehicle])->filter()->implode(' · ')"
        >
            <x-slot:badge>
                <x-tabler.badge :tone="$concern->disposition?->tone() ?? 'neutral'" :icon="$concern->disposition?->tablerIcon()">{{ $statusLabel }}</x-tabler.badge>
            </x-slot:badge>
            <x-slot:actions>
                <x-tabler.menu label="Job actions" data-job-phone-menu>
                    @if ($canEdit && ! $editing)
                        <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]) }}"><x-tabler.icon name="pencil" />Edit job</a>
                    @endif
                    @unless ($repairOrder->isTerminal())
                        <a href="{{ route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern]) }}"><x-tabler.icon name="plus" />Add recommendation</a>
                    @endunless
                    @if ($phoneJobApproved)
                        <a href="{{ route('operations.repair-orders.jobs.approved', [$repairOrder, $concern]) }}"><x-tabler.icon name="circle-check" />Work approved</a>
                    @endif
                    <a href="{{ $phoneJobInspection }}"><x-tabler.icon name="clipboard-check" />Inspection</a>
                    <button type="button" data-job-more-open><x-tabler.icon name="list" />More job actions</button>
                    <hr>
                    <a href="{{ \App\Ark\Operations\Workboard\ShopBoardReturn::url() }}"><x-tabler.icon name="layout-grid" />Shop Board</a>
                </x-tabler.menu>
            </x-slot:actions>
            <ul class="ark-facts" data-job-phone-visit>
                <li><x-tabler.icon name="map-pin" />{{ $phoneJobBay ?: 'Bay not recorded' }}</li>
                <li><x-tabler.icon name="user" />{{ $repairOrder->assignedTechnician?->name ?: 'Unassigned' }}</li>
                <li><x-tabler.icon name="clock" />{{ $phoneJobDueLabel }}</li>
            </ul>
        </x-tabler.heading>

        <div class="ark-panels">
            <x-tabler.panel title="Job details" icon="tool" accent :level="3" class="ark-panel--open" data-job-phone-details>
                @if ($canEdit && ! $editing)
                    <x-slot:aside>
                        <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]) }}" class="ark-more-link">Edit</a>
                    </x-slot:aside>
                @endif
                <div class="ark-panel__body"><div class="ark-panel__text">{{ $phoneJobDescription }}</div></div>
                <{{ $jobClock ? 'a' : 'div' }} @if ($jobClock) href="{{ $jobClock['url'] }}" @endif class="ark-strip" data-job-phone-progress>
                    <x-tabler.icon name="clock" />
                    <x-tabler.badge :tone="$phoneJobStatus->tone()">{{ $phoneJobStatus->workStatusLabel() }}</x-tabler.badge>
                    @if ($jobClock)
                        <span class="ark-strip__end">
                            @if ($phoneJobClock !== null)
                                <strong class="ark-strip__clock" data-job-clock="{{ $phoneJobClock }}">{{ sprintf('%02d:%02d:%02d', intdiv($phoneJobClock, 3600), intdiv($phoneJobClock % 3600, 60), $phoneJobClock % 60) }}</strong>
                                <span>{{ $jobClock['label'] }}</span>
                            @else
                                <strong>Time clock</strong>
                                <span>{{ $jobClock['label'] }}</span>
                            @endif
                        </span>
                        <x-tabler.icon name="chevron-right" class="ark-strip__chevron" />
                    @endif
                </{{ $jobClock ? 'a' : 'div' }}>
            </x-tabler.panel>

            <x-tabler.panel aria-label="Labor and parts" data-job-phone-lines>
                @foreach ($phoneJobGroups as [$groupTitle, $groupIcon, $groupLines, $groupCents, $groupUnit, $groupRate, $groupEmpty])
                    <div class="ark-panel__group">
                        <div class="ark-panel__head">
                            <h3 class="ark-panel__title"><x-tabler.icon :name="$groupIcon" /><span>{{ $groupTitle }}</span></h3>
                            @if ($canSeeFinancials)
                                <div class="ark-panel__aside">{{ $money($groupCents) }}</div>
                            @endif
                        </div>
                        @if ($groupLines->isEmpty())
                            <div class="ark-panel__empty">{{ $groupEmpty }}</div>
                        @else
                            <div class="ark-lines ark-lines--flush">
                                @foreach ($groupLines as $line)
                                    <div>
                                        <div>
                                            <strong>{{ $line->description }}</strong>
                                            <small>{{ trim($phoneJobQuantity($line).' '.($groupUnit === 'hrs' && (float) $line->quantity == 1.0 ? 'hr' : $groupUnit)) }}@if ($canSeeFinancials) × {{ $money((int) $line->unit_price_cents) }}{{ $groupRate }}@endif</small>
                                        </div>
                                        @if ($canSeeFinancials)
                                            <span class="ark-amount">{{ $money((int) $line->total_cents) }}</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
                @if ($canSeeFinancials)
                    <x-slot:total>
                        <span>Job total @if ($phoneJobIncludes !== '')<small class="ark-panel__total-includes">Includes {{ $phoneJobIncludes }}</small>@endif</span>
                        <span>{{ $money($jobSubtotalCents) }}</span>
                    </x-slot:total>
                @endif
            </x-tabler.panel>

            <x-tabler.panel title="Linked inspection" icon="clipboard-check" :level="3" data-job-phone-inspection>
                @if ($jobFindings->count() > 2)
                    <x-slot:aside>
                        <a href="{{ $phoneJobInspection }}" class="ark-more-link">View all<x-tabler.icon name="chevron-right" /></a>
                    </x-slot:aside>
                @endif
                @forelse ($jobFindings->take(2) as $finding)
                    <x-tabler.row
                        :href="route('operations.repair-orders.jobs.findings.show', [$repairOrder, $concern, $finding['id']])"
                        :image="$finding['first_photo_url']"
                        :icon="$finding['has_video'] ? 'video' : 'clipboard-check'"
                        :tone="$finding['tone']"
                        :dot="$finding['tone']"
                        :title="collect([$finding['label'], $finding['measurement']])->filter()->implode(' · ')"
                        :detail="$finding['media'] ?: ($finding['state'] ?? $finding['category'])"
                    />
                @empty
                    <x-tabler.row :href="$phoneJobInspection" icon="clipboard-check" title="No findings yet" detail="Open the inspection" />
                @endforelse
            </x-tabler.panel>

            <x-tabler.panel title="Technician notes" icon="notes" :level="3" data-job-phone-notes>
                @if ($canEdit)
                    <x-slot:aside>
                        <button type="button" class="btn ark-btn-outline ark-btn-compact" data-job-dictate hidden><x-tabler.icon name="microphone" /><span>Dictate</span></button>
                        <a href="{{ $jobUrl }}#job-note-description" class="btn btn-icon ark-btn-outline ark-btn-compact" data-job-note-open aria-label="Add note" title="Add note"><x-tabler.icon name="plus" /></a>
                    </x-slot:aside>
                @endif
                @if ($noteLines->isEmpty())
                    <div class="ark-panel__empty">No technician notes on this job.</div>
                @else
                    <div class="ark-lines ark-lines--flush">
                        @foreach ($noteLines as $line)
                            <div><div>{{ $line->description }}</div></div>
                        @endforeach
                    </div>
                @endif
                @if ($canEdit)
                    <div class="ark-panel__body ark-form" data-job-note-slot hidden></div>
                @endif
            </x-tabler.panel>

            <button type="button" class="btn ark-btn-outline w-100" data-job-more-toggle aria-expanded="false">More job actions</button>
        </div>
    @endif
</div>
