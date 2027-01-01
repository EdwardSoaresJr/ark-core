@php
    $selected = $attentionSelected ?? null;
@endphp
<aside class="ark-attention-detail card" data-attention-detail>
    @if ($selected === null)
        <div class="card-body text-secondary">Select a task to review it. Opening a task does not contact the customer.</div>
    @else
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-2">
                <div>
                    <p class="subheader mb-1">{{ ($selected['kind'] ?? '') === 'follow_up' ? 'Follow-up' : 'Shop Task' }}</p>
                    <h2 class="ark-attention-detail__title">{{ $selected['notes'] }}</h2>
                </div>
                @if (filled($selected['due_at_label'] ?? null))
                    <span class="badge bg-orange-lt">Due {{ $selected['due_at_label'] }}</span>
                @endif
            </div>
            <dl class="ark-attention-detail__facts">
                @if (filled($selected['customer_name'] ?? null))
                    <div>
                        <dt>Customer</dt>
                        <dd>
                            @if (! empty($selected['customer_url']))
                                <a href="{{ $selected['customer_url'] }}">{{ $selected['customer_name'] }}</a>
                            @else
                                {{ $selected['customer_name'] }}
                            @endif
                        </dd>
                    </div>
                @endif
                <div>
                    <dt>Assigned</dt>
                    <dd>{{ $selected['assigned_to_label'] ?? 'Shop' }}</dd>
                </div>
                <div>
                    <dt>Context</dt>
                    <dd>{{ $selected['context_label'] ?? 'Shop' }}</dd>
                </div>
            </dl>
            <p class="small text-secondary mt-3 mb-0">Opening this task does not contact the customer.</p>
            <div class="btn-list mt-3">
                @if (! empty($selected['repair_order_url']))
                    <a href="{{ $selected['repair_order_url'] }}" class="btn btn-outline-secondary">Open repair order</a>
                @endif
                @if (! empty($selected['customer_url']))
                    <a href="{{ $selected['customer_url'] }}" class="btn btn-outline-secondary">Open customer</a>
                @endif
                <form method="POST" action="{{ $selected['complete_url'] }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="redirect" value="{{ url()->current() }}">
                    <button type="submit" class="btn btn-primary">Mark complete</button>
                </form>
            </div>
        </div>
    @endif
</aside>
