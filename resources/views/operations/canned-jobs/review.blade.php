<x-operations.app title="Review Canned Job" ui="tabler">
    <x-tabler.page layout="fluid" title="Review Canned Job" pretitle="Canned Jobs">
        <p class="text-secondary mb-3" data-canned-job-review-guidance>Confirm the complete definition before saving. Editing after save requires Manage canned jobs.</p>
        <div class="card mb-3">
            <div class="card-body">
                <h3 class="mb-2">{{ $payload['title'] }}</h3>
                @if ($payload['description'])
                    <p>{{ $payload['description'] }}</p>
                @endif
                @if ($payload['internal_note'])
                    <p class="text-secondary">Internal note: {{ $payload['internal_note'] }}</p>
                @endif
                <p class="mb-2">Category: {{ $categoryLabel ?? 'Uncategorized' }}</p>
                <p class="small text-secondary mb-2">
                    Work type: {{ $payload['recommendation_intent'] ?: 'maintenance' }}
                    @if (! empty($payload['information_only']))
                        · Information only
                    @elseif (! empty($payload['recommendation_priority']))
                        · Priority {{ $payload['recommendation_priority'] }}
                    @endif
                </p>
                <ul class="mb-0">
                    @foreach ($payload['lines'] as $line)
                        <li>
                            {{ ucfirst($line['type']) }} — {{ $line['description'] }}
                            @if (array_key_exists('quantity', $line) && $line['quantity'] !== null && $line['quantity'] !== '')
                                · {{ $line['quantity'] }}
                            @endif
                            @php
                                $unitPrice = $line['unit_price'] ?? null;
                                $partCost = $line['part_cost'] ?? null;
                                $unitPriceBlank = $unitPrice === null || trim((string) $unitPrice) === '';
                                $partCostBlank = $partCost === null || trim((string) $partCost) === '';
                            @endphp
                            @if ($unitPriceBlank)
                                · price blank
                            @else
                                · ${{ $unitPrice }}
                            @endif
                            @if (array_key_exists('part_cost', $line))
                                @if ($partCostBlank)
                                    · cost blank
                                @else
                                    · cost ${{ $partCost }}
                                @endif
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        <form method="POST" action="{{ $storeAction }}" class="card">
            @csrf
            <input type="hidden" name="review_token" value="{{ $reviewToken }}">
            <input type="hidden" name="title" value="{{ $payload['title'] }}">
            <input type="hidden" name="description" value="{{ $payload['description'] }}">
            <input type="hidden" name="internal_note" value="{{ $payload['internal_note'] }}">
            <input type="hidden" name="recommendation_intent" value="{{ $payload['recommendation_intent'] }}">
            <input type="hidden" name="recommendation_posture" value="{{ $payload['recommendation_posture'] ?? ($payload['information_only'] ? 'information_only' : ($payload['recommendation_priority'] ?? '')) }}">
            <input type="hidden" name="category_id" value="{{ $payload['category_id'] ?? '' }}">
            @foreach ($payload['lines'] as $index => $line)
                <input type="hidden" name="lines[{{ $index }}][type]" value="{{ $line['type'] }}">
                <input type="hidden" name="lines[{{ $index }}][description]" value="{{ $line['description'] }}">
                <input type="hidden" name="lines[{{ $index }}][quantity]" value="{{ $line['quantity'] }}">
                @if (array_key_exists('unit_price', $line))
                    <input type="hidden" name="lines[{{ $index }}][unit_price]" value="{{ $line['unit_price'] }}">
                @endif
                @if (array_key_exists('part_cost', $line))
                    <input type="hidden" name="lines[{{ $index }}][part_cost]" value="{{ $line['part_cost'] }}">
                @endif
            @endforeach
            <div class="card-footer d-flex justify-content-between">
                <a href="{{ $backUrl ?? route('operations.canned-jobs.create', ['resume' => 1]) }}" class="btn">Back</a>
                <button type="submit" class="btn btn-primary">Save Canned Job</button>
            </div>
        </form>
    </x-tabler.page>
</x-operations.app>
