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
                    <p class="text-secondary mb-0">
                        @if (filled($selected['customer_name'] ?? null))
                            {{ $selected['customer_name'] }}
                        @endif
                        @if (filled($selected['context_label'] ?? null))
                            · {{ $selected['context_label'] }}
                        @endif
                    </p>
                </div>
                @if (! empty($selected['is_complete']))
                    <span class="badge bg-green-lt">Completed</span>
                @elseif (filled($selected['due_at_label'] ?? null))
                    <span class="badge bg-orange-lt">Due {{ $selected['due_at_label'] }}</span>
                @endif
            </div>
            @if (filled($selected['vehicle_label'] ?? null))
                <div class="ark-attention-detail__vehicle">
                    <div class="fw-semibold">{{ $selected['vehicle_label'] }}</div>
                    <div class="small text-secondary">
                        {{ $selected['vin_label'] ?? 'VIN not recorded' }}
                        ·
                        {{ $selected['mileage_label'] ?? 'Mileage not recorded' }}
                    </div>
                </div>
            @endif
            @if (filled($selected['concern_label'] ?? null))
                <div class="ark-attention-detail__job mt-2">
                    <div class="d-flex justify-content-between gap-2">
                        <div>
                            <div class="fw-semibold">{{ $selected['concern_label'] }}</div>
                            <div class="small text-secondary">{{ $selected['estimate_status_label'] ?? 'Estimate not presented' }}</div>
                        </div>
                        @if (filled($selected['approved_total_label'] ?? null))
                            <div class="fw-bold">{{ $selected['approved_total_label'] }}</div>
                        @endif
                    </div>
                    @if (! empty($selected['estimate_url']))
                        <a href="{{ $selected['estimate_url'] }}" class="btn btn-sm btn-outline-secondary mt-2" data-attention-view-estimate>View estimate</a>
                    @endif
                </div>
            @endif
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
            <div class="mt-3" data-attention-text-draft>
                <div class="subheader">Text to customer (draft)</div>
                <p class="text-secondary mb-0">Text draft not recorded</p>
                <p class="small text-secondary mb-0">Reviewing this task does not send a text.</p>
            </div>
            @if (! empty($selected['is_snoozed']) && filled($selected['snoozed_until_label'] ?? null))
                <p class="small mt-2 mb-0">Snoozed until {{ $selected['snoozed_until_label'] }}.</p>
            @endif
            <div class="ark-attention-detail__links btn-list mt-3">
                @if (! empty($selected['estimate_url']) && empty($selected['concern_label']))
                    <a href="{{ $selected['estimate_url'] }}" class="btn btn-outline-secondary" data-attention-view-estimate>View estimate</a>
                @endif
                @if (! empty($selected['repair_order_url']))
                    <a href="{{ $selected['repair_order_url'] }}" class="btn btn-outline-secondary">Open repair order</a>
                @endif
                @if (! empty($selected['customer_url']))
                    <a href="{{ $selected['customer_url'] }}" class="btn btn-outline-secondary">Open customer</a>
                @endif
            </div>
            @if (empty($selected['is_complete']))
                <div class="ark-attention-detail__actions mt-2" data-attention-actions>
                    <form method="POST" action="{{ $selected['snooze_url'] }}" class="d-flex gap-2 align-items-center">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="redirect" value="{{ url()->current() }}">
                        @if (! empty($selected['is_snoozed']))
                            <input type="hidden" name="until" value="clear">
                            <button type="submit" class="btn btn-outline-secondary">Unsnooze</button>
                        @else
                            <label class="visually-hidden" for="attention-snooze-until">Snooze</label>
                            <select id="attention-snooze-until" name="until" class="form-select form-select-sm">
                                <option value="1h">Snooze 1 hour</option>
                                <option value="tomorrow">Snooze until tomorrow</option>
                            </select>
                            <button type="submit" class="btn btn-outline-secondary">Snooze</button>
                        @endif
                    </form>
                    <form method="POST" action="{{ $selected['assign_url'] }}" class="d-flex gap-2 align-items-center">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="redirect" value="{{ url()->current() }}">
                        <label class="visually-hidden" for="attention-assign-user">Assign</label>
                        <select id="attention-assign-user" name="{{ ($selected['kind'] ?? '') === 'follow_up' ? 'assigned_to_user_id' : 'assigned_user_id' }}" class="form-select form-select-sm">
                            <option value="">Unassigned</option>
                            @foreach (($attention_assignees ?? []) as $assignee)
                                <option value="{{ $assignee->id }}" @selected((int) ($selected['assigned_user_id'] ?? 0) === (int) $assignee->id)>{{ $assignee->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-outline-secondary">Assign</button>
                    </form>
                    <form method="POST" action="{{ $selected['complete_url'] }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="redirect" value="{{ url()->current() }}">
                        <button type="submit" class="btn btn-primary">Mark complete</button>
                    </form>
                </div>
            @endif
        </div>
    @endif
</aside>
