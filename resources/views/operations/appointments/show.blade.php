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
        $visitAddress = collect($appointment->service_address ?? [])->only(['line1', 'line2', 'city', 'state', 'postal_code'])->filter()->implode(', ');
        $startsLabel = \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->starts_at, 'D, M j, Y');
        $timeLabel = \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->starts_at, 'g:i A').'–'.\App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->ends_at, 'g:i A');
        $visitOpen = request()->boolean('visit');
        $tripOpen = $visitOpen && request()->boolean('trip') && $appointment->status->isUpcoming();
        $onSite = (bool) $appointment->service_location_type?->isOnSite();
        $assignedLabel = $appointment->serviceTruck?->name
            ?? $appointment->workstation?->name
            ?? 'Bay or truck unassigned';
        $visitStep = $appointment->repair_order_id
            ? 'service'
            : ($appointment->status === \App\Ark\Operations\Appointments\AppointmentStatus::Arrived ? 'arrival' : 'travel');
        $mapsUrl = $visitAddress !== ''
            ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($visitAddress)
            : null;
    @endphp

    <x-tabler.page
        layout="focused"
        :breadcrumbs="$visitOpen ? [['label' => 'Appointment details', 'url' => route('operations.appointments.show', $appointment)]] : [['label' => 'Schedule', 'url' => route('operations.appointments.index')]]"
        :subtitle="$visitOpen ? $appointment->displayName() : 'Appointment details'"
        :title="$visitOpen ? ($appointment->status === \App\Ark\Operations\Appointments\AppointmentStatus::Arrived ? 'Arrived on site' : ($tripOpen ? 'On the way' : ($onSite ? 'Mobile service visit' : 'Start service visit'))) : 'Appointment details'"
        actions-label="Appointment Navigation"
    >
        <x-slot:actions>
            <a href="{{ route('operations.appointments.index') }}" class="btn">
                <x-tabler.icon name="calendar" />
                Schedule
            </a>
            <a href="{{ route('operations.index') }}" class="btn">Shop Board</a>
        </x-slot:actions>

        <div class="d-flex flex-column gap-3" data-appointment>
            @if (session('status'))
                <div class="alert alert-success mb-0" role="status">{{ session('status') }}</div>
            @endif
            @if (session('schedule_warnings'))
                <div class="alert alert-warning mb-0" role="status">
                    @foreach ((array) session('schedule_warnings') as $warning)
                        <div>{{ $warning }}</div>
                    @endforeach
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger mb-0" role="alert">{{ session('error') }}</div>
            @endif

            @unless ($visitOpen)
            <a href="{{ route('operations.appointments.index') }}" class="ark-appointment-detail__back">Service Schedule</a>
            <div class="ark-appointment-detail" data-appointment-detail>
                <div class="ark-appointment-detail__identity">
                    <div>
                        <div class="ark-appointment-detail__vehicle">{{ $vehicleTitle }}</div>
                        <div class="text-secondary">
                            {{ $appointment->concern }}
                            @if ($onSite)
                                <span class="badge bg-yellow-lt">Mobile</span>
                            @endif
                        </div>
                    </div>
                    <span class="badge bg-green-lt">{{ $appointment->status->isUpcoming() && ($appointment->service_truck_id || $appointment->workstation_id || $appointment->technician_user_id) ? 'Assigned' : $appointment->status->label() }}</span>
                </div>
                <div class="ark-appointment-detail__when">
                    <span>{{ $startsLabel }}</span>
                    <span>{{ $timeLabel }}</span>
                </div>
                <div class="ark-appointment-detail__assign">
                    <span>{{ $assignedLabel }}</span>
                    <span>{{ $appointment->technician?->name ?? $appointment->advisor?->name ?? 'Unassigned' }}</span>
                </div>
            </div>
            @endunless

            @if ($visitOpen)
                <div class="ark-visit" data-appointment-visit>
                    <a href="{{ route('operations.appointments.show', $appointment) }}" class="ark-visit__back">Appointment details</a>
                    <div class="card">
                        <div class="card-body">
                            @if ($tripOpen)
                                <div class="ark-visit__vehicle">{{ $appointment->displayName() }} · {{ $vehicleTitle }}</div>
                                <div class="ark-visit__assign">{{ $assignedLabel }} · {{ $appointment->technician?->name ?? $appointment->advisor?->name ?? 'Unassigned' }}</div>
                            @else
                                <div class="d-flex justify-content-between gap-2">
                                    <div class="ark-visit__vehicle">{{ $vehicleTitle }}</div>
                                    <span class="badge bg-green-lt">{{ $appointment->status->isUpcoming() && ($appointment->service_truck_id || $appointment->workstation_id || $appointment->technician_user_id) ? 'Assigned' : $appointment->status->label() }}</span>
                                </div>
                                <div class="text-secondary">
                                    {{ $appointment->concern }}
                                    @if ($onSite)
                                        <span class="badge bg-yellow-lt">Mobile</span>
                                    @endif
                                </div>
                                <div class="ark-visit__when">{{ $startsLabel }} · {{ $timeLabel }}</div>
                                <div class="ark-visit__assign">{{ $assignedLabel }} · {{ $appointment->technician?->name ?? $appointment->advisor?->name ?? 'Unassigned' }}</div>
                            @endif
                        </div>
                    </div>
                    <div class="ark-visit__steps" aria-label="Service visit steps">
                        <span @class(['is-current' => $visitStep === 'travel'])>
                            <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="car" /></span>
                            Travel
                        </span>
                        <span @class(['is-current' => $visitStep === 'arrival'])>
                            <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="pin" /></span>
                            Arrival
                        </span>
                        <span @class(['is-current' => $visitStep === 'service'])>
                            <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="list-check" /></span>
                            Check-in
                        </span>
                        <span @class(['is-current' => (bool) $appointment->repair_order_id])>
                            <span class="ark-visit__step-icon" aria-hidden="true"><x-tabler.icon name="tool" /></span>
                            Service
                        </span>
                    </div>
                    @if ($appointment->status === \App\Ark\Operations\Appointments\AppointmentStatus::Arrived)
                        <div class="alert alert-success mb-0" role="status">
                            @if ($appointment->arrived_at)
                                Arrived at {{ \App\Ark\Operations\Settings\ShopDisplayTimezone::format($appointment->arrived_at, 'g:i A') }}
                            @else
                                Arrival time not recorded
                            @endif
                            · Travel time not recorded
                        </div>
                    @endif
                    @if ($appointment->status === \App\Ark\Operations\Appointments\AppointmentStatus::Arrived)
                        <div class="card">
                            <div class="card-header">
                                <h2 class="card-title">{{ $appointment->displayName() }}</h2>
                            </div>
                            <div class="card-body">
                                @if ($visitAddress !== '')
                                    <div class="ark-visit__address">{{ $visitAddress }}</div>
                                @else
                                    <div class="text-secondary">Location not recorded</div>
                                @endif
                                @if ($appointment->notes)
                                    <div class="alert alert-warning mt-3 mb-0">{{ $appointment->notes }}</div>
                                @else
                                    <div class="alert alert-warning mt-3 mb-0">Access notes not recorded</div>
                                @endif
                                <div class="btn-list mt-3">
                                    @if (filled($customerPhone))
                                        <a href="tel:{{ preg_replace('/\D+/', '', $customerPhone) }}" class="btn">Call</a>
                                    @endif
                                    @if ($appointment->customer_id && filled($customerPhone))
                                        <a href="{{ route('operations.customers.show', $appointment->customer_id) }}?compose=text#customer-communication" class="btn">Text</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-body">
                                <div class="ark-visit__vehicle">{{ $vehicleTitle }}</div>
                                @if ($appointment->concern)
                                    <div class="mt-2">{{ $appointment->concern }}</div>
                                @endif
                                <div class="ark-visit__when">{{ $startsLabel }} · {{ $timeLabel }}</div>
                                <div class="mt-3">
                                    <div class="subheader mb-1">Notes</div>
                                    @if ($appointment->notes)
                                        <div>{{ $appointment->notes }}</div>
                                    @else
                                        <div class="text-secondary">Notes not recorded</div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @else
                    <div class="card">
                        <div class="card-header">
                            <h2 class="card-title">Trip to {{ $appointment->displayName() }}</h2>
                        </div>
                        <div class="card-body">
                            @if ($visitAddress !== '')
                                <div class="ark-visit__address">{{ $visitAddress }}</div>
                            @else
                                <div class="text-secondary">Location not recorded</div>
                            @endif
                            <div class="ark-visit__map">{{ $visitAddress !== '' ? 'Map preview uses the recorded service address.' : 'Map not recorded' }}</div>
                            <div class="ark-visit__metrics">
                                <div>
                                    <div class="text-secondary small">Travel time</div>
                                    <div>Travel time not recorded</div>
                                </div>
                                <div>
                                    <div class="text-secondary small">ETA</div>
                                    <div>ETA not recorded</div>
                                </div>
                            </div>
                            @if ($appointment->notes)
                                <div class="alert alert-warning mt-3 mb-0">{{ $appointment->notes }}</div>
                            @else
                                <div class="alert alert-warning mt-3 mb-0">Access notes not recorded</div>
                            @endif
                            @if ($appointment->concern)
                                <div class="mt-3">
                                    <div class="subheader mb-1">Customer concern</div>
                                    <div>{{ $appointment->concern }}</div>
                                </div>
                            @endif
                            <div class="btn-list mt-3">
                                @if ($mapsUrl)
                                    <a href="{{ $mapsUrl }}" class="btn" target="_blank" rel="noopener noreferrer">Open navigation</a>
                                @endif
                                @if (filled($customerPhone))
                                    <a href="tel:{{ preg_replace('/\D+/', '', $customerPhone) }}" class="btn">Call</a>
                                @endif
                                @if ($appointment->customer_id && filled($customerPhone))
                                    <a href="{{ route('operations.customers.show', $appointment->customer_id) }}?compose=text#customer-communication" class="btn">Text</a>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endif
                    <div class="ark-visit__actions">
                        @if ($mapsUrl && $appointment->status->isUpcoming() && ! $tripOpen)
                            <a href="{{ route('operations.appointments.show', [$appointment, 'visit' => 1, 'trip' => 1]) }}" class="btn btn-primary">Start trip & navigate</a>
                        @endif
                        @if ($tripOpen && $mapsUrl)
                            <a href="{{ $mapsUrl }}" class="btn" target="_blank" rel="noopener noreferrer">Open navigation</a>
                        @endif
                        @if ($appointment->status->isUpcoming())
                            <form method="POST" action="{{ route('operations.appointments.status', $appointment) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="arrived">
                                <input type="hidden" name="redirect" value="{{ route('operations.appointments.show', [$appointment, 'visit' => 1]) }}">
                                <button type="submit" class="btn {{ $mapsUrl ? '' : 'btn-primary' }}">Mark arrived</button>
                            </form>
                            @if ($mapsUrl)
                                <div class="small text-secondary text-center">Already on site? Mark arrived</div>
                            @endif
                        @endif
                        @if (! $appointment->repair_order_id)
                            <a href="{{ $intakeUrl }}" class="btn {{ $appointment->status->isUpcoming() ? '' : 'btn-primary' }}" data-appointment-check-in>{{ $appointment->status === \App\Ark\Operations\Appointments\AppointmentStatus::Arrived ? 'Check in vehicle' : 'Check In / Create RO' }}</a>
                        @elseif ($appointment->repairOrder)
                            <a href="{{ route('operations.repair-orders.show', $appointment->repairOrder) }}" class="btn btn-primary">Open RO</a>
                            <a href="{{ route('operations.repair-orders.visit.diagnosis', $appointment->repairOrder) }}" class="btn">Diagnosis</a>
                        @endif
                        <a href="{{ route('operations.appointments.show', $appointment) }}" class="btn">Appointment details</a>
                    </div>
                </div>
            @endif

            @unless ($visitOpen)
            <div class="card" data-appointment-customer>
                <div class="card-header">
                    <h2 class="card-title">Customer & location</h2>
                </div>
                <div class="card-body">
                    <div class="fw-semibold">{{ $appointment->displayName() }}</div>
                    @if (filled($customerPhone))
                        <div class="text-secondary">{{ $customerPhone }}</div>
                    @endif
                    @if ($visitAddress !== '')
                        <div class="mt-2">{{ $visitAddress }}</div>
                    @else
                        <div class="mt-2 text-secondary">Location not recorded</div>
                    @endif
                    <div class="btn-list mt-3">
                        @if (filled($customerPhone))
                            <a href="tel:{{ preg_replace('/\D+/', '', $customerPhone) }}" class="btn">
                                <x-tabler.icon name="phone" />
                                Call
                            </a>
                        @endif
                        @if ($appointment->customer_id && filled($customerPhone))
                            <a href="{{ route('operations.customers.show', $appointment->customer_id) }}?compose=text#customer-communication" class="btn">
                                <x-tabler.icon name="message" />
                                Text
                            </a>
                        @endif
                        @if ($mapsUrl)
                            <a href="{{ $mapsUrl }}" class="btn" target="_blank" rel="noopener noreferrer">Navigate</a>
                        @endif
                    </div>
                </div>
            </div>

            <div class="card" data-appointment-notes>
                <div class="card-header">
                    <h2 class="card-title">Service notes</h2>
                </div>
                <div class="card-body">
                    <div class="subheader mb-1">Customer concern</div>
                    <div>{{ $appointment->concern }}</div>
                    <div class="subheader mt-3 mb-1">Access notes</div>
                    @if ($appointment->notes)
                        <div style="white-space: pre-line">{{ $appointment->notes }}</div>
                    @else
                        <div class="text-secondary">Access notes not recorded</div>
                    @endif
                </div>
            </div>

            <div class="btn-list" data-appointment-detail-actions>
                <a href="{{ route('operations.appointments.show', [$appointment, 'edit' => 1]) }}" class="btn">Reschedule</a>
                <a href="{{ route('operations.appointments.assign.show', $appointment) }}" class="btn">Reassign</a>
                @if ($appointment->status->isUpcoming())
                    <form method="POST" action="{{ route('operations.appointments.status', $appointment) }}">
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="status" value="arrived">
                        <button type="submit" class="btn">Mark arrived</button>
                    </form>
                @endif
                <a href="{{ route('operations.appointments.show', [$appointment, 'visit' => 1]) }}" class="btn btn-primary" data-appointment-start-visit>Start service visit</a>
                @if (! $appointment->repair_order_id)
                    <a href="{{ $intakeUrl }}" class="btn btn-primary" data-appointment-check-in>Check In / Create RO</a>
                @elseif ($appointment->repairOrder)
                    <a href="{{ route('operations.repair-orders.show', $appointment->repairOrder) }}" class="btn btn-primary">Open RO</a>
                @endif
            </div>

            <div class="card" data-appointment-summary>
                <div class="card-body p-2 p-md-3">
                    @if ($appointment->customer_id === null)
                        <div class="small fw-medium text-warning">Not linked to a customer yet</div>
                    @endif
                    @if (filled($customerPhone))
                        <div class="text-secondary">{{ $customerPhone }}@if (filled($customerEmail)) · {{ $customerEmail }}@endif</div>
                    @elseif (filled($customerEmail))
                        <div class="text-secondary">{{ $customerEmail }}</div>
                    @endif
                    <div class="small text-secondary mt-1" data-appointment-status>{{ $appointment->status->label() }} · {{ \App\Ark\Operations\Appointments\AppointmentSlotMinutes::durationLabel($appointmentLengthMinutes) }}@if ($appointment->estimated_labor_hours) · {{ $appointment->estimated_labor_hours }}h reserved labor @endif</div>
                    @if ($appointment->bookingRequest || $appointment->service_location_type?->isOnSite())
                        <div class="d-flex flex-wrap gap-2 mt-2" data-appointment-booking-origin>
                            @if ($appointment->bookingRequest)
                                <span class="badge bg-blue-lt">{{ $appointment->bookingRequest->mode === \App\Ark\Operations\Booking\BookingMode::Instant ? 'Booked Online' : 'Online Request' }}</span>
                            @endif
                            @if ($appointment->service_location_type?->isOnSite())
                                <span class="badge bg-azure-lt">{{ $appointment->service_location_type->label() }}</span>
                                @php
                                    $address = collect($appointment->service_address ?? [])->only(['line1', 'line2', 'city', 'state', 'postal_code'])->filter()->implode(', ');
                                @endphp
                                @if ($address !== '')
                                    <span class="small">{{ $address }}</span>
                                @endif
                            @endif
                        </div>
                    @endif
                </div>

                <div class="card-body p-2 p-md-3">
                    <div class="subheader mb-1">Concern</div>
                    <div>{{ $appointment->concern }}</div>
                    @if ($appointment->notes)
                        <div class="small text-secondary mt-2" style="white-space: pre-line">{{ $appointment->notes }}</div>
                    @endif
                </div>

                <div class="card-body p-2 p-md-3">
                    <div class="datagrid">
                        <div class="datagrid-item">
                            <div class="datagrid-title">Vehicle</div>
                            <div class="datagrid-content fw-medium">
                                @if ($appointment->vehicle)
                                    {{ $appointment->vehicle->year }} {{ $appointment->vehicle->make }} {{ $appointment->vehicle->model }}
                                @else
                                    Vehicle not set yet
                                @endif
                            </div>
                            @unless ($appointment->vehicle)
                                <div class="small text-secondary">Add when they arrive - use Reschedule or edit.</div>
                            @endunless
                        </div>
                        <div class="datagrid-item">
                            <div class="datagrid-title">Advisor</div>
                            <div class="datagrid-content fw-medium">{{ $appointment->advisor?->name ?? '-' }}</div>
                        </div>
                    </div>
                </div>

                <div class="card-footer p-2 p-md-3" data-appointment-actions>
                    <div class="btn-list">
                        @if ($appointment->customer_id)
                            <a href="{{ route('operations.customers.show', $appointment->customer_id) }}" class="btn">
                                <x-tabler.icon name="user" />
                                Customer
                            </a>
                            @if (filled($customerPhone))
                                <a href="tel:{{ preg_replace('/\D+/', '', $customerPhone) }}" class="btn">
                                    <x-tabler.icon name="phone" />
                                    Call
                                </a>
                                <a href="{{ route('operations.customers.show', $appointment->customer_id) }}?compose=text#customer-communication" class="btn">
                                    <x-tabler.icon name="message" />
                                    Text
                                </a>
                            @endif
                        @else
                            @if (filled($createCustomerUrl ?? null))
                                <a href="{{ $createCustomerUrl }}" class="btn">
                                    <x-tabler.icon name="plus" />
                                    Create Customer
                                </a>
                            @endif
                            @if (filled($customerPhone))
                                <a href="tel:{{ preg_replace('/\D+/', '', $customerPhone) }}" class="btn">
                                    <x-tabler.icon name="phone" />
                                    Call
                                </a>
                            @endif
                        @endif
                        @if ($appointment->repair_order_id)
                            <a href="{{ route('operations.repair-orders.show', $appointment->repairOrder) }}" class="btn">
                                <x-tabler.icon name="file-text" />
                                Open RO
                            </a>
                            @if ($visitConcern)
                                <a href="{{ route('operations.repair-orders.jobs.show', [$appointment->repairOrder, $visitConcern]) }}" class="btn" data-appointment-view-job>View job</a>
                            @endif
                        @else
                            <a href="{{ $intakeUrl }}" class="btn btn-primary" data-appointment-check-in>
                                <x-tabler.icon name="car" />
                                Check In / Create RO
                            </a>
                        @endif
                    </div>
                    @if (! $appointment->repair_order_id && $appointment->status === App\Ark\Operations\Appointments\AppointmentStatus::Arrived)
                        <div class="small text-secondary mt-2">Customer arrived. Use Check In to open the repair order.</div>
                    @endif
                    @if ($appointment->repair_order_id && ! $visitConcern)
                        <div class="small text-secondary mt-2" data-appointment-no-job>This repair order has no job yet. Open RO to add work.</div>
                    @endif
                </div>
            </div>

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
            @endunless
        </div>
    </x-tabler.page>
</x-operations.app>
