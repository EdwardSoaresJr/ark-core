@php
    use App\Ark\Operations\Documents\CustomerRepairActionIncludes;

    $workGroups = collect($concern['work_groups'] ?? [])->filter(fn (array $group): bool => count($group['lines'] ?? []) > 0);
    $ungroupedLines = collect($concern['lines'] ?? [])
        ->filter(fn (array $line): bool => blank($line['repair_order_work_group_id'] ?? null));
    $hasGroupedWork = $workGroups->isNotEmpty();
    $linesToRender = $hasGroupedWork ? $ungroupedLines : collect($concern['lines'] ?? [])->filter(fn ($line): bool => is_array($line));
@endphp

@php
    $standingDiscountCents = (int) ($concern['standing_discount_cents'] ?? 0);
    $standingDiscountLabel = trim((string) ($concern['standing_discount_label'] ?? ''));
    $standingDiscount = $concern['standing_discount'] ?? null;
    $showStandingDiscount = $standingDiscountCents > 0 && $standingDiscountLabel !== '';
@endphp

@if ($hasGroupedWork || $linesToRender->isNotEmpty() || $showStandingDiscount)
    <div class="divide-y divide-slate-100 text-sm">
        @foreach ($workGroups as $workGroup)
            @php
                $groupHeading = CustomerRepairActionIncludes::groupHeading((string) ($workGroup['title'] ?? ''));
            @endphp
            <div class="border-b border-slate-100 bg-slate-50/60 px-4 py-2">
                <p class="text-xs font-semibold text-slate-600">{{ $groupHeading }}</p>
            </div>
            @foreach ($workGroup['lines'] ?? [] as $line)
                @if (is_array($line))
                    @include('portal.partials._estimate-line', [
                        'line' => $line,
                        'grouped' => true,
                        'workGroupTitle' => $workGroup['title'],
                    ])
                @endif
            @endforeach
        @endforeach

        @foreach ($linesToRender as $line)
            @include('portal.partials._estimate-line', ['line' => $line])
        @endforeach

        @if ($showStandingDiscount)
            <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-3 px-4 py-2.5 lg:gap-4 lg:px-5 lg:py-3">
                <p class="text-sm font-semibold text-emerald-800">{{ $standingDiscountLabel }}</p>
                <p class="text-right font-semibold tabular-nums text-emerald-800">−{{ $standingDiscount }}</p>
            </div>
        @endif

        @if (filled($concern['charge_subtotal'] ?? null))
            <div class="grid grid-cols-[minmax(0,1fr)_auto] gap-3 border-t border-slate-200 px-4 py-2.5 lg:gap-4 lg:px-5 lg:py-3">
                <p class="text-sm font-bold text-slate-900">Work subtotal</p>
                <p class="text-right font-bold tabular-nums text-slate-900">{{ $concern['charge_subtotal'] }}</p>
            </div>
        @endif
    </div>
@endif
