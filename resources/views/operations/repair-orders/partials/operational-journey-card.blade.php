@php
    $journey = $operationalJourney ?? null;
    $comparison = $journeyComparison ?? null;
    $identity = $journey?->identityConfidence;
@endphp

@if ($journey !== null && $journey->hasStory)
    <div x-data="{ openMilestone: null, identityOpen: false }">
        <div class="mb-2">
            <div class="subheader">Operational Journey</div>
            <p class="text-secondary small mb-0">Explain why this repair order exists</p>
        </div>

        @if ($identity !== null)
            <div class="border-bottom pb-2 mb-2">
                <button
                    type="button"
                    class="btn btn-link p-0 d-flex w-100 justify-content-between"
                    @click="identityOpen = ! identityOpen"
                >
                    <span>
                        Identity Confidence
                        <span class="fw-bold">{{ $identity->score }}%</span>
                    </span>
                    <span class="text-secondary small" x-text="identityOpen ? 'Hide' : 'Why?'"></span>
                </button>

                <div x-show="identityOpen" x-cloak class="mt-2">
                    <p class="small text-secondary">{{ $identity->reason }}</p>

                    @if ($identity->signals !== [])
                        <ul class="list-unstyled mb-2">
                            @foreach ($identity->signals as $signal)
                                <li class="small">
                                    <span class="{{ $signal['satisfied'] ? 'text-success' : 'text-secondary' }}">{{ $signal['satisfied'] ? '✓' : '·' }}</span>
                                    {{ $signal['label'] }}
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($identity->facts !== [])
                        <div class="bg-surface-secondary rounded p-2">
                            <div class="subheader">Confidence Evidence</div>
                            <dl class="row mb-0 small">
                                @foreach ($identity->facts as $fact)
                                    <dt class="col-4 text-secondary fw-normal">{{ $fact['label'] }}</dt>
                                    <dd class="col-8">{{ $fact['value'] }}</dd>
                                @endforeach
                            </dl>
                        </div>
                    @endif
                </div>
            </div>
        @endif

        <dl class="row mb-0">
            @foreach ($journey->summaryCards as $card)
                <dt class="col-4 text-secondary fw-normal">{{ $card['label'] }}</dt>
                <dd class="col-8">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-medium">{{ $card['value'] }}</div>
                            @if ($card['meta'])
                                <div class="small text-secondary">{{ $card['meta'] }}</div>
                            @endif
                        </div>
                        @if (($card['expandable'] ?? false) && ($card['evidence_items'] ?? []) !== [])
                            <button
                                type="button"
                                class="btn btn-link btn-sm p-0"
                                @click="openMilestone = openMilestone === '{{ $card['milestone_key'] }}' ? null : '{{ $card['milestone_key'] }}'"
                            >
                                <span x-text="openMilestone === '{{ $card['milestone_key'] }}' ? 'Hide' : 'Evidence'"></span>
                            </button>
                        @endif
                    </div>

                    @if (($card['expandable'] ?? false) && ($card['evidence_items'] ?? []) !== [])
                        <div
                            x-show="openMilestone === '{{ $card['milestone_key'] }}'"
                            x-cloak
                            class="mt-2 bg-surface-secondary rounded p-2"
                        >
                            <div class="subheader">Evidence</div>
                            <ul class="list-unstyled mb-0">
                                @foreach ($card['evidence_items'] as $item)
                                    <li class="small mb-1">
                                        <div class="fw-medium">
                                            <span class="text-secondary">{{ $item['occurred_label'] }}</span>
                                            · {{ $item['summary'] }}
                                        </div>
                                        @if ($item['detail'])
                                            <div class="text-secondary">{{ $item['detail'] }}</div>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </dd>
            @endforeach
        </dl>

        @if ($comparison !== null && ($comparison['customer_path'] ?? []) !== [])
            <div class="border-top pt-2 mt-2 small">
                <div class="fw-medium">Journey Comparison</div>
                <div class="row g-2 mt-1">
                    <div class="col-md-6">
                        <div class="subheader">Average</div>
                        <div>{{ implode(' → ', $comparison['average_path'] ?? []) }}</div>
                        @if ($comparison['average_duration_days'] ?? null)
                            <div class="text-secondary">{{ $comparison['average_duration_days'] }} days</div>
                        @endif
                    </div>
                    <div class="col-md-6">
                        <div class="subheader">This Customer</div>
                        <div>{{ implode(' → ', $comparison['customer_path'] ?? []) }}</div>
                        @if ($comparison['customer_duration_days'] ?? null)
                            <div class="text-secondary">{{ $comparison['customer_duration_days'] }} days</div>
                        @endif
                    </div>
                </div>
                @if ($comparison['narrative'] ?? null)
                    <p class="text-secondary mt-2 mb-0">{{ $comparison['narrative'] }}</p>
                @endif
            </div>
        @endif
    </div>
@elseif ($journey !== null && ! $journey->hasStory)
    <div class="text-secondary small">
        <div class="fw-medium">Operational Journey</div>
        <p class="mb-0">No journey story is available for this repair order yet.</p>
    </div>
@endif
