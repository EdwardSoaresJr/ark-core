<x-operations.app title="Appointment" ui="tabler">
    @php
        $appointmentLengthMinutes = max(
            15,
            (int) \App\Ark\Operations\Settings\ShopDisplayTimezone::present($appointment->starts_at)
                ->diffInMinutes(\App\Ark\Operations\Settings\ShopDisplayTimezone::present($appointment->ends_at)),
        );
        $customerPhone = \App\Ark\Operations\PhoneNumber::display($appointment->displayPhone()) ?: $appointment->displayPhone();
        $customerEmail = $appointment->displayEmail();
        $visitConcern = $appointment->repairOrder?->concerns()->orderBy('position')->first();
        $vehicleTitle = $appointment->vehicle
            ? trim($appointment->vehicle->year.' '.$appointment->vehicle->make.' '.$appointment->vehicle->model)
            : 'Vehicle not set yet';
        $addressParts = collect($appointment->service_address ?? []);
        $visitAddress = $addressParts->only(['line1', 'line2', 'city', 'state', 'postal_code'])->filter()->implode(', ');
        $streetLine = $addressParts->only(['line1', 'line2'])->filter()->implode(', ');
        $cityLine = collect([$addressParts->get('city'), $addressParts->only(['state', 'postal_code'])->filter()->implode(' ')])->filter()->implode(', ');
        $startsLabel = \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->starts_at, 'D, M j, Y');
        $shortDay = \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->starts_at, 'D, M j');
        $timeLabel = \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->starts_at, 'g:i A').'–'.\App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->ends_at, 'g:i A');
        $visitOpen = request()->boolean('visit');
        $upcoming = $appointment->status->isUpcoming();
        $arrived = $appointment->status === \App\Ark\Operations\Appointments\AppointmentStatus::Arrived;
        $tripOpen = $visitOpen && request()->boolean('trip') && $upcoming;
        $onSite = (bool) $appointment->service_location_type?->isOnSite();
        $resourceLabel = $appointment->serviceTruck?->name ?? $appointment->workstation?->name;
        $resourceIcon = $appointment->serviceTruck || ($onSite && ! $appointment->workstation) ? 'truck' : 'building';
        $assignedLabel = $resourceLabel ?? 'Bay or truck unassigned';
        $personLabel = $appointment->technician?->name ?? $appointment->advisor?->name ?? 'Unassigned';
        $isAssigned = $upcoming && ($appointment->service_truck_id || $appointment->workstation_id || $appointment->technician_user_id);
        $statusText = $isAssigned ? 'Assigned' : $appointment->status->label();
        $statusTone = match (true) {
            (bool) $isAssigned, $arrived => 'success',
            $upcoming => 'info',
            in_array($appointment->status->value, ['no_show', 'canceled'], true) => 'danger',
            default => 'neutral',
        };
        $visitSteps = ['travel' => ['Travel', 'car'], 'arrival' => ['Arrival', 'map-pin'], 'checkin' => ['Check-in', 'list-check'], 'service' => ['Service', 'tool']];
        $visitStep = $upcoming ? 'travel' : ($appointment->repair_order_id ? 'service' : 'arrival');
        $mapsUrl = $visitAddress !== ''
            ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($visitAddress)
            : null;
        $callUrl = filled($customerPhone) ? 'tel:'.preg_replace('/\D+/', '', $customerPhone) : null;
        $textUrl = $appointment->customer_id && filled($customerPhone) ? route('operations.customers.show', $appointment->customer_id).'?compose=text#customer-communication' : null;
        $detailUrl = route('operations.appointments.show', $appointment);
        $visitUrl = route('operations.appointments.show', [$appointment, 'visit' => 1]);
        $editUrl = route('operations.appointments.show', [$appointment, 'edit' => 1]).'#appointment-editor';
        $assignUrl = route('operations.appointments.assign.show', $appointment);
        $scheduleUrl = route('operations.appointments.index', ['day' => \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->starts_at, 'Y-m-d'), 'view' => 'day']);
        $roUrl = $appointment->repairOrder ? route('operations.repair-orders.show', $appointment->repairOrder) : null;
        $jobUrl = $appointment->repairOrder && $visitConcern ? route('operations.repair-orders.jobs.show', [$appointment->repairOrder, $visitConcern]) : null;
        $pageTitle = $visitOpen ? ($arrived ? 'Arrived on site' : ($tripOpen ? 'On the way' : ($onSite ? 'Mobile service visit' : 'Start service visit'))) : 'Appointment details';
        $canCancel = $appointment->status !== \App\Ark\Operations\Appointments\AppointmentStatus::Canceled;
        $visitLeads = $onSite && $upcoming;
    @endphp

    <x-tabler.page layout="focused" :title="$pageTitle">
        <div class="ark-flow" data-appointment>
            <x-tabler.heading :title="$pageTitle" :level="2" :back-url="$visitOpen ? $detailUrl : $scheduleUrl" :back-label="$visitOpen ? 'Appointment details' : 'Service Schedule'">
                <x-slot:menu>
                    <x-tabler.menu label="Appointment actions">
                        @if ($visitOpen)
                            @if ($upcoming && $mapsUrl && ! $appointment->repair_order_id)
                                <a href="{{ $intakeUrl }}" data-appointment-check-in><x-tabler.icon name="list-check" />Check In / Create RO</a>
                            @endif
                            @if ($upcoming && $roUrl)
                                <a href="{{ $roUrl }}"><x-tabler.icon name="file-text" />Open RO</a>
                            @endif
                            <a href="{{ $detailUrl }}"><x-tabler.icon name="calendar" />Appointment details</a>
                        @else
                            <a href="{{ $editUrl }}"><x-tabler.icon name="pencil" />Reschedule or edit</a>
                            @if ($canCancel)
                                <a href="{{ $assignUrl }}"><x-tabler.icon name="users" />Reassign</a>
                            @endif
                            @if ($upcoming)
                                <form method="POST" action="{{ route('operations.appointments.status', $appointment) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="arrived">
                                    <button type="submit"><x-tabler.icon name="map-pin" />Mark arrived</button>
                                </form>
                            @endif
                            @if (! $upcoming && $appointment->status->isActive())
                                <a href="{{ $visitUrl }}"><x-tabler.icon name="car" />Start service visit</a>
                            @endif
                            @if ($appointment->customer_id)
                                <a href="{{ route('operations.customers.show', $appointment->customer_id) }}"><x-tabler.icon name="user" />Customer</a>
                            @endif
                            <a href="{{ route('operations.index') }}"><x-tabler.icon name="layout-grid" />Shop Board</a>
                        @endif
                    </x-tabler.menu>
                </x-slot:menu>
            </x-tabler.heading>

            @if (session('status'))
                <x-tabler.notice tone="success" role="status">{{ session('status') }}</x-tabler.notice>
            @endif
            @if (session('schedule_warnings'))
                <x-tabler.notice tone="warning" role="status">
                    @foreach ((array) session('schedule_warnings') as $warning)
                        <div>{{ $warning }}</div>
                    @endforeach
                </x-tabler.notice>
            @endif
            @if (session('error'))
                <x-tabler.notice tone="danger" role="alert">{{ session('error') }}</x-tabler.notice>
            @endif

            @if ($visitOpen)
                <div class="ark-panels" data-appointment-visit>
                    @if ($arrived)
                        <x-tabler.notice tone="success" role="status" :title="$appointment->arrived_at ? 'Arrived at '.\App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->arrived_at, 'g:i A') : 'Arrival time not recorded'">Travel time not recorded</x-tabler.notice>
                    @elseif ($tripOpen)
                        <x-tabler.panel>
                            <x-tabler.row :icon="$resourceIcon" :title="$appointment->displayName().' · '.$vehicleTitle" :detail="$assignedLabel.' · '.$personLabel" />
                        </x-tabler.panel>
                    @else
                        <x-tabler.panel>
                            <x-tabler.row icon="car" :title="$vehicleTitle">
                                <span class="ark-row__detail">{{ $appointment->concern }}@if ($onSite) <x-tabler.badge tone="warning">Mobile</x-tabler.badge>@endif</span>
                                <x-slot:end><x-tabler.badge :tone="$statusTone">{{ $statusText }}</x-tabler.badge></x-slot:end>
                            </x-tabler.row>
                            <div class="ark-pair ark-pair--compact">
                                <div><x-tabler.icon name="clock" />{{ $shortDay }} · {{ $timeLabel }}</div>
                            </div>
                            <div class="ark-pair ark-pair--compact">
                                <div><x-tabler.icon :name="$resourceIcon" />{{ $assignedLabel }} · {{ $personLabel }}</div>
                            </div>
                        </x-tabler.panel>
                    @endif

                    <x-tabler.steps :steps="$visitSteps" :current="$visitStep" label="Service visit steps" />

                    @if ($arrived)
                        <x-tabler.panel :title="$appointment->displayName()" icon="user">
                            @include('operations.appointments.partials.visit-address')
                            @include('operations.appointments.partials.visit-access')
                            @include('operations.appointments.partials.visit-contact')
                        </x-tabler.panel>
                        <x-tabler.panel>
                            <x-tabler.row icon="car" :title="$vehicleTitle" :detail="$appointment->concern">
                                <span class="ark-row__detail">{{ $shortDay }} · {{ $timeLabel }}</span>
                            </x-tabler.row>
                            <div class="ark-note border-top">
                                <span class="ark-note__label">Notes</span>
                                <span @class(['ark-note__text', 'ark-note__text--empty' => ! $appointment->notes])>{{ $appointment->notes ?: 'Notes not recorded' }}</span>
                            </div>
                        </x-tabler.panel>
                    @else
                        <x-tabler.panel :title="$tripOpen ? null : 'Trip to '.$appointment->displayName()" icon="navigation">
                            @include('operations.appointments.partials.visit-address')
                            @if ($mapsUrl)
                                <a href="{{ $mapsUrl }}" class="ark-visit-map" target="_blank" rel="noopener noreferrer"><x-tabler.icon name="map-pin" /><span>Open map</span></a>
                            @else
                                <div class="ark-visit-map ark-visit-map--empty"><x-tabler.icon name="map-pin" /><span>Map not recorded</span></div>
                            @endif
                            <div class="ark-pair ark-pair--compact">
                                <div><x-tabler.icon name="clock" />Travel time not recorded</div>
                                <div><x-tabler.icon name="navigation" />ETA not recorded</div>
                            </div>
                            @include('operations.appointments.partials.visit-access')
                            @if ($tripOpen && $appointment->concern)
                                <div class="ark-note border-top">
                                    <span class="ark-note__label">Customer concern</span>
                                    <span class="ark-note__text">{{ $appointment->concern }}</span>
                                </div>
                            @endif
                            @include('operations.appointments.partials.visit-contact')
                        </x-tabler.panel>
                    @endif

                    @if ($upcoming)
                        <form id="visit-arrive" method="POST" action="{{ route('operations.appointments.status', $appointment) }}" hidden>
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="arrived">
                            <input type="hidden" name="redirect" value="{{ $visitUrl }}">
                        </form>
                    @endif
                    <div class="ark-flow__bar">
                        @if ($upcoming && $mapsUrl)
                            @if ($tripOpen)
                                <a href="{{ $mapsUrl }}" class="btn ark-flow__bar-alt" target="_blank" rel="noopener noreferrer"><x-tabler.icon name="navigation" />Navigate</a>
                                <button type="submit" form="visit-arrive" class="btn btn-primary">Mark arrived</button>
                            @else
                                <a href="{{ route('operations.appointments.show', [$appointment, 'visit' => 1, 'trip' => 1]) }}" class="btn btn-primary"><x-tabler.icon name="navigation" />Start trip &amp; navigate</a>
                                <div class="ark-flow__bar-note">Already on site? <button type="submit" form="visit-arrive">Mark arrived</button></div>
                            @endif
                        @elseif ($upcoming)
                            @unless ($appointment->repair_order_id)
                                <a href="{{ $intakeUrl }}" class="btn ark-flow__bar-alt" data-appointment-check-in>Check In / Create RO</a>
                            @endunless
                            <button type="submit" form="visit-arrive" class="btn btn-primary">Mark arrived</button>
                        @elseif (! $appointment->repair_order_id)
                            <a href="{{ $intakeUrl }}" class="btn btn-primary" data-appointment-check-in>{{ $arrived ? 'Check in vehicle' : 'Check In / Create RO' }}</a>
                        @elseif ($roUrl)
                            <a href="{{ $roUrl }}" class="btn ark-flow__bar-alt">Open RO</a>
                            <a href="{{ route('operations.repair-orders.visit.diagnosis', $appointment->repairOrder) }}" class="btn btn-primary">Diagnosis</a>
                        @endif
                    </div>
                </div>
            @endif

            @unless ($visitOpen)
            <div class="ark-panels" data-appointment-summary>
                <x-tabler.panel data-appointment-detail>
                    <x-tabler.row icon="car" :title="$vehicleTitle">
                        <span class="ark-row__detail">{{ \Illuminate\Support\Str::limit($appointment->concern, 80) }}@if ($onSite) <x-tabler.badge tone="warning">Mobile</x-tabler.badge>@endif</span>
                        @unless ($appointment->vehicle)
                            <span class="ark-row__detail">Add when they arrive - use Reschedule or edit.</span>
                        @endunless
                        <x-slot:end><x-tabler.badge :tone="$statusTone" :icon="$isAssigned ? 'check' : null">{{ $statusText }}</x-tabler.badge></x-slot:end>
                    </x-tabler.row>
                    <div class="ark-pair ark-pair--compact">
                        <div><x-tabler.icon name="calendar" />{{ $startsLabel }}</div>
                        <div><x-tabler.icon name="clock" />{{ $timeLabel }}</div>
                    </div>
                    <div class="ark-pair ark-pair--compact">
                        <div><x-tabler.icon :name="$resourceIcon" />{{ $assignedLabel }}</div>
                        <div><x-tabler.icon name="user" />{{ $personLabel }}</div>
                    </div>
                </x-tabler.panel>

                <x-tabler.panel data-appointment-customer>
                    <x-slot:heading>Customer & location</x-slot:heading>
                    <div class="ark-iconline ark-iconline--first">
                        <x-tabler.icon name="user" />
                        <div>
                            <strong>@if ($appointment->customer_id)<a href="{{ route('operations.customers.show', $appointment->customer_id) }}" class="text-reset text-decoration-none">{{ $appointment->displayName() }}</a>@else{{ $appointment->displayName() }}@endif</strong>
                            @if (filled($customerPhone) || filled($customerEmail))
                                <span class="ark-iconline__detail">{{ collect([$customerPhone, $customerEmail])->filter()->implode(' · ') }}</span>
                            @endif
                            @if ($appointment->customer_id === null)
                                <span class="ark-iconline__detail text-warning fw-bold">Not linked to a customer yet</span>
                            @endif
                        </div>
                    </div>
                    @include('operations.appointments.partials.visit-address')
                    @include('operations.appointments.partials.visit-contact', ['withNavigate' => true])
                    @if (! $appointment->customer_id && filled($createCustomerUrl ?? null))
                        <div class="ark-actions"><a href="{{ $createCustomerUrl }}" class="btn"><x-tabler.icon name="plus" />Create Customer</a></div>
                    @endif
                </x-tabler.panel>

                <x-tabler.panel title="Service notes" icon="notes" data-appointment-notes>
                    <div class="ark-note">
                        <span class="ark-note__label">Customer concern</span>
                        <span class="ark-note__text">{{ $appointment->concern }}</span>
                    </div>
                    <div class="ark-note">
                        <span class="ark-note__label">Access notes</span>
                        <span @class(['ark-note__text', 'ark-note__text--empty' => ! $appointment->notes])>{{ $appointment->notes ?: 'Access notes not recorded' }}</span>
                    </div>
                </x-tabler.panel>

                @if ($canCancel)
                    <div class="ark-actions ark-actions--flush" data-appointment-detail-actions>
                        <a href="{{ $editUrl }}" class="btn"><x-tabler.icon name="calendar" />Reschedule</a>
                        <a href="{{ $assignUrl }}" class="btn"><x-tabler.icon name="users" />Reassign</a>
                    </div>
                @endif

                <div class="ark-flow__bar" data-appointment-actions>
                    @if ($upcoming)
                        <a href="{{ $visitUrl }}" @class(['btn', 'btn-primary order-2' => $visitLeads, 'ark-flow__bar-alt' => ! $visitLeads]) data-appointment-start-visit>Start service visit</a>
                    @elseif ($jobUrl)
                        <a href="{{ $jobUrl }}" class="btn ark-flow__bar-alt" data-appointment-view-job>View job</a>
                    @endif
                    @if (! $appointment->repair_order_id)
                        <a href="{{ $intakeUrl }}" @class(['btn btn-primary', 'ark-flow__bar-alt' => $visitLeads]) data-appointment-check-in>Check In / Create RO</a>
                    @elseif ($roUrl)
                        <a href="{{ $roUrl }}" @class(['btn', 'btn-primary' => ! $visitLeads, 'ark-flow__bar-alt' => $visitLeads])>Open RO</a>
                    @endif
                </div>

                <x-tabler.panel>
                    <div class="ark-strip border-top-0" data-appointment-status>
                        <x-tabler.icon name="info-circle" />
                        <span>{{ $appointment->status->label() }} · {{ \App\Ark\Operations\Appointments\AppointmentSlotMinutes::durationLabel($appointmentLengthMinutes) }}@if ($appointment->estimated_labor_hours) · {{ $appointment->estimated_labor_hours }}h reserved labor @endif</span>
                    </div>
                    <ul class="ark-lines">
                        <li><span>Advisor</span><strong>{{ $appointment->advisor?->name ?? '-' }}</strong></li>
                        @if ($appointment->bookingRequest || $onSite)
                            <li data-appointment-booking-origin>
                                <span>{{ $appointment->bookingRequest ? ($appointment->bookingRequest->mode === \App\Ark\Operations\Booking\BookingMode::Instant ? 'Booked Online' : 'Online Request') : 'Service location' }}</span>
                                @if ($onSite)<strong>{{ $appointment->service_location_type->label() }}</strong>@endif
                            </li>
                        @endif
                    </ul>
                    @if (! $appointment->repair_order_id && $arrived)
                        <div class="ark-panel__foot">Customer arrived. Use Check In to open the repair order.</div>
                    @endif
                    @if ($appointment->repair_order_id && ! $visitConcern)
                        <div class="ark-panel__foot" data-appointment-no-job>This repair order has no job yet. Open RO to add work.</div>
                    @endif
                </x-tabler.panel>

            @if ($appointment->status !== App\Ark\Operations\Appointments\AppointmentStatus::Canceled && ($emailCanSend ?? false))
                <div class="card" data-appointment-email-confirmation>
                    <div class="card-body p-2 p-md-3">
                        <div class="fw-medium mb-1">Email Confirmation</div>
                        <form method="POST" action="{{ route('operations.appointments.email.confirmation', $appointment) }}" class="d-flex flex-column gap-2">
                            @csrf
                            <label class="form-check mb-0">
                                <input class="form-check-input" type="radio" name="recipient" value="default" checked>
                                <span class="form-check-label small">Booking Email: {{ $emailDefault }}</span>
                            </label>
                            @if ($suggestedRecipient ?? null)
                                <label class="form-check mb-0" data-suggested-recipient>
                                    <input class="form-check-input" type="radio" name="recipient" value="suggested">
                                    <span class="form-check-label small">Suggested Scheduling Contact: {{ $suggestedRecipient->emailPreview() }}</span>
                                </label>
                            @endif
                            <div><button type="submit" class="btn btn-outline-primary btn-sm">Email Confirmation</button></div>
                        </form>
                    </div>
                </div>
            @endif

            @if ($appointment->status !== App\Ark\Operations\Appointments\AppointmentStatus::Canceled)
                <details class="card" @if ($openCommsPrompt ?? false) open @endif data-appointment-sms>
                    <summary class="card-body p-2 p-md-3 fw-medium">Customer Text - Confirmation &amp; Reminders</summary>
                    <div class="card-body p-2 p-md-3 d-flex flex-column gap-3">
                        <div class="small text-secondary">
                            Texts go through Conversation (same as Hub). Nothing sends until you choose - confirmation is one click; reminders only fire if you opt in below.
                        </div>

                        @if (! ($smsCanSend ?? false))
                            <div class="alert alert-warning mb-0">{{ $smsBlockReason ?? 'Cannot text this customer yet.' }}</div>
                        @else
                            <div>
                                <div class="subheader mb-2">Confirmation</div>
                                @if ($appointment->confirmation_sms_sent_at)
                                    <div class="small text-secondary">
                                        Sent {{ \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->confirmation_sms_sent_at, 'M j · g:i A') }}.
                                    </div>
                                @else
                                    @if ($confirmationPreview)
                                        <div class="border rounded p-2 small mb-2">{{ $confirmationPreview }}</div>
                                    @endif
                                    <form method="POST" action="{{ route('operations.appointments.sms.confirmation', $appointment) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-outline-primary">
                                            <x-tabler.icon name="message" />
                                            Send Confirmation SMS
                                        </button>
                                    </form>
                                @endif
                            </div>

                            <form method="POST" action="{{ route('operations.appointments.sms.reminders', $appointment) }}" class="border-top pt-3">
                                @csrf
                                @method('PATCH')
                                <div class="subheader mb-2">Reminders (Opt In)</div>
                                <label class="form-check">
                                    <input type="checkbox" name="reminder_day_before" value="1" class="form-check-input" @checked(old('reminder_day_before', $appointment->reminder_day_before))>
                                    <span class="form-check-label">Day Before</span>
                                    @if ($appointment->reminder_day_before_sent_at)
                                        <span class="form-check-description">Sent {{ \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->reminder_day_before_sent_at, 'M j · g:i A') }}</span>
                                    @endif
                                </label>
                                <div class="mb-3">
                                    <label class="form-label" for="appointment-reminder-hours">Hours Before</label>
                                    <select id="appointment-reminder-hours" name="reminder_hours_before" class="form-select">
                                        <option value="">- None -</option>
                                        @foreach ($reminderHoursOptions as $hours)
                                            <option value="{{ $hours }}" @selected((string) old('reminder_hours_before', $appointment->reminder_hours_before) === (string) $hours)>
                                                {{ $hours }} Hour{{ $hours === 1 ? '' : 's' }} Before
                                            </option>
                                        @endforeach
                                    </select>
                                    @if ($appointment->reminder_hours_before_sent_at)
                                        <div class="form-hint">Sent {{ \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->reminder_hours_before_sent_at, 'M j · g:i A') }}</div>
                                    @endif
                                </div>
                                <button type="submit" class="btn">Save Reminder Plan</button>
                            </form>
                        @endif
                    </div>
                </details>

                @if ($appointment->repairOrder && $appointment->status->isActive())
                    <div class="card" data-appointment-visit-complete>
                        <div class="card-body p-2 p-md-3">
                            <div class="subheader mb-2">Visit completion</div>
                            <p class="mb-2">Reconcile the repair order, payment, and release before completing this visit. Completing the visit does not close the repair order.</p>
                            <div class="btn-list mb-2">
                                <a href="{{ route('operations.repair-orders.show', $appointment->repairOrder) }}" class="btn btn-sm">Open RO</a>
                                @if ($visitConcern)
                                    <a href="{{ route('operations.repair-orders.jobs.show', [$appointment->repairOrder, $visitConcern]) }}" class="btn btn-sm">View job</a>
                                @else
                                    <span class="small text-secondary" data-appointment-no-job>This repair order has no job yet. Open RO to add work.</span>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('operations.appointments.status', $appointment) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="completed">
                                <input type="hidden" name="redirect" value="{{ route('operations.appointments.index') }}">
                                <button type="submit" class="btn btn-primary">Complete visit</button>
                            </form>
                        </div>
                    </div>
                @endif

                <div class="card" data-appointment-status-actions>
                    <div class="card-body p-2 p-md-3">
                        <div class="subheader mb-2">Status</div>
                        <div class="btn-list">
                            @foreach ($statuses as $status)
                                @if ($status === $appointment->status)
                                    @continue
                                @endif
                                <form method="POST" action="{{ route('operations.appointments.status', $appointment) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ $status->value }}">
                                    <button type="submit" class="btn">{{ $status->label() }}</button>
                                </form>
                            @endforeach
                        </div>
                    </div>
                </div>

                <details class="card" id="appointment-editor" @if ($openEditor ?? false) open @endif data-appointment-editor>
                    <summary class="card-body p-2 p-md-3 fw-medium">Reschedule or Edit</summary>
                    <form method="POST" action="{{ route('operations.appointments.update', $appointment) }}" class="card-body p-2 p-md-3">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="customer_id" value="{{ $appointment->customer_id }}">
                        @if ($appointment->lead_id)
                            <input type="hidden" name="lead_id" value="{{ $appointment->lead_id }}">
                        @endif

                        <fieldset class="form-fieldset">
                            <div class="subheader mb-1">Booking Contact</div>
                            <div class="form-hint mb-3">Appointment-owned - correcting a typo here does not change the Customer record.</div>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="form-label" for="appointment-contact-name">Name</label>
                                    <input type="text" id="appointment-contact-name" name="contact_name" value="{{ old('contact_name', $appointment->contact_name) }}" class="form-control">
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label" for="appointment-contact-phone">Phone</label>
                                    <input type="tel" id="appointment-contact-phone" name="contact_phone" value="{{ old('contact_phone', $appointment->contact_phone) }}" class="form-control">
                                </div>
                                <div class="col-sm-6">
                                    <label class="form-label" for="appointment-contact-email">Email</label>
                                    <input type="email" id="appointment-contact-email" name="contact_email" value="{{ old('contact_email', $appointment->contact_email) }}" class="form-control">
                                </div>
                            </div>
                        </fieldset>

                        <div class="mb-3" data-appointment-time-fields>
                            <x-operations.appointment-datetime-fields
                                :starts-at="old('starts_at', \App\Ark\Operations\Settings\ShopDisplayTimezone::present($appointment->starts_at)->format('Y-m-d\TH:i'))"
                                :ends-at="old('ends_at', \App\Ark\Operations\Settings\ShopDisplayTimezone::present($appointment->ends_at)->format('Y-m-d\TH:i'))"
                                :slot-minutes="$slotMinutes"
                                :estimated-labor-hours="old('estimated_labor_hours', $appointment->estimated_labor_hours)"
                            />
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="appointment-vehicle">Vehicle</label>
                            <select id="appointment-vehicle" name="vehicle_id" class="form-select">
                                <option value="" @selected(old('vehicle_id', $appointment->vehicle_id) === null || old('vehicle_id', $appointment->vehicle_id) === '')>
                                    Vehicle not set yet
                                </option>
                                @foreach (($appointment->customer?->vehicles ?? []) as $vehicle)
                                    <option value="{{ $vehicle->id }}" @selected((string) old('vehicle_id', $appointment->vehicle_id) === (string) $vehicle->id)>
                                        {{ $vehicle->year }} {{ $vehicle->make }} {{ $vehicle->model }}
                                    </option>
                                @endforeach
                            </select>
                            <div class="form-hint">Optional until arrival.</div>
                        </div>
                        <div class="mb-3">
                            <x-operations.appointment-service-location-fields
                                :location-type="old('service_location_type', $appointment->service_location_type?->value)"
                                :address="old('service_address_line1') !== null ? [
                                    'line1' => old('service_address_line1'),
                                    'line2' => old('service_address_line2'),
                                    'city' => old('service_address_city'),
                                    'state' => old('service_address_state'),
                                    'postal_code' => old('service_address_postal_code'),
                                    'notes' => old('service_address_notes'),
                                ] : ($appointment->service_address ?? [])"
                                :customer-mailing-address="\App\Ark\Operations\Booking\ServiceAddress::fromCustomer($appointment->customer)"
                                id-prefix="appointment"
                            />
                        </div>

                        <div class="mb-3">
                            <label class="form-label" for="appointment-concern">Concern</label>
                            <textarea id="appointment-concern" name="concern" rows="2" required class="form-control">{{ old('concern', $appointment->concern) }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="appointment-notes">Notes</label>
                            <textarea id="appointment-notes" name="notes" rows="2" class="form-control">{{ old('notes', $appointment->notes) }}</textarea>
                        </div>
                        <input type="hidden" name="advisor_user_id" value="{{ $appointment->advisor_user_id }}">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                    </form>
                </details>
            @endif
            </div>
            @endunless
        </div>
    </x-tabler.page>
</x-operations.app>
