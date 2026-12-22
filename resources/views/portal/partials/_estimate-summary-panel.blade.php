@props([
    'financialSummary',
    'class' => '',
])

<div {{ $attributes->merge(['class' => 'portal-estimate-summary '.$class]) }}>
    <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-slate-500">Estimate summary</p>

    <div class="mt-3">
        @include('operations.documents.partials._customer-estimate-financial-summary', [
            'summary' => $financialSummary,
            'variant' => 'portal',
        ])
    </div>
</div>
