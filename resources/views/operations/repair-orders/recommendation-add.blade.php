@php
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $completeUrl = route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'complete' => 1]);
@endphp
<x-operations.app :title="'Add recommendation · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" title="Add recommendation" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:actions>
            <x-tabler.page-action :href="$completeUrl" icon="arrow-left" label="Back to completion" />
        </x-slot:actions>

        <div class="ark-ro-flow" data-recommendation-add>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'recommendation',
            ])
            <a href="{{ $completeUrl }}" class="ark-ro-recommendation-add__back" data-recommendation-add-back>Complete job</a>
            <h2 class="ark-ro-recommendation-add__title">Add recommendation</h2>
            <p class="text-secondary">{{ $repairOrder->customer?->name }}@if ($vehicleLabel !== '') · {{ $vehicleLabel }}@endif</p>
            <p class="text-secondary">RO #{{ $repairOrder->repair_order_id }} · {{ $concern->summary }}</p>

            <section class="card mb-3" data-recommendation-findings>
                <div class="card-header">
                    <h2 class="card-title">From this inspection</h2>
                    <div class="card-actions">{{ $findings->count() }}</div>
                </div>
                <div class="card-body pb-0">
                    <p class="mb-2">Choose a finding to reuse its notes and photos.</p>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($findings as $finding)
                        <div class="list-group-item">
                            <div class="fw-medium">{{ $finding['label'] }}</div>
                            <div class="small text-secondary">
                                {{ $finding['category'] }}
                                @if (filled($finding['intent']))
                                    · {{ $finding['intent'] }}
                                @endif
                                @if (filled($finding['measurement']))
                                    · {{ $finding['measurement'] }}
                                @endif
                            </div>
                            @if (filled($finding['existing_recommendation_id']))
                                <p class="mb-2 mt-1">Existing recommendation: {{ $finding['existing_recommendation_title'] }}</p>
                                <a href="{{ route('operations.repair-orders.recommendations.review', [$repairOrder, $finding['existing_recommendation_id'], 'concern_id' => $concern->id]) }}" class="btn btn-sm">Open existing recommendation</a>
                            @else
                                <a href="{{ route('operations.repair-orders.jobs.findings.show', [$repairOrder, $concern, $finding['id']]) }}" class="btn btn-sm mt-2">Document finding</a>
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No recorded inspection findings yet.</div>
                    @endforelse
                </div>
            </section>

            <h2 class="h3 mb-2">Other options</h2>
            <section class="card mb-3" data-recommendation-other>
                <div class="list-group list-group-flush">
                    <a href="{{ route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}" class="list-group-item list-group-item-action ark-ro-recommendation-add__option" data-recommendation-new-finding>
                        <div>
                            <div class="fw-medium">New finding</div>
                            <div class="small text-secondary">Describe what you found</div>
                        </div>
                        <span aria-hidden="true">›</span>
                    </a>
                    @if ($canEdit)
                        <a href="#recommendation-canned" class="list-group-item list-group-item-action ark-ro-recommendation-add__option" data-recommendation-canned-link>
                            <div>
                                <div class="fw-medium">Canned job</div>
                                <div class="small text-secondary">Start with a saved service</div>
                            </div>
                            <span aria-hidden="true">›</span>
                        </a>
                    @endif
                    <a href="#recommendation-deferred" class="list-group-item list-group-item-action ark-ro-recommendation-add__option" data-recommendation-deferred-link>
                        <div>
                            <div class="fw-medium">Deferred work</div>
                            <div class="small text-secondary">Review previous recommendations</div>
                        </div>
                        <span aria-hidden="true">›</span>
                    </a>
                </div>
            </section>
            <div class="ark-ro-recommendation-back mb-3">
                <a href="{{ $completeUrl }}" class="btn w-100" data-recommendation-back-complete>Back to completion</a>
            </div>
            @if ($canEdit)
                <section class="card mb-3" id="recommendation-canned" data-recommendation-canned @if (is_array($cannedPreview)) data-recommendation-canned-open @endif>
                    <div class="card-header">
                        <h2 class="card-title">Canned job</h2>
                    </div>
                    <div class="card-body pb-0">
                        <p class="mb-2 text-secondary">Start with a saved service</p>
                    </div>
                    <div class="list-group list-group-flush">
                        @forelse ($cannedJobs as $cannedJob)
                            <a href="{{ route('operations.repair-orders.jobs.recommendations.add', [$repairOrder, $concern, 'canned' => $cannedJob->id]) }}" class="list-group-item list-group-item-action">{{ $cannedJob->title }}</a>
                        @empty
                            <div class="list-group-item text-secondary">No canned jobs are available.</div>
                        @endforelse
                    </div>
                    @if (is_array($cannedPreview))
                        <div class="card-body" data-recommendation-canned-preview>
                            <div class="fw-medium mb-1">{{ $cannedPreview['template']->title }}</div>
                            <form method="post" action="{{ route('operations.repair-orders.work-templates.apply', $repairOrder) }}">
                                @csrf
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <input type="hidden" name="return_to" value="flow">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <input type="hidden" name="work_template_id" value="{{ $cannedPreview['template']->id }}">
                                <input type="hidden" name="lock_version" value="{{ $cannedPreview['lock_version'] }}">
                                <input type="hidden" name="preview_fingerprint" value="{{ $cannedPreview['preview_fingerprint'] }}">
                                @if (! empty($cannedPreview['duplicates']))
                                    <label class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" name="confirm_duplicate" value="1">
                                        <span class="form-check-label">Apply this canned job again</span>
                                    </label>
                                @endif
                                <button type="submit" class="btn btn-sm btn-primary">Add canned job</button>
                            </form>
                        </div>
                    @endif
                </section>

                <section class="card mb-3" id="recommendation-custom" data-recommendation-custom>
                    <div class="card-header">
                        <h2 class="card-title">New recommendation</h2>
                    </div>
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.recommendations.store', $repairOrder) }}">
                            @csrf
                            <input type="hidden" name="return_to" value="flow">
                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                            <div class="mb-3">
                                <label class="form-label" for="flow-recommendation-title">Recommended work</label>
                                <input id="flow-recommendation-title" name="title" class="form-control" maxlength="180" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="flow-recommendation-note">Customer description</label>
                                <textarea id="flow-recommendation-note" name="customer_description" class="form-control" rows="2"></textarea>
                            </div>
                            <button type="submit" class="btn btn-primary">Review recommendation</button>
                        </form>
                    </div>
                </section>
            @endif

            <section class="card mb-3" id="recommendation-deferred" data-recommendation-deferred>
                <div class="card-header">
                    <h2 class="card-title">Deferred work</h2>
                </div>
                <div class="card-body pb-0">
                    <p class="mb-2 text-secondary">Review previous recommendations</p>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($deferred as $row)
                        <a href="{{ route('operations.repair-orders.recommendations.follow-up', [$repairOrder, $row['id']]) }}" class="list-group-item list-group-item-action">{{ $row['title'] }}</a>
                    @empty
                        <div class="list-group-item text-secondary">No deferred recommendations on this vehicle.</div>
                    @endforelse
                </div>
            </section>

            @if ($recommendations->isNotEmpty())
                <section class="card mb-3" data-recommendation-existing>
                    <div class="card-header">
                        <h2 class="card-title">Open recommendations</h2>
                    </div>
                    <div class="list-group list-group-flush">
                        @foreach ($recommendations as $row)
                            <a href="{{ route('operations.repair-orders.recommendations.review', [$repairOrder, $row['id'], 'concern_id' => $concern->id]) }}" class="list-group-item list-group-item-action">
                                {{ $row['title'] }}
                                <span class="small text-secondary"> · {{ $row['urgency_label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

        </div>
    </x-tabler.page>
</x-operations.app>
