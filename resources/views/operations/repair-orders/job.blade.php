@php
    $money = fn (int $cents): string => '$'.number_format($cents / 100, 2);
    $vehicleLabel = trim(($repairOrder->vehicle?->year ?? '').' '.($repairOrder->vehicle?->make ?? '').' '.($repairOrder->vehicle?->model ?? ''));
    $statusLabel = $concern->disposition?->label() ?? $repairOrder->statusDisplayLabel();
    $jobCanComplete = ! request()->boolean('complete') && ! $repairOrder->isTerminal() && (auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value) || auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::ProductionAccess->value)) && $concern->productionStatus() !== \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed;
@endphp
<x-operations.app :title="$concern->summary.' · RO #'.$repairOrder->repair_order_id" ui="tabler">
    <x-tabler.page layout="focused" :title="$concern->summary" :pretitle="'RO #'.$repairOrder->repair_order_id">
        <x-slot:meta>
            <span class="badge bg-secondary-lt" data-job-status>{{ $statusLabel }}</span>
        </x-slot:meta>
        <x-slot:actions>
            <x-tabler.page-action :href="route('operations.repair-orders.show', $repairOrder)" icon="arrow-left" label="RO #{{ $repairOrder->repair_order_id }}" />
            <x-tabler.page-action :href="\App\Ark\Operations\Workboard\ShopBoardReturn::url()" icon="arrow-left" label="Shop Board" />
        </x-slot:actions>

        <div class="ark-ro-job" data-ro-job data-concern-id="{{ $concern->id }}" @if (request()->boolean('complete')) data-job-complete-view @elseif ($editing) data-job-editing @endif>
            @include('operations.repair-orders.partials.repair-order-adaptive-header', [
                'repairOrder' => $repairOrder,
                'surface' => 'job',
            ])
            @include('operations.repair-orders.partials.job-phone-focus')
            <p class="text-secondary mb-3 visually-hidden" data-job-identity>
                {{ $repairOrder->customer?->name }}
                @if ($vehicleLabel !== '')
                    · {{ $vehicleLabel }}
                @endif
                @if ($repairOrder->mileage_in !== null)
                    · In {{ number_format((int) $repairOrder->mileage_in) }}
                @endif
                @if ($repairOrder->mileage_out !== null)
                    · Out {{ number_format((int) $repairOrder->mileage_out) }}
                @endif
                @if (filled($advisorName ?? null))
                    · {{ $advisorName }}
                @endif
                @if ($repairOrder->assignedTechnician)
                    · {{ $repairOrder->assignedTechnician->name }}
                @endif
            </p>

            @if ($canEdit && ($technicians ?? collect())->isNotEmpty() && ! $repairOrder->isTerminal())
                <div class="card mb-3" data-job-technician>
                    <div class="card-header">
                        <h2 class="card-title">Technician</h2>
                    </div>
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.technician-assignment.update', $repairOrder) }}" data-job-technician-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <label class="form-label" for="job-assigned-technician">Assigned technician</label>
                            <select id="job-assigned-technician" name="assigned_technician_id" class="form-select mb-2">
                                @if ($repairOrder->allowsTechnicianClear())
                                    <option value="" @selected($repairOrder->assigned_technician_id === null)>Assign tech…</option>
                                @endif
                                @foreach ($technicians as $technician)
                                    <option value="{{ $technician->id }}" @selected((int) $repairOrder->assigned_technician_id === (int) $technician->id)>{{ $technician->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm">Save technician</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($canManageMileage)
                <div class="card mb-3" data-job-mileage>
                    <div class="card-header">
                        <h2 class="card-title">Mileage</h2>
                    </div>
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.mileage.update', $repairOrder) }}" data-job-mileage-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <div class="row g-2">
                                <div class="col-12 col-sm-6">
                                    <label class="form-label" for="job-mileage-in">Mileage in</label>
                                    <input id="job-mileage-in" name="mileage_in" class="form-control" inputmode="numeric" value="{{ old('mileage_in', $repairOrder->mileage_in) }}">
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="form-label" for="job-mileage-out">Mileage out</label>
                                    <input id="job-mileage-out" name="mileage_out" class="form-control" inputmode="numeric" value="{{ old('mileage_out', $repairOrder->mileage_out) }}">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm mt-2">Save mileage</button>
                        </form>
                    </div>
                </div>
            @endif

            @if (session('status'))
                <div class="alert alert-success" data-job-saved role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger" data-job-errors role="alert">{{ $errors->first() }}</div>
            @endif

            <div class="card mb-3" data-job-details>
                <div class="card-header">
                    <h2 class="card-title">Job details</h2>
                    @if ($canEdit && ! $editing)
                        <div class="card-actions">
                            <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'edit' => 1]) }}" class="btn btn-sm" data-job-edit>Edit</a>
                        </div>
                    @endif
                </div>
                <div class="card-body">
                    @if ($editing)
                        <form method="post" action="{{ route('operations.repair-orders.concerns.update', [$repairOrder, $concern]) }}" data-job-edit-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <div class="mb-3">
                                <label class="form-label" for="job-summary">Job</label>
                                <input id="job-summary" name="summary" class="form-control" value="{{ old('summary', $concern->summary) }}" required maxlength="2000">
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="job-customer-states">Customer concern</label>
                                <textarea id="job-customer-states" name="customer_states" class="form-control" rows="3">{{ old('customer_states', $concern->customer_states) }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="job-findings">Verified findings</label>
                                <textarea id="job-findings" name="verified_findings" class="form-control" rows="3">{{ old('verified_findings', $concern->verified_findings) }}</textarea>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="job-recommendation">Recommendation</label>
                                <textarea id="job-recommendation" name="recommendation" class="form-control" rows="3">{{ old('recommendation', $concern->recommendation) }}</textarea>
                            </div>
                            <div class="btn-list">
                                <button type="submit" class="btn btn-primary" data-job-save>Save</button>
                                <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="btn">Cancel</a>
                            </div>
                        </form>
                    @else
                        <p class="mb-2" data-job-summary>{{ $concern->summary }}</p>
                        @if (filled($concern->customer_states))
                            <div class="subheader">Customer concern</div>
                            <p class="mb-2">{{ $concern->customer_states }}</p>
                        @endif
                        @if (filled($concern->verified_findings))
                            <div class="subheader">Verified findings</div>
                            <p class="mb-2">{{ $concern->verified_findings }}</p>
                        @endif
                        @if (filled($concern->recommendation))
                            <div class="subheader">Recommendation</div>
                            <p class="mb-0">{{ $concern->recommendation }}</p>
                        @endif
                    @endif
                </div>
            </div>

            @if ($repairOrder->concerns->count() > 1)
                <div class="card mb-3" data-job-siblings>
                    <div class="card-header">
                        <h2 class="card-title">Jobs on this repair order</h2>
                    </div>
                    <div class="list-group list-group-flush">
                        @foreach ($repairOrder->concerns->sortBy('position') as $sibling)
                            <a class="list-group-item list-group-item-action{{ $sibling->id === $concern->id ? ' active' : '' }}" href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $sibling]) }}">{{ $sibling->summary }}</a>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($canEdit)
                <div class="card mb-3" data-job-add>
                    <div class="card-header">
                        <h2 class="card-title">Add job</h2>
                    </div>
                    <div class="card-body">
                        <p class="text-secondary">Canned jobs and inspection imports stay on the existing repair-order path. Adding a job here uses the existing concern endpoint and does not change other jobs.</p>
                        <form method="post" action="{{ route('operations.repair-orders.concerns.store', $repairOrder) }}" data-job-add-form>
                            @csrf
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <label class="form-label" for="job-add-summary">Job</label>
                            <input id="job-add-summary" name="summary" class="form-control mb-2" required maxlength="2000">
                            <label class="form-label" for="job-add-customer-states">Customer concern</label>
                            <textarea id="job-add-customer-states" name="customer_states" class="form-control mb-2" rows="2"></textarea>
                            <div class="btn-list">
                                <button type="submit" class="btn btn-sm">Add job</button>
                                <a href="{{ route('operations.canned-jobs.index') }}" class="btn btn-sm">Canned jobs</a>
                            </div>
                        </form>
                        <form method="get" action="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="mt-3" data-job-canned-search>
                            <label class="form-label" for="job-canned-q">Search canned jobs</label>
                            <div class="input-group">
                                <input id="job-canned-q" name="canned_q" class="form-control" value="{{ $cannedQuery }}" maxlength="120">
                                <button type="submit" class="btn">Search</button>
                            </div>
                        </form>
                        @if ($cannedJobs->isNotEmpty())
                            <div class="list-group list-group-flush mt-2" data-job-canned-results>
                                @foreach ($cannedJobs as $cannedJob)
                                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'canned_q' => $cannedQuery, 'canned' => $cannedJob->id]) }}">{{ $cannedJob->title }}</a>
                                @endforeach
                            </div>
                        @elseif ($cannedQuery !== '')
                            <p class="text-secondary mt-2 mb-0" data-job-canned-empty>No matching canned jobs.</p>
                        @endif
                        @if (is_array($cannedPreview))
                            <div class="border rounded p-3 mt-3" data-job-canned-preview>
                                <div class="fw-medium mb-1">Job preview: {{ $cannedPreview['template']->title }}</div>
                                @if (filled($cannedPreview['template']->description))
                                    <p class="text-secondary">{{ $cannedPreview['template']->description }}</p>
                                @endif
                                <div class="list-group list-group-flush mb-2">
                                    @foreach ($cannedPreview['template']->lines as $previewLine)
                                        <div class="list-group-item px-0 d-flex justify-content-between gap-3">
                                            <span>{{ $previewLine->type->documentLabel() }} · {{ $previewLine->description }}</span>
                                            <span>{{ rtrim(rtrim(number_format((float) $previewLine->quantity, 2), '0'), '.') }}</span>
                                        </div>
                                    @endforeach
                                </div>
                                @if (! empty($cannedPreview['duplicates']))
                                    <p class="text-warning" data-job-canned-duplicate>This canned job is already on this repair order. Confirm to apply it again.</p>
                                @endif
                                <form method="post" action="{{ route('operations.repair-orders.work-templates.apply', $repairOrder) }}" data-job-canned-apply>
                                    @csrf
                                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                    <input type="hidden" name="return_to" value="job">
                                    <input type="hidden" name="work_template_id" value="{{ $cannedPreview['template']->id }}">
                                    <input type="hidden" name="lock_version" value="{{ $cannedPreview['lock_version'] }}">
                                    <input type="hidden" name="preview_fingerprint" value="{{ $cannedPreview['preview_fingerprint'] }}">
                                    @if (! empty($cannedPreview['duplicates']))
                                        <label class="form-check mb-2">
                                            <input class="form-check-input" type="checkbox" name="confirm_duplicate" value="1">
                                            <span class="form-check-label">Apply this canned job again</span>
                                        </label>
                                    @endif
                                    <div class="btn-list">
                                        <button type="submit" class="btn btn-sm btn-primary">Add canned job</button>
                                        <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}" class="btn btn-sm">Cancel</a>
                                    </div>
                                </form>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card mb-3" data-job-linked-inspection>
                <div class="card-header">
                    <h2 class="card-title">Linked inspection</h2>
                    <div class="card-actions">
                        <a href="{{ route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}" class="btn btn-sm">Open inspection</a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="mb-2" data-job-linked-inspection-coverage>{{ $inspectionCoverage['posture_label'] ?? 'Inspection' }}@if (($inspectionCoverage['evidence_gap_count'] ?? 0) > 0) · {{ $inspectionCoverage['evidence_gap_count'] }} photo/doc {{ ($inspectionCoverage['evidence_gap_count'] === 1) ? 'warning' : 'warnings' }}@endif</p>
                    @if ($recordedFindings->isNotEmpty())
                        @php $linkedFinding = $recordedFindings->first(); @endphp
                        <div class="d-flex gap-3 align-items-start" data-job-linked-finding>
                            @if (filled($linkedFinding['first_photo_url'] ?? null))
                                <img src="{{ $linkedFinding['first_photo_url'] }}" alt="{{ $linkedFinding['label'] }}" class="rounded" width="72" height="72" style="object-fit: cover;">
                            @endif
                            <div>
                                <div class="fw-medium">{{ $linkedFinding['label'] }}@if (filled($linkedFinding['measurement'])) · {{ $linkedFinding['measurement'] }}@endif</div>
                                <div class="small text-secondary">
                                    {{ $linkedFinding['category'] }}
                                    @if (($linkedFinding['photo_count'] ?? 0) > 0)
                                        · {{ $linkedFinding['photo_count'] }} {{ $linkedFinding['photo_count'] === 1 ? 'photo' : 'photos' }}
                                    @endif
                                    @if (! empty($linkedFinding['has_video']))
                                        · video
                                    @endif
                                </div>
                                @if (filled($linkedFinding['note'] ?? null))
                                    <p class="mb-0 mt-1">{{ $linkedFinding['note'] }}</p>
                                @endif
                            </div>
                        </div>
                    @else
                        <p class="text-secondary mb-0">No recorded findings yet. Open the inspection to record measurements and media.</p>
                    @endif
                </div>
            </div>

            <div class="card mb-3" data-job-labor>
                <div class="card-header">
                    <h2 class="card-title">Labor</h2>
                    @if ($canSeeFinancials)
                        <div class="card-actions fw-bold">{{ $money($laborCents) }}</div>
                    @endif
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor) as $line)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-3">
                                <div>
                                    <div>{{ $line->description }}</div>
                                    @php
                                        $laborHoursLabel = rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.').' billed hrs';
                                        if ($line->labor_entered_hours !== null) {
                                            $laborHoursLabel .= ' · '.rtrim(rtrim(number_format((float) $line->labor_entered_hours, 2), '0'), '.').' entered hrs';
                                        }
                                        if ($canSeeFinancials) {
                                            $laborHoursLabel .= ' · '.$money((int) $line->unit_price_cents).'/hr';
                                        }
                                        if (filled($line->labor_category_key)) {
                                            $laborHoursLabel .= ' · '.$line->labor_category_key;
                                        }
                                    @endphp
                                    <div class="small text-secondary">{{ $laborHoursLabel }}</div>
                                </div>
                                @if ($canSeeFinancials)
                                    <div class="text-nowrap">{{ $money((int) $line->total_cents) }}</div>
                                @endif
                            </div>
                            @if ($canEdit)
                                <form method="post" action="{{ route('operations.repair-orders.lines.update', [$repairOrder, $line]) }}" class="mt-2" data-job-labor-edit="{{ $line->id }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                    <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                                    <input type="hidden" name="type" value="labor">
                                    <input type="hidden" name="unit_price_override" value="1">
                                    <input type="hidden" name="return_to" value="job">
                                    <input type="hidden" name="labor_hours_overridden" value="1">
                                    @if (filled($line->labor_adjustment))
                                        <input type="hidden" name="labor_adjustment" value="{{ $line->labor_adjustment }}">
                                    @endif
                                    @if ($line->labor_adjustment_factor !== null)
                                        <input type="hidden" name="labor_adjustment_factor" value="{{ $line->labor_adjustment_factor }}">
                                    @endif
                                    @if (filled($line->labor_adjustment_reason))
                                        <input type="hidden" name="labor_adjustment_reason" value="{{ $line->labor_adjustment_reason }}">
                                    @endif
                                    <div class="row g-2">
                                        <div class="col-12">
                                            <label class="form-label" for="labor-description-{{ $line->id }}">Description</label>
                                            <input id="labor-description-{{ $line->id }}" name="description" class="form-control" value="{{ $line->description }}" required>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label" for="labor-hours-{{ $line->id }}">Billed hours</label>
                                            <input id="labor-hours-{{ $line->id }}" name="quantity" class="form-control" value="{{ $line->quantity }}" required>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label" for="labor-entered-{{ $line->id }}">Entered hours</label>
                                            <input id="labor-entered-{{ $line->id }}" name="labor_entered_hours" class="form-control" value="{{ $line->labor_entered_hours ?? $line->quantity }}">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label" for="labor-rate-{{ $line->id }}">Rate</label>
                                            <input id="labor-rate-{{ $line->id }}" name="unit_price" class="form-control" value="{{ number_format(((int) $line->unit_price_cents) / 100, 2, '.', '') }}">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="labor-category-{{ $line->id }}">Labor category</label>
                                            @php
                                                $laborCategoryChoices = collect($laborCategories ?? []);
                                                if (filled($line->labor_category_key) && ! $laborCategoryChoices->contains(fn ($category) => ($category['key'] ?? null) === $line->labor_category_key)) {
                                                    $laborCategoryChoices->prepend([
                                                        'key' => $line->labor_category_key,
                                                        'name' => $line->labor_category_name ?: $line->labor_category_key,
                                                    ]);
                                                }
                                            @endphp
                                            <select id="labor-category-{{ $line->id }}" name="labor_category_key" class="form-select">
                                                @foreach ($laborCategoryChoices as $category)
                                                    <option value="{{ $category['key'] }}" @selected(($line->labor_category_key ?: ($defaultLaborCategoryKey ?? null)) === $category['key'])>{{ $category['name'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label" for="labor-override-{{ $line->id }}">Hours override reason</label>
                                            <input id="labor-override-{{ $line->id }}" name="labor_override_reason" class="form-control" value="{{ $line->labor_override_reason }}">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="labor-rate-reason-{{ $line->id }}">Rate override reason</label>
                                            <select id="labor-rate-reason-{{ $line->id }}" name="labor_rate_override_reason" class="form-select">
                                                <option value="">Select reason if the rate differs from policy</option>
                                                @foreach (\App\Ark\Operations\EstimatePricing\LaborRateOverrideReason::cases() as $reason)
                                                    <option value="{{ $reason->value }}" @selected($line->labor_rate_override_reason === $reason->value)>{{ $reason->label() }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-sm mt-2" data-job-labor-save="{{ $line->id }}">Save labor</button>
                                </form>
                                @if ($canDestroyLines)
                                    <form method="post" action="{{ route('operations.repair-orders.lines.destroy', [$repairOrder, $line]) }}" class="mt-2" data-job-labor-remove="{{ $line->id }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                        <input type="hidden" name="return_to" value="job">
                                        <button type="submit" class="btn btn-sm">Remove labor</button>
                                    </form>
                                @endif
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No labor lines on this job.</div>
                    @endforelse
                </div>
                @if ($canEdit)
                    <div class="card-body border-top">
                        <form method="post" action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}" data-job-labor-add>
                            @csrf
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                            <input type="hidden" name="type" value="labor">
                            <input type="hidden" name="unit_price_override" value="1">
                            <input type="hidden" name="return_to" value="job">
                            <input type="hidden" name="labor_hours_overridden" value="1">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label" for="new-labor-description">Add labor</label>
                                    <input id="new-labor-description" name="description" class="form-control" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label" for="new-labor-hours">Billed hours</label>
                                    <input id="new-labor-hours" name="quantity" class="form-control" value="1.00" required>
                                </div>
                                <div class="col-4">
                                    <label class="form-label" for="new-labor-entered">Entered hours</label>
                                    <input id="new-labor-entered" name="labor_entered_hours" class="form-control" value="1.00">
                                </div>
                                <div class="col-4">
                                    <label class="form-label" for="new-labor-rate">Rate</label>
                                    <input id="new-labor-rate" name="unit_price" class="form-control">
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="new-labor-category">Labor category</label>
                                    <select id="new-labor-category" name="labor_category_key" class="form-select">
                                        @foreach (($laborCategories ?? []) as $category)
                                            <option value="{{ $category['key'] }}" @selected(($defaultLaborCategoryKey ?? null) === $category['key'])>{{ $category['name'] }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="new-labor-override">Hours override reason</label>
                                    <input id="new-labor-override" name="labor_override_reason" class="form-control">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="new-labor-rate-reason">Rate override reason</label>
                                    <select id="new-labor-rate-reason" name="labor_rate_override_reason" class="form-select">
                                        <option value="">Select reason if the rate differs from policy</option>
                                        @foreach (\App\Ark\Operations\EstimatePricing\LaborRateOverrideReason::cases() as $reason)
                                            <option value="{{ $reason->value }}">{{ $reason->label() }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm mt-2">Add labor</button>
                        </form>
                    </div>
                @endif
            </div>

            <div class="card mb-3" data-job-parts>
                <div class="card-header">
                    <h2 class="card-title">Parts</h2>
                    @if ($canSeeFinancials)
                        <div class="card-actions fw-bold">{{ $money($partsCents) }}</div>
                    @endif
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part) as $line)
                        <div class="list-group-item">
                            <div class="d-flex justify-content-between gap-3">
                                <div>
                                    <div>{{ $line->description }}</div>
                                    @php
                                        $partMeta = rtrim(rtrim(number_format((float) $line->quantity, 2), '0'), '.');
                                        if ($canSeeFinancials) {
                                            $partMeta .= ' · '.$money((int) $line->unit_price_cents);
                                        }
                                        if (filled($line->part_number)) {
                                            $partMeta .= ' · '.$line->part_number;
                                        }
                                    @endphp
                                    <div class="small text-secondary">{{ $partMeta }}</div>
                                </div>
                                @if ($canSeeFinancials)
                                    <div class="text-nowrap">{{ $money((int) $line->total_cents) }}</div>
                                @endif
                            </div>
                            @if ($canEdit)
                                <form method="post" action="{{ route('operations.repair-orders.lines.update', [$repairOrder, $line]) }}" class="mt-2" data-job-part-edit="{{ $line->id }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                    <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                                    <input type="hidden" name="type" value="part">
                                    <input type="hidden" name="unit_price_override" value="1">
                                    <input type="hidden" name="pricing_mode" value="manual">
                                    <input type="hidden" name="return_to" value="job">
                                    @if ($line->vendor_id)
                                        <input type="hidden" name="vendor_id" value="{{ $line->vendor_id }}">
                                    @elseif (filled($line->vendor_name))
                                        <input type="hidden" name="vendor_name" value="{{ $line->vendor_name }}">
                                    @endif
                                    @if (filled($line->sourcing_notes))
                                        <input type="hidden" name="sourcing_notes" value="{{ $line->sourcing_notes }}">
                                    @endif
                                    @if (filled($line->part_source))
                                        <input type="hidden" name="part_source" value="{{ $line->part_source instanceof \BackedEnum ? $line->part_source->value : $line->part_source }}">
                                    @endif
                                    @if (filled($line->part_classification))
                                        <input type="hidden" name="part_classification" value="{{ $line->part_classification instanceof \BackedEnum ? $line->part_classification->value : $line->part_classification }}">
                                    @endif
                                    @if (filled($line->part_warranty_impact))
                                        <input type="hidden" name="part_warranty_impact" value="{{ $line->part_warranty_impact instanceof \BackedEnum ? $line->part_warranty_impact->value : $line->part_warranty_impact }}">
                                    @endif
                                    <input type="hidden" name="has_core" value="{{ $line->has_core ? '1' : '0' }}">
                                    <input type="hidden" name="save_old_part" value="{{ $line->save_old_part ? '1' : '0' }}">
                                    <div class="row g-2">
                                        <div class="col-12">
                                            <label class="form-label" for="part-description-{{ $line->id }}">Description</label>
                                            <input id="part-description-{{ $line->id }}" name="description" class="form-control" value="{{ $line->description }}" required>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="part-number-{{ $line->id }}">Part number</label>
                                            <input id="part-number-{{ $line->id }}" name="part_number" class="form-control" value="{{ $line->part_number }}">
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label" for="part-qty-{{ $line->id }}">Qty</label>
                                            <input id="part-qty-{{ $line->id }}" name="quantity" class="form-control" value="{{ $line->quantity }}" required>
                                        </div>
                                        @if ($canSeeFinancials)
                                            <div class="col-4">
                                                <label class="form-label" for="part-cost-{{ $line->id }}">Cost</label>
                                                <input id="part-cost-{{ $line->id }}" name="part_cost" class="form-control" value="{{ $line->part_cost_cents === null ? '' : number_format(((int) $line->part_cost_cents) / 100, 2, '.', '') }}">
                                            </div>
                                        @else
                                            <input type="hidden" name="part_cost" value="{{ $line->part_cost_cents === null ? '' : number_format(((int) $line->part_cost_cents) / 100, 2, '.', '') }}">
                                        @endif
                                        <div class="col-4">
                                            <label class="form-label" for="part-price-{{ $line->id }}">Sell</label>
                                            <input id="part-price-{{ $line->id }}" name="unit_price" class="form-control" value="{{ number_format(((int) $line->unit_price_cents) / 100, 2, '.', '') }}">
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-sm mt-2" data-job-part-save="{{ $line->id }}">Save part</button>
                                </form>
                                @if ($canDestroyLines)
                                    <form method="post" action="{{ route('operations.repair-orders.lines.destroy', [$repairOrder, $line]) }}" class="mt-2" data-job-part-remove="{{ $line->id }}">
                                        @csrf
                                        @method('DELETE')
                                        <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                        <input type="hidden" name="return_to" value="job">
                                        <button type="submit" class="btn btn-sm">Remove part</button>
                                    </form>
                                @endif
                            @endif
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No part lines on this job.</div>
                    @endforelse
                </div>
                <div class="card-body border-top">
                    <p class="text-secondary mb-2">Manual parts stay on this job. Supplier search, inventory, and catalog quotes stay on the existing repair-order parts path and do not place an order from here.</p>
                    @if ($canEdit)
                        <div class="btn-list mb-3">
                            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#parts-rail" class="btn btn-sm" data-job-parts-catalog>Open parts catalog</a>
                        </div>
                    @endif
                @if ($canEdit)
                        <form method="post" action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}" data-job-part-add>
                            @csrf
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                            <input type="hidden" name="type" value="part">
                            <input type="hidden" name="unit_price_override" value="1">
                            <input type="hidden" name="pricing_mode" value="manual">
                            <input type="hidden" name="return_to" value="job">
                            <div class="row g-2">
                                <div class="col-12">
                                    <label class="form-label" for="new-part-description">Add part</label>
                                    <input id="new-part-description" name="description" class="form-control" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="new-part-number">Part number</label>
                                    <input id="new-part-number" name="part_number" class="form-control">
                                </div>
                                <div class="col-4">
                                    <label class="form-label" for="new-part-qty">Qty</label>
                                    <input id="new-part-qty" name="quantity" class="form-control" value="1.00" required>
                                </div>
                                @if ($canSeeFinancials)
                                    <div class="col-4">
                                        <label class="form-label" for="new-part-cost">Cost</label>
                                        <input id="new-part-cost" name="part_cost" class="form-control">
                                    </div>
                                @endif
                                <div class="col-4">
                                    <label class="form-label" for="new-part-price">Sell</label>
                                    <input id="new-part-price" name="unit_price" class="form-control">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-sm mt-2">Add part</button>
                        </form>
                @endif
                </div>
            </div>

            @php
                $noteLines = $lines->where('type', \App\Ark\Operations\RepairOrders\RepairOrderLineType::Note);
                $otherLines = $lines->reject(fn ($line) => in_array($line->type, [\App\Ark\Operations\RepairOrders\RepairOrderLineType::Labor, \App\Ark\Operations\RepairOrders\RepairOrderLineType::Part, \App\Ark\Operations\RepairOrders\RepairOrderLineType::Note], true));
            @endphp
            <div class="card mb-3" data-job-notes>
                <div class="card-header">
                    <h2 class="card-title">Technician notes</h2>
                    <div class="card-actions">{{ $noteLines->count() }}</div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($noteLines as $line)
                        <div class="list-group-item" data-job-note="{{ $line->id }}">
                            <div>{{ $line->description }}</div>
                            <div class="small text-secondary">{{ $line->is_private ? 'Private note' : 'Customer-visible note' }}</div>
                        </div>
                    @empty
                        <div class="list-group-item text-secondary">No technician notes on this job.</div>
                    @endforelse
                </div>
                @if ($canEdit)
                    <div class="card-body border-top">
                        <form method="post" action="{{ route('operations.repair-orders.lines.store', $repairOrder) }}" data-job-note-add>
                            @csrf
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="repair_order_concern_id" value="{{ $concern->id }}">
                            <input type="hidden" name="type" value="note">
                            <input type="hidden" name="is_private" value="1">
                            <input type="hidden" name="return_to" value="job">
                            <label class="form-label" for="job-note-description">Add technician note</label>
                            <textarea id="job-note-description" name="description" class="form-control mb-2" rows="2" maxlength="2000" required></textarea>
                            <button type="submit" class="btn btn-sm">Save note</button>
                        </form>
                    </div>
                @endif
            </div>

            @if ($jobCanComplete)
                <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'complete' => 1]) }}" class="btn btn-primary w-100 ark-ro-job-focus__complete-link ark-ro-job-phone-complete d-md-none" data-job-open-complete>Complete job</a>
            @endif

            @if ($otherLines->isNotEmpty())
                <div class="card mb-3" data-job-other-lines>
                    <div class="card-header">
                        <h2 class="card-title">Other lines</h2>
                    </div>
                    <div class="list-group list-group-flush">
                        @foreach ($otherLines as $line)
                            <div class="list-group-item d-flex justify-content-between gap-3">
                                <div>
                                    <div>{{ $line->description }}</div>
                                    <div class="small text-secondary">{{ $line->type->staffLabel() }}</div>
                                </div>
                                @if ($canSeeFinancials)
                                    <div class="text-nowrap">{{ $money((int) $line->total_cents) }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($canSeeFinancials)
                <div class="card mb-3" data-job-subtotal>
                    <div class="card-body d-flex justify-content-between">
                        <span class="fw-bold">Job subtotal</span>
                        <span class="fw-bold">{{ $money($jobSubtotalCents) }}</span>
                    </div>
                </div>
            @endif

            <div class="card mb-3" data-job-warranty>
                <div class="card-header">
                    <h2 class="card-title">Warranty and payers</h2>
                    <div class="card-actions">{{ $concern->inheritsClassWarranty() ? 'Class warranty' : 'Override' }}</div>
                </div>
                <div class="card-body">
                    <p class="mb-2" data-job-warranty-summary>{{ $effectiveWarranty['summary'] ?? 'No warranty' }}</p>
                    <p class="text-secondary mb-2">Warranty is bookkeeping only. It does not change billing, tax, or the customer bill. Saving a claim does not approve work or record a payment.</p>
                    <p class="mb-2" data-job-warranty-claim>Claim {{ $warrantyClaimReference !== '' ? $warrantyClaimReference : 'not recorded' }}</p>
                    @if ($canEdit)
                        <div class="btn-list mb-3">
                            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-sm" data-job-payers>Open warranty and payers</a>
                        </div>
                    @endif
                    @if ($canEdit)
                        @php
                            $warrantyOverride = $concern->warrantyOverridePayload() ?? [
                                'months' => $effectiveWarranty['warranty']['months'] ?? null,
                                'miles' => $effectiveWarranty['warranty']['miles'] ?? null,
                                'covers_parts' => (bool) ($effectiveWarranty['warranty']['covers_parts'] ?? false),
                                'covers_labor' => (bool) ($effectiveWarranty['warranty']['covers_labor'] ?? false),
                                'description' => (string) ($effectiveWarranty['warranty']['description'] ?? ''),
                                'exclusions' => (string) ($effectiveWarranty['warranty']['exclusions'] ?? ''),
                                'third_party' => (bool) ($effectiveWarranty['warranty']['third_party'] ?? false),
                            ];
                        @endphp
                        @unless ($concern->inheritsClassWarranty())
                            <form method="post" action="{{ route('operations.repair-orders.concerns.warranty', [$repairOrder, $concern]) }}" class="mb-3" data-job-warranty-inherit>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <input type="hidden" name="action" value="inherit">
                                <input type="hidden" name="return_to" value="job">
                                <button type="submit" class="btn btn-sm">Restore class inheritance</button>
                            </form>
                        @endunless
                        <form method="post" action="{{ route('operations.repair-orders.concerns.warranty', [$repairOrder, $concern]) }}" data-job-warranty-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="action" value="override">
                            <input type="hidden" name="return_to" value="job">
                            <div class="row g-2 mb-2">
                                <div class="col-6">
                                    <label class="form-label" for="job-warranty-months">Months</label>
                                    <input id="job-warranty-months" type="number" min="0" name="warranty[months]" class="form-control" value="{{ $warrantyOverride['months'] }}">
                                </div>
                                <div class="col-6">
                                    <label class="form-label" for="job-warranty-miles">Miles</label>
                                    <input id="job-warranty-miles" type="number" min="0" name="warranty[miles]" class="form-control" value="{{ $warrantyOverride['miles'] }}">
                                </div>
                            </div>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="warranty[covers_parts]" value="1" @checked($warrantyOverride['covers_parts'])>
                                <span class="form-check-label">Covers parts</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="warranty[covers_labor]" value="1" @checked($warrantyOverride['covers_labor'])>
                                <span class="form-check-label">Covers labor</span>
                            </label>
                            <label class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="warranty[third_party]" value="1" @checked($warrantyOverride['third_party'])>
                                <span class="form-check-label">Third-party</span>
                            </label>
                            <label class="form-label" for="job-warranty-description">Description</label>
                            <textarea id="job-warranty-description" name="warranty[description]" class="form-control mb-2" rows="2">{{ $warrantyOverride['description'] }}</textarea>
                            <label class="form-label" for="job-warranty-exclusions">Exclusions</label>
                            <textarea id="job-warranty-exclusions" name="warranty[exclusions]" class="form-control mb-2" rows="2">{{ $warrantyOverride['exclusions'] }}</textarea>
                            <button type="submit" class="btn btn-sm">Save concern warranty</button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($canEdit)
                <div class="card mb-3" data-job-pricing>
                    <div class="card-header">
                        <h2 class="card-title">Pricing and discounts</h2>
                        <div class="card-actions">{{ $concern->billingClassLabel() }}</div>
                    </div>
                    <div class="card-body">
                        <p class="text-secondary">Standing discount {{ $money($totals->standingDiscountCents()) }}. Overrides stay on this repair order and do not change the shop price matrix.</p>
                        <form method="post" action="{{ route('operations.repair-orders.concerns.billing-posture', [$repairOrder, $concern]) }}" class="mb-3" data-job-billing-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <label class="form-label" for="job-billing-posture">Billing class</label>
                            <select id="job-billing-posture" name="billing_posture" class="form-select mb-2">
                                <option value="inherit" @selected($concern->inheritsCustomerBilling())>Use customer default</option>
                                @foreach ($billingOptions as $option)
                                    <option value="{{ $option['labor_column_key'] }}" @selected(! $concern->inheritsCustomerBilling() && $concern->effectiveBillingClassKey() === $option['labor_column_key'])>{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm">Save billing class</button>
                        </form>
                        <form method="post" action="{{ route('operations.repair-orders.concerns.financial-treatment', [$repairOrder, $concern]) }}" data-job-financial-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <label class="form-label" for="job-tax-selection">Tax</label>
                            <select id="job-tax-selection" name="financial_tax_selection" class="form-select mb-2">
                                @foreach (($financialOptions['tax_options'] ?? []) as $taxOption)
                                    <option value="{{ $taxOption['value'] }}" @selected(($financialOptions['selected_tax_value'] ?? 'inherit') === $taxOption['value'])>{{ $taxOption['label'] }}</option>
                                @endforeach
                            </select>
                            <label class="form-label" for="job-shop-fee-mode">Shop fee</label>
                            <select id="job-shop-fee-mode" name="financial_shop_fee_mode" class="form-select mb-2">
                                @foreach (($financialOptions['fee_options'] ?? []) as $feeOption)
                                    <option value="{{ $feeOption['value'] }}" @selected(($financialOptions['selected_fee_value'] ?? 'inherit') === $feeOption['value'])>{{ $feeOption['label'] }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm">Save tax and shop fee</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($canSeeFinancials)
                <div class="card mb-3" data-job-profitability>
                    <div class="card-header">
                        <h2 class="card-title">Job profitability</h2>
                    </div>
                    <div class="list-group list-group-flush">
                        <div class="list-group-item d-flex justify-content-between"><span>Parts sales</span><span>{{ $money($partsCents) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between"><span>Parts cost</span><span>{{ $unknownCost ? 'Unknown' : $money((int) $partsCostCents) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between"><span>Parts margin</span><span>{{ $unknownCost ? 'Unknown' : $money((int) $partsMarginCents) }}</span></div>
                    </div>
                </div>
            @endif

            @if ($canSeeFinancials)
                <div class="card mb-3" data-job-ro-totals>
                    <div class="card-header">
                        <h2 class="card-title">Repair order totals</h2>
                    </div>
                    <div class="list-group list-group-flush">
                        <div class="list-group-item d-flex justify-content-between"><span>Labor</span><span>{{ $money($totals->laborCents()) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between"><span>Parts</span><span>{{ $money($totals->partsCents()) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between"><span>Fees</span><span>{{ $money($totals->feesCents()) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between"><span>Discount</span><span>{{ $money($totals->standingDiscountCents()) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between"><span>Tax</span><span>{{ $money($totals->taxCents()) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between fw-bold"><span>Total</span><span>{{ $money($totals->totalCents()) }}</span></div>
                    </div>
                </div>
            @endif

            <div class="card mb-3" id="recommendation" data-job-recommendation>
                <div class="card-header">
                    <h2 class="card-title">Recommendation</h2>
                    <div class="card-actions">{{ $recommendationWorkspace['open_count'] ?? 0 }} open</div>
                </div>
                @if (($recommendationWorkspace['recommendations'] ?? collect())->isNotEmpty())
                    <div class="list-group list-group-flush" data-job-recommendation-list>
                        @foreach ($recommendationWorkspace['recommendations'] as $row)
                            <div class="list-group-item">
                                <div class="fw-medium">{{ $row['title'] }}</div>
                                <div class="small text-secondary">
                                    {{ $row['urgency_label'] }}
                                    · {{ $row['due_kind_label'] }}
                                    · {{ $row['last_decision'] ?? ($row['was_presented'] ? 'Presented' : 'Not presented') }}
                                    @if ($row['on_current_estimate'])
                                        · On this estimate
                                    @endif
                                    @if ($row['source_finding_label'])
                                        · Inspection: {{ $row['source_finding_label'] }}
                                    @endif
                                </div>
                                @if (filled($row['customer_description']))
                                    <p class="mb-2 mt-1">{{ $row['customer_description'] }}</p>
                                @endif
                                @if ($canEdit && ! $repairOrder->isTerminal())
                                    <div class="btn-list mt-2">
                                        @if (! $row['on_current_estimate'])
                                            <form method="post" action="{{ route('operations.repair-orders.recommendations.add-to-estimate', [$repairOrder, $row['id']]) }}" data-job-recommendation-add="{{ $row['id'] }}">
                                                @csrf
                                                <input type="hidden" name="return_to" value="job">
                                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                                <button type="submit" class="btn btn-sm">Add to estimate</button>
                                            </form>
                                        @endif
                                        <form method="post" action="{{ route('operations.repair-orders.recommendations.present', [$repairOrder, $row['id']]) }}" data-job-recommendation-present="{{ $row['id'] }}">
                                            @csrf
                                            <input type="hidden" name="return_to" value="job">
                                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                            <button type="submit" class="btn btn-sm">Present</button>
                                        </form>
                                        <form method="post" action="{{ route('operations.repair-orders.recommendations.decision', [$repairOrder, $row['id']]) }}" class="d-flex gap-2" data-job-recommendation-decision="{{ $row['id'] }}">
                                            @csrf
                                            <input type="hidden" name="return_to" value="job">
                                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                            <select name="decision" class="form-select form-select-sm" aria-label="Decision for {{ $row['title'] }}">
                                                <option value="approved">Authorized</option>
                                                <option value="declined">Declined</option>
                                                <option value="deferred">Deferred</option>
                                            </select>
                                            <input type="datetime-local" name="follow_up_at" class="form-control form-control-sm" aria-label="Follow-up for {{ $row['title'] }}">
                                            <button type="submit" class="btn btn-sm">Save decision</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
                @if ($canEdit)
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.recommendations.store', $repairOrder) }}" data-job-recommendation-form>
                            @csrf
                            <input type="hidden" name="return_to" value="job">
                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                            <div class="mb-3">
                                <label class="form-label" for="job-recommendation-title">Record recommendation</label>
                                <input id="job-recommendation-title" name="title" class="form-control" maxlength="180" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label" for="job-recommendation-note">Customer description</label>
                                <textarea id="job-recommendation-note" name="customer_description" class="form-control" rows="2"></textarea>
                            </div>
                            <button type="submit" class="btn btn-sm">Save recommendation</button>
                        </form>
                    </div>
                @endif
            </div>

            @php
                $reviewConcerns = $repairOrder->concerns->sortBy('position');
                $approvedReviewConcern = $reviewConcerns->first(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved);
                $reviewCounts = [
                    'all' => $reviewConcerns->count(),
                    'approved' => $reviewConcerns->filter(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved)->count(),
                    'deferred' => $reviewConcerns->filter(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Deferred)->count(),
                    'declined' => $reviewConcerns->filter(fn ($reviewConcern) => $reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Declined)->count(),
                ];
            @endphp
            <div class="card mb-3" data-job-authorization-review>
                <div class="card-header">
                    <h2 class="card-title">Authorization review</h2>
                    <div class="card-actions">{{ $reviewCounts['all'] }} {{ $reviewCounts['all'] === 1 ? 'job' : 'jobs' }}</div>
                </div>
                <div class="card-body pb-2">
                    <div class="d-flex flex-wrap gap-2" data-job-authorization-counts>
                        <span class="badge bg-secondary-lt">All {{ $reviewCounts['all'] }}</span>
                        <span class="badge bg-green-lt">Approved {{ $reviewCounts['approved'] }}</span>
                        <span class="badge bg-yellow-lt">Deferred {{ $reviewCounts['deferred'] }}</span>
                        <span class="badge bg-red-lt">Declined {{ $reviewCounts['declined'] }}</span>
                    </div>
                </div>
                <div class="list-group list-group-flush" data-job-authorization-jobs>
                    @foreach ($reviewConcerns as $reviewConcern)
                        <div class="list-group-item{{ $reviewConcern->id === $concern->id ? ' active' : '' }}" data-job-authorization-job="{{ $reviewConcern->id }}">
                            <div class="d-flex justify-content-between gap-3">
                                <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $reviewConcern]) }}" class="{{ $reviewConcern->id === $concern->id ? 'fw-bold' : '' }}" @if ($reviewConcern->id === $concern->id) aria-current="page" @endif>{{ $reviewConcern->summary }}</a>
                                @if ($canSeeFinancials)
                                    <span>{{ $money($totals->concernSubtotalCents($reviewConcern->id)) }}</span>
                                @endif
                            </div>
                            <div class="small mt-1">{{ $reviewConcern->disposition?->decisionLabel() ?? 'Draft' }}</div>
                            @if ($canEdit)
                                <form method="post" action="{{ route('operations.repair-orders.concerns.disposition', [$repairOrder, $reviewConcern]) }}" class="d-flex gap-2 mt-2" data-job-authorization-decision="{{ $reviewConcern->id }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                    <input type="hidden" name="return_to" value="job">
                                    <select name="disposition" class="form-select form-select-sm" aria-label="Decision for {{ $reviewConcern->summary }}">
                                        @foreach (\App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::cases() as $disposition)
                                            <option value="{{ $disposition->value }}" @selected($reviewConcern->disposition === $disposition)>{{ $disposition->decisionLabel() }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn btn-sm">Save decision</button>
                                </form>
                            @endif
                            @if ($reviewConcern->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Deferred)
                                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#auth" class="btn btn-sm mt-2" data-job-authorization-follow-up="{{ $reviewConcern->id }}">Set follow-up</a>
                            @endif
                        </div>
                    @endforeach
                    @if ($canSeeFinancials)
                        <div class="list-group-item d-flex justify-content-between"><span>Estimate total</span><span>{{ $money($totals->totalCents()) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between"><span>Approved subtotal</span><span data-job-approved-subtotal>{{ $money($approvedTotals->subtotalBeforeTaxCents()) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between"><span>Tax</span><span data-job-approved-tax>{{ $money($approvedTotals->taxCents()) }}</span></div>
                        <div class="list-group-item d-flex justify-content-between fw-bold"><span>Authorized total</span><span data-job-authorized-total>{{ $money($approvedTotals->totalCents()) }}</span></div>
                    @endif
                </div>
                <div class="card-body border-top">
                    <div class="subheader mb-2">Authorization history</div>
                    <div class="list-group list-group-flush mb-3" data-job-authorization-history>
                        @forelse ($repairOrder->approvalEvents as $approvalEvent)
                            <div class="list-group-item px-0">
                                <div class="fw-medium">{{ \App\Ark\Operations\Approvals\ApprovalEventStaffPresentation::headline($approvalEvent) }}</div>
                                <div class="small text-secondary">
                                    {{ $approvalEvent->source->label() }} · {{ $approvalEvent->approved_by ?: 'Customer' }} · {{ $approvalEvent->approved_at?->timezone(config('app.display_timezone'))->format('M j, g:i A') ?? 'time not recorded' }}
                                </div>
                            </div>
                        @empty
                            <div class="list-group-item px-0 small text-secondary">No customer approval has been recorded yet.</div>
                        @endforelse
                    </div>
                    <p class="text-secondary mb-2">Only approved work is released. Saving a decision does not send an estimate or record a payment.</p>
                    <div class="btn-list">
                        <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#auth" class="btn btn-sm">Open authorization workspace</a>
                        @if ($approvedReviewConcern)
                            <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $approvedReviewConcern]) }}" class="btn btn-sm btn-primary" data-job-view-approved>View approved work</a>
                        @endif
                    </div>
                </div>
            </div>

            @if ($canEdit)
                <div class="card mb-3" data-job-disposition>
                    <div class="card-header">
                        <h2 class="card-title">Authorization</h2>
                        <div class="card-actions">{{ $concern->disposition?->label() ?? 'Draft' }}</div>
                    </div>
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.concerns.disposition', [$repairOrder, $concern]) }}" data-job-disposition-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <label class="form-label" for="job-disposition">Customer decision</label>
                            <select id="job-disposition" name="disposition" class="form-select mb-2">
                                @foreach (\App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::cases() as $disposition)
                                    <option value="{{ $disposition->value }}" @selected($concern->disposition === $disposition)>{{ $disposition->decisionLabel() }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-sm">Save decision</button>
                        </form>
                    </div>
                </div>
            @endif

            @if (! $repairOrder->isTerminal() && (auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::RepairOrdersManage->value) || auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::ProductionAccess->value)))
                <div class="card mb-3" data-job-production>
                    <div class="card-header">
                        <h2 class="card-title">Job progress</h2>
                        <div class="card-actions">{{ $concern->productionStatus()->label() }}</div>
                    </div>
                    <div class="card-body">
                        <form method="post" action="{{ route('operations.repair-orders.concerns.production-status', [$repairOrder, $concern]) }}" data-job-complete-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <label class="form-label" for="job-production-status">Production status</label>
                            <select id="job-production-status" name="production_status" class="form-select mb-2">
                                @foreach (\App\Ark\Operations\RepairOrders\ScopeProductionStatus::cases() as $productionStatus)
                                    <option value="{{ $productionStatus->value }}" @selected($concern->productionStatus() === $productionStatus)>{{ $productionStatus->label() }}</option>
                                @endforeach
                            </select>
                            <div class="btn-list">
                                <button type="submit" class="btn btn-sm">Update job progress</button>
                                @if ($concern->productionStatus() !== \App\Ark\Operations\RepairOrders\ScopeProductionStatus::Completed)
                                    <button type="submit" name="production_status" value="completed" class="btn btn-sm btn-primary" data-job-complete>Complete job</button>
                                @endif
                            </div>
                            <p class="text-secondary small mb-0 mt-2">Completing this job does not close the repair order.</p>
                        </form>
                    </div>
                </div>
            @endif

            <div class="card mb-3" data-job-quality>
                <div class="card-header">
                    <h2 class="card-title">Quality check</h2>
                    <div class="card-actions">{{ $repairOrder->statusDisplayLabel() }}</div>
                </div>
                <div class="card-body">
                    <p class="mb-2">Job progress: {{ $concern->productionStatus()->label() }}. Review inspection evidence before release.</p>
                    <p class="mb-2" data-job-inspection-coverage>{{ $inspectionCoverage['posture_label'] ?? 'Inspection' }}@if (($inspectionCoverage['evidence_gap_count'] ?? 0) > 0) · {{ $inspectionCoverage['evidence_gap_count'] }} photo/doc {{ ($inspectionCoverage['evidence_gap_count'] === 1) ? 'warning' : 'warnings' }}@endif</p>
                    @if (($inspectionCoverage['evidence_gap_count'] ?? 0) > 0)
                        <p class="text-warning mb-2" data-job-evidence-gap>Missing inspection photos or documents remain flagged before release.</p>
                    @endif
                    <p class="mb-2" data-job-finding-count>{{ $recordedFindingCount }} recorded {{ $recordedFindingCount === 1 ? 'finding' : 'findings' }}</p>
                    @if ($recordedFindings->isNotEmpty())
                        <div class="list-group list-group-flush mb-3" data-job-findings>
                            @foreach ($recordedFindings as $finding)
                                <div class="list-group-item px-0">
                                    <div class="fw-medium">{{ $finding['label'] }}</div>
                                    <div class="small text-secondary">
                                        {{ $finding['category'] }}
                                        @if (filled($finding['intent']))
                                            · {{ $finding['intent'] }}
                                        @endif
                                        @if (filled($finding['measurement']))
                                            · {{ $finding['measurement'] }}
                                        @endif
                                        @if (($finding['photo_count'] ?? 0) > 0)
                                            · {{ $finding['photo_count'] }} {{ $finding['photo_count'] === 1 ? 'photo' : 'photos' }}
                                        @else
                                            · no photo
                                        @endif
                                        @if (! empty($finding['has_video']))
                                            · video
                                        @endif
                                    </div>
                                    @if (filled($finding['note'] ?? null))
                                        <p class="mb-1 mt-1">{{ $finding['note'] }}</p>
                                    @endif
                                    @if (filled($finding['first_photo_url'] ?? null))
                                        <img src="{{ $finding['first_photo_url'] }}" alt="{{ $finding['label'] }}" class="rounded mt-1" width="96" height="72" style="object-fit: cover;" data-job-finding-photo>
                                    @endif
                                    @if ($canEdit && ! $repairOrder->isTerminal())
                                        <form method="post" action="{{ route('operations.repair-orders.inspection.items.recommendations.store', [$repairOrder, $finding['id']]) }}" class="mt-2" data-job-finding-recommend="{{ $finding['id'] }}">
                                            @csrf
                                            <input type="hidden" name="return_to" value="job">
                                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                            <button type="submit" class="btn btn-sm">Record recommendation</button>
                                        </form>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if ($repairOrder->mileage_out === null)
                        <p class="text-secondary mb-2" data-job-mileage-out-required>Enter mileage out before quality check or vehicle release.</p>
                    @endif
                    <div class="btn-list mb-3">
                        <a href="{{ route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}" class="btn btn-sm">Open inspection</a>
                    </div>
                    @if ($canCloseout && ! $repairOrder->isTerminal() && in_array('quality_check', $lifecycleOptions, true))
                        <form method="post" action="{{ route('operations.repair-orders.lifecycle.update', $repairOrder) }}" data-job-quality-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                            <input type="hidden" name="status" value="quality_check">
                            <button type="submit" class="btn btn-sm">Move to quality check</button>
                        </form>
                    @endif
                </div>
            </div>

            @php
                $releaseJobs = $repairOrder->concerns->sortBy('position');
                $releaseReadyCount = $releaseJobs->filter(fn ($releaseJob) => $releaseJob->productionStatus()->value === 'completed' || $releaseJob->disposition === \App\Ark\Operations\RepairOrders\RepairOrderConcernDisposition::Approved)->count();
                $invoicePaid = $balance->hasIssuedInvoice && $balance->balanceDueCents <= 0;
            @endphp
            <div class="card mb-3 ark-vehicle-release" data-job-release>
                <div class="card-header">
                    <div>
                        <h2 class="card-title mb-0">Vehicle release</h2>
                        <div class="small text-secondary">{{ $repairOrder->statusDisplayLabel() }}</div>
                    </div>
                    <div class="card-actions">
                        <a href="{{ route('operations.repair-orders.release.show', $repairOrder) }}" class="btn btn-sm" data-job-open-release>Open vehicle release</a>
                        <a href="{{ route('operations.repair-orders.show', $repairOrder) }}" class="btn btn-sm">Back to RO #{{ $repairOrder->repair_order_id }}</a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="ark-vehicle-release__identity mb-3" data-job-release-identity>
                        <div class="fw-semibold">{{ $repairOrder->customer?->name ?? 'Customer' }}</div>
                        <div class="text-secondary">
                            {{ $vehicleLabel !== '' ? $vehicleLabel : 'Vehicle' }}
                            · {{ $repairOrder->mileage_out !== null ? number_format((int) $repairOrder->mileage_out).' mi' : ($repairOrder->mileage_in !== null ? number_format((int) $repairOrder->mileage_in).' mi' : 'Mileage not recorded') }}
                        </div>
                    </div>

                    <div class="card card-sm mb-3" data-job-release-quality>
                        <div class="card-header">
                            <h3 class="card-title">Quality control</h3>
                            <div class="card-actions">{{ $releaseReadyCount }}/{{ $releaseJobs->count() }}</div>
                        </div>
                        <div class="list-group list-group-flush">
                            @foreach ($releaseJobs as $releaseJob)
                                <a href="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $releaseJob]) }}" class="list-group-item list-group-item-action d-flex justify-content-between">
                                    <span>{{ $releaseJob->summary }}</span>
                                    <span class="small text-secondary">{{ $releaseJob->productionStatus()->label() }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <div class="card card-sm mb-3" data-job-release-invoice>
                        <div class="card-body">
                            <div class="d-flex justify-content-between gap-3">
                                <span>Invoice</span>
                                <span>{{ $invoicePaid ? 'Paid' : ($balance->hasIssuedInvoice ? 'Issued' : 'Not issued') }}</span>
                            </div>
                            @if ($canSeeFinancials)
                                <div class="d-flex justify-content-between gap-3 mt-2">
                                    <span>Balance due</span>
                                    <span class="fw-semibold">{{ $money($balance->balanceDueCents) }}</span>
                                </div>
                            @endif
                            @if ($issuedInvoice && auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::EstimatesView->value))
                                <a href="{{ route('operations.repair-orders.estimate-documents.pdf.show', [$repairOrder, $issuedInvoice]) }}" class="btn btn-sm mt-2">{{ $invoicePaid ? 'View receipt' : 'View invoice' }}</a>
                            @endif
                        </div>
                    </div>

                    <div class="card card-sm mb-3" data-job-release-pickup>
                        <div class="card-header">
                            <h3 class="card-title">Pickup checklist</h3>
                        </div>
                        <div class="list-group list-group-flush">
                            <div class="list-group-item">Customer identity confirmed</div>
                            <div class="list-group-item">Repairs reviewed with {{ $repairOrder->customer?->first_name ?: 'the customer' }}</div>
                        </div>
                        <div class="card-body">
                            <label class="form-label" for="job-release-picked-up-by">Picked up by</label>
                            <input id="job-release-picked-up-by" class="form-control" value="{{ $repairOrder->customer?->name }}" readonly>
                            <div class="small text-secondary mt-1">Advisor · {{ $advisorName ?? 'Unassigned' }}</div>
                        </div>
                    </div>

                    <p class="text-secondary">Confirm after handing over the keys. Payment and repair-order closure stay separate. Record payment in closeout before releasing the vehicle.</p>
                    @if ($repairOrder->mileage_out === null)
                        <p class="text-secondary" data-job-mileage-out-required>Enter mileage out before quality check or vehicle release.</p>
                    @endif
                    @if ($canCloseout && ! $repairOrder->isTerminal() && $closeVariants !== [])
                        <form method="post" action="{{ route('operations.repair-orders.lifecycle.update', $repairOrder) }}" data-job-release-form>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                            <input type="hidden" name="return_to" value="job">
                            <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                            <label class="form-label" for="job-release-status">Release or close</label>
                            <select id="job-release-status" name="status" class="form-select mb-2">
                                @foreach ($closeVariants as $variant)
                                    <option value="closed:{{ $variant->variant_key }}">Close · {{ $variant->name }}</option>
                                @endforeach
                            </select>
                            <label class="form-label" for="job-lost-reason">Lost reason</label>
                            <select id="job-lost-reason" name="lost_reason_key" class="form-select mb-2">
                                <option value="">Choose lost reason if closing lost</option>
                                @foreach (\App\Ark\Operations\RepairOrders\RepairOrderLostReason::options() as $option)
                                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                            <label class="form-label" for="job-lost-note">Lost reason note</label>
                            <input id="job-lost-note" name="lost_reason_note" class="form-control mb-2" maxlength="500">
                            <button type="submit" class="btn btn-primary w-100">Confirm vehicle release</button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($visitAppointment)
                <div class="card mb-3" data-job-visit>
                    <div class="card-header">
                        <h2 class="card-title">Service visit</h2>
                        <div class="card-actions">{{ $visitAppointment->status->label() }}</div>
                    </div>
                    <div class="card-body">
                        <p class="mb-2">{{ $visitAppointment->concern }}</p>
                        @if ($visitAppointment->service_location_type?->isOnSite())
                            @php
                                $visitAddress = collect($visitAppointment->service_address ?? [])->only(['line1', 'line2', 'city', 'state', 'postal_code'])->filter()->implode(', ');
                            @endphp
                            <p class="mb-2" data-job-visit-location>{{ $visitAppointment->service_location_type->label() }}@if ($visitAddress !== '') · {{ $visitAddress }}@endif</p>
                        @endif
                        <div class="list-group list-group-flush mb-3" data-job-visit-summary>
                            <div class="list-group-item px-0 d-flex justify-content-between"><span>Job progress</span><span>{{ $concern->productionStatus()->label() }}</span></div>
                            <div class="list-group-item px-0 d-flex justify-content-between"><span>Invoice</span><span>{{ $balance->hasIssuedInvoice ? 'Issued' : 'Not issued' }}</span></div>
                            @if ($canSeeFinancials)
                                <div class="list-group-item px-0 d-flex justify-content-between"><span>Balance due</span><span>{{ $money($balance->balanceDueCents) }}</span></div>
                            @endif
                            <div class="list-group-item px-0 d-flex justify-content-between"><span>Repair order</span><span>{{ $repairOrder->statusDisplayLabel() }}</span></div>
                        </div>
                        <p class="text-secondary">Completing the visit does not close the repair order. Payment recording stays on this job and does not create a new charge.</p>
                        <div class="btn-list mb-3">
                            <a href="{{ route('operations.appointments.show', $visitAppointment) }}" class="btn btn-sm">Open appointment</a>
                            <a href="{{ route('operations.appointments.index') }}" class="btn btn-sm">Schedule</a>
                            @if ($canSeeFinancials)
                                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#financial-rail" class="btn btn-sm">Open payment workspace</a>
                            @endif
                        </div>
                        @if ($visitAppointment->status->isUpcoming())
                            <form method="post" action="{{ route('operations.appointments.status', $visitAppointment) }}" class="mb-3" data-job-visit-check-in>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="arrived">
                                <input type="hidden" name="redirect" value="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}">
                                <button type="submit" class="btn btn-sm">Check in</button>
                            </form>
                        @endif
                        @if ($visitAppointment->status->isActive())
                            <form method="post" action="{{ route('operations.appointments.status', $visitAppointment) }}" data-job-visit-complete-form>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="completed">
                                <input type="hidden" name="redirect" value="{{ route('operations.repair-orders.jobs.show', [$repairOrder, $concern]) }}">
                                <button type="submit" class="btn btn-sm">Complete visit</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endif

            <div class="card mb-3" data-job-closeout>
                <div class="card-header">
                    <h2 class="card-title">Closeout</h2>
                </div>
                <div class="list-group list-group-flush">
                    <div class="list-group-item d-flex justify-content-between"><span>Status</span><span>{{ $repairOrder->statusDisplayLabel() }}</span></div>
                    <div class="list-group-item d-flex justify-content-between"><span>Invoice</span><span>{{ $balance->hasIssuedInvoice ? 'Issued' : 'Not issued' }}</span></div>
                    @if ($canSeeFinancials)
                        <div class="list-group-item d-flex justify-content-between"><span>Balance due</span><span>{{ $money($balance->balanceDueCents) }}</span></div>
                    @endif
                </div>
                <div class="card-body">
                    <div class="btn-list mb-3">
                        @if (auth()->user()?->can(\App\Ark\Runtime\Authorization\ArkCapability::EstimatesView->value))
                            <a href="{{ route('operations.repair-orders.estimate.pdf', $repairOrder) }}" class="btn btn-sm" data-job-print-estimate>Print estimate</a>
                            @if ($issuedInvoice)
                                <a href="{{ route('operations.repair-orders.estimate-documents.pdf.show', [$repairOrder, $issuedInvoice]) }}" class="btn btn-sm" data-job-print-invoice>Print invoice</a>
                            @endif
                        @endif
                        @if ($canEdit)
                            <a href="{{ route('operations.repair-orders.portal-preview', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}" class="btn btn-sm" data-job-customer-preview>Customer preview</a>
                        @endif
                        @if ($canSeeFinancials)
                            <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#financial-rail" class="btn btn-sm">Open payment workspace</a>
                        @endif
                    </div>
                    @if ($canCloseout && ! $repairOrder->isTerminal())
                        @unless ($balance->hasIssuedInvoice)
                            <form method="post" action="{{ route('operations.repair-orders.deposit.update', $repairOrder) }}" class="mb-3" data-job-deposit-form>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <input type="hidden" name="{{ \App\Ark\Operations\Financial\FinancialSubmissionIntentGate::FIELD }}" value="{{ $financialIntent }}">
                                <input type="hidden" name="payment_method" value="cash">
                                <input type="hidden" name="deposit_confirmed" value="1">
                                <input type="hidden" name="return_to" value="job">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <label class="form-label" for="job-deposit-amount">Record cash deposit</label>
                                <input id="job-deposit-amount" name="amount" class="form-control mb-2" inputmode="decimal" required>
                                <button type="submit" class="btn btn-sm">Record deposit</button>
                            </form>
                            <form method="post" action="{{ route('operations.repair-orders.invoice.store', $repairOrder) }}" class="mb-3" data-job-invoice-form>
                                @csrf
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <input type="hidden" name="return_to" value="job">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <button type="submit" class="btn btn-sm">Issue invoice</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('operations.repair-orders.payment.update', $repairOrder) }}" class="mb-3" data-job-payment-form>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <input type="hidden" name="{{ \App\Ark\Operations\Financial\FinancialSubmissionIntentGate::FIELD }}" value="{{ $financialIntent }}">
                                <input type="hidden" name="payment_method" value="cash">
                                <input type="hidden" name="return_to" value="job">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <label class="form-label" for="job-payment-amount">Record cash payment</label>
                                <input id="job-payment-amount" name="amount" class="form-control mb-2" inputmode="decimal" required>
                                <button type="submit" class="btn btn-sm">Record payment</button>
                            </form>
                            <form method="post" action="{{ route('operations.repair-orders.refund.store', $repairOrder) }}" class="mb-3" data-job-refund-form>
                                @csrf
                                <input type="hidden" name="return_to" value="job">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <label class="form-label" for="job-refund-amount">Record refund</label>
                                <input id="job-refund-amount" name="amount" class="form-control mb-2" inputmode="decimal" required>
                                <button type="submit" class="btn btn-sm">Record refund</button>
                            </form>
                        @endunless
                        @if ($lifecycleOptions !== [])
                            <form method="post" action="{{ route('operations.repair-orders.lifecycle.update', $repairOrder) }}" data-job-lifecycle-form>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="opened_estimate_version" value="{{ $estimateVersion }}">
                                <label class="form-label" for="job-lifecycle-status">Move status</label>
                                <input type="hidden" name="return_to" value="job">
                                <input type="hidden" name="concern_id" value="{{ $concern->id }}">
                                <select id="job-lifecycle-status" name="status" class="form-select mb-2">
                                    @foreach ($lifecycleOptions as $statusSlug)
                                        <option value="{{ $statusSlug }}">{{ \App\Ark\Operations\RepairOrders\RepairOrderStatus::tryFrom($statusSlug)?->label() ?? $statusSlug }}</option>
                                    @endforeach
                                    @foreach ($closeVariants as $variant)
                                        <option value="closed:{{ $variant->variant_key }}">Close · {{ $variant->name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-sm">Update status</button>
                            </form>
                        @endif
                    @endif
                </div>
            </div>

            <div class="card mb-3" data-job-workflow>
                <div class="card-header">
                    <h2 class="card-title">Continue on this repair order</h2>
                </div>
                <div class="list-group list-group-flush">
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.inspection.show', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}">Inspection</a>
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#recommendations">Recommendations</a>
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#auth">Approvals</a>
                    @if ($canEdit)
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#builder">Estimate, parts catalog, deposits, payments, and invoice</a>
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#parts-rail">Parts catalog</a>
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#builder">Labor guide</a>
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}">Warranty and payers</a>
                    @endif
                    @if ($canUseTimeClock)
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.time-clock.index') }}">Time Clock</a>
                    @endif
                    @if ($canEdit)
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.canned-jobs.index') }}">Canned jobs</a>
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.portal-preview', [$repairOrder, 'return_to' => 'job', 'concern_id' => $concern->id]) }}">Customer preview</a>
                        <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#portal">Send estimate</a>
                    @endif
                    <a class="list-group-item list-group-item-action" href="{{ route('operations.repair-orders.show', $repairOrder) }}#history">History</a>
                </div>
            </div>

            <div class="btn-list">
                <a href="{{ route('operations.repair-orders.show', $repairOrder) }}#concern-{{ $concern->id }}" class="btn" data-job-return-ro>Return to RO</a>
                <a href="{{ \App\Ark\Operations\Workboard\ShopBoardReturn::url() }}" class="btn btn-primary" data-job-return-board>Return to Shop Board</a>
            </div>
            @unless (request()->boolean('complete'))
                <script>
                    (() => {
                        const job = document.currentScript.closest('[data-ro-job]');
                        const toggle = job.querySelector('[data-job-more-toggle]');
                        const scoped = ['data-job-details', 'data-job-technician', 'data-job-production', 'data-job-labor', 'data-job-parts', 'data-job-other-lines', 'data-job-notes', 'data-job-recommendation', 'data-job-disposition', 'data-job-mileage'];
                        const reveal = (card, open) => card?.toggleAttribute('data-job-revealed', open);
                        const show = (open) => {
                            scoped.forEach((name) => reveal(job.querySelector(':scope > [' + name + ']'), open));
                            job.toggleAttribute('data-job-more', open);
                            toggle?.setAttribute('aria-expanded', String(open));
                            if (toggle) toggle.textContent = open ? 'Hide more job actions' : 'More job actions';
                        };
                        const phone = window.matchMedia('(max-width: 767.98px)');
                        const form = job.querySelector('[data-job-note-add]');
                        const slot = job.querySelector('[data-job-note-slot]');
                        const home = form?.parentElement;
                        const field = form?.querySelector('textarea');
                        const dictation = () => document.querySelector('[data-native-repair-dictation]');
                        // One note form serves both layouts, so dictation attached to it follows.
                        const place = () => {
                            if (! form || ! slot) return;
                            const target = phone.matches ? slot : home;
                            if (form.parentElement !== target) {
                                const attached = dictation();
                                target.append(form);
                                if (attached) form.after(attached);
                            }
                            home.hidden = phone.matches;
                        };
                        const openNotes = () => {
                            place();
                            slot.hidden = false;
                            requestAnimationFrame(() => {
                                field.scrollIntoView({ block: 'center', behavior: 'instant' });
                                field.focus({ preventScroll: true });
                            });
                        };
                        const follow = () => {
                            const target = location.hash.length > 1 ? document.getElementById(location.hash.slice(1)) : null;
                            if (target && target === field && slot && phone.matches) return openNotes();
                            const card = target?.closest('[data-ro-job] > *');
                            if (card && ! card.matches('[data-job-focus]')) {
                                reveal(card, true);
                                requestAnimationFrame(() => {
                                    target.scrollIntoView({ block: 'center', behavior: 'instant' });
                                    if (target.matches('textarea, input, select')) target.focus({ preventScroll: true });
                                });
                            }
                        };
                        toggle?.addEventListener('click', () => show(! job.hasAttribute('data-job-more')));
                        job.querySelector('[data-job-more-open]')?.addEventListener('click', () => {
                            show(true);
                            job.querySelector(':scope > [data-job-revealed]')?.scrollIntoView({ block: 'start' });
                        });
                        job.querySelector('[data-job-note-open]')?.addEventListener('click', (event) => {
                            if (! form || ! slot) return;
                            event.preventDefault();
                            if (slot.hidden || ! field.value) {
                                if (! slot.hidden && ! dictation()?.open) slot.hidden = true; else openNotes();
                            } else openNotes();
                        });

                        const dictate = job.querySelector('[data-job-dictate]');
                        const Speech = window.SpeechRecognition || window.webkitSpeechRecognition;
                        const native = () => !! document.querySelector('meta[name="ark-native-dictation-url"]');
                        let listening = null;
                        const offerDictation = () => { if (dictate && form) dictate.hidden = ! (native() || Speech); };
                        dictate?.addEventListener('click', () => {
                            place();
                            slot.hidden = false;
                            const attached = dictation();
                            if (attached) {
                                attached.open = true;
                                requestAnimationFrame(() => attached.scrollIntoView({ block: 'center', behavior: 'instant' }));
                                return;
                            }
                            if (native()) return window.location.assign(document.querySelector('meta[name="ark-native-dictation-url"]').content);
                            if (listening) return listening.stop();
                            const label = dictate.querySelector('span');
                            listening = new Speech();
                            listening.lang = document.documentElement.lang || 'en-US';
                            listening.continuous = true;
                            listening.onresult = (event) => {
                                const heard = Array.from(event.results).slice(event.resultIndex).map((result) => result[0].transcript.trim()).join(' ');
                                field.value = [field.value.trim(), heard].filter(Boolean).join(' ');
                                field.dispatchEvent(new Event('input', { bubbles: true }));
                            };
                            listening.onend = listening.onerror = () => { listening = null; label.textContent = 'Dictate'; dictate.removeAttribute('aria-pressed'); };
                            listening.start();
                            label.textContent = 'Stop';
                            dictate.setAttribute('aria-pressed', 'true');
                            openNotes();
                        });

                        const clock = job.querySelector('[data-job-clock]');
                        if (clock) {
                            const started = Date.now() - Number(clock.dataset.jobClock) * 1000;
                            const pad = (n) => String(n).padStart(2, '0');
                            setInterval(() => {
                                const s = Math.floor((Date.now() - started) / 1000);
                                clock.textContent = `${pad(Math.floor(s / 3600))}:${pad(Math.floor(s / 60) % 60)}:${pad(s % 60)}`;
                            }, 1000);
                        }

                        window.addEventListener('hashchange', follow);
                        phone.addEventListener('change', place);
                        if (job.hasAttribute('data-job-editing')) reveal(job.querySelector('[data-job-details]'), true);
                        offerDictation();
                        place();
                        follow();
                        window.addEventListener('load', () => { offerDictation(); place(); follow(); }, { once: true });
                    })();
                </script>
            @endunless
        </div>
        @include('operations.repair-orders.partials.repair-order-persistent-footer', [
            'repairOrder' => $repairOrder,
            'dockPrimaryAction' => $jobCanComplete ? ['href' => route('operations.repair-orders.jobs.show', [$repairOrder, $concern, 'complete' => 1]), 'label' => 'Complete job', 'hook' => 'data-job-dock-complete'] : null,
        ])
    </x-tabler.page>
</x-operations.app>
