@php
    /** @var array<string, mixed>|null $context */
@endphp

<div class="card flex-fill overflow-hidden" data-comms-context-card data-comms-involved-context>
    <div class="card-header py-2 d-xl-none">
        <button type="button" class="btn btn-sm btn-ghost-secondary ps-0" @click="contextOpen = false">
            <x-tabler.icon name="arrow-left" />
            Back to conversation
        </button>
    </div>
    @if ($context === null)
        <div class="card-body text-secondary">Select a conversation</div>
    @else
        <div class="card-body overflow-auto flex-fill p-0" data-comms-context-rail>
            <section class="p-3 border-bottom">
                <h4 class="card-title mb-2">Conversation</h4>
                <div class="small text-secondary">Status: {{ $context['status_label'] }}</div>
                <div class="small text-secondary">Owner: {{ $context['owner_name'] ?? 'Unassigned' }}</div>
            </section>

            @if (($context['repair_orders'] ?? []) !== [])
                <section class="p-3 border-bottom">
                    <h4 class="card-title mb-2">Repair orders</h4>
                    <ul class="list-unstyled mb-0">
                        @foreach ($context['repair_orders'] as $repairOrder)
                            <li><a href="{{ $repairOrder['url'] }}">{{ $repairOrder['label'] }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <div data-comms-involved-follow-ups>
                @include('operations.communications.workspace.partials.collaboration-panel', ['panel' => $context['collaboration'] ?? null])
            </div>
        </div>
    @endif
</div>
