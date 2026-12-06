<?php

use App\Ark\Operations\Appointments\Appointment;
use App\Ark\Operations\Appointments\AppointmentRequestException;
use App\Ark\Operations\Appointments\AppointmentStatus;
use App\Ark\Operations\Appointments\SchedulingHours;
use App\Ark\Operations\Booking\AppointmentRequest;
use App\Ark\Operations\Booking\AppointmentRequestStatus;
use App\Ark\Operations\Booking\BookingAvailability;
use App\Ark\Operations\Booking\BookingConstraints;
use App\Ark\Operations\Booking\BookingContext;
use App\Ark\Operations\Booking\BookingMode;
use App\Ark\Operations\Booking\BookingRefused;
use App\Ark\Operations\Booking\BookingSettings;
use App\Ark\Operations\Booking\BookingWorkItem;
use App\Ark\Operations\Booking\Contracts\AdvisoryBookingConstraint;
use App\Ark\Operations\Booking\Contracts\BookingAvailabilityConstraint;
use App\Ark\Operations\Booking\Contracts\BookingCandidate;
use App\Ark\Operations\Booking\Contracts\BookingProof;
use App\Ark\Operations\Booking\Events\AppointmentRequestDecided;
use App\Ark\Operations\Booking\Events\AppointmentRequestReceived;
use App\Ark\Operations\Booking\OnlineBooking;
use App\Ark\Operations\Booking\OnlineBookingRequest;
use App\Ark\Operations\Booking\ServiceLocationType;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Leads\Jobs\SendWebsiteLeadConfirmationJob;
use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\Leads\LeadState;
use App\Ark\Operations\Recommendations\Recommendation;
use App\Ark\Operations\Settings\ShopDisplayTimezone;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use App\Ark\Operations\Workstations\Workstation;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->admin = User::factory()->create()->assignRole(ArkRole::Admin->value);

    ShopSettings::forgetCurrent();
    ShopSettings::current()->update([
        'shop_timezone' => 'America/Denver',
        'appointments_enabled' => true,
        'appointment_slot_minutes' => 30,
        'appointment_capacity_basis' => 'bays',
        'appointment_scheduling_target_percent' => 100,
        'appointment_capacity_enforcement' => 'warn',
        'scheduling_hours' => SchedulingHours::defaultWeekly(),
        'appointment_request_availability' => [
            'weekly' => [
                'monday' => ['enabled' => true],
                'tuesday' => ['enabled' => true],
                'wednesday' => ['enabled' => true],
                'thursday' => ['enabled' => true],
                'friday' => ['enabled' => true],
                'saturday' => ['enabled' => false],
                'sunday' => ['enabled' => false],
            ],
            'horizon_days' => 14,
            'minimum_notice_days' => 0,
        ],
        'online_booking' => null,
    ]);
    ShopSettings::forgetCurrent();

    Workstation::query()->create([
        'shop_settings_id' => ShopSettings::current()->id,
        'name' => 'Bay 1',
        'is_active' => true,
        'accepts_scheduled_work' => true,
    ]);

    // Monday 8 AM in the shop's time zone.
    Carbon::setTestNow(Carbon::parse('2026-11-09 08:00:00', 'America/Denver'));
});

afterEach(function (): void {
    Carbon::setTestNow();
});

function bookingPolicy(array $changes): void
{
    $settings = ShopSettings::current();
    $settings->forceFill(['online_booking' => BookingSettings::normalize(array_replace_recursive(BookingSettings::forShop($settings), $changes))])->save();
    ShopSettings::forgetCurrent();
}

function brakesContext(array $overrides = []): BookingContext
{
    return new BookingContext(...array_merge([
        'serviceName' => 'Brakes',
        'option' => 'Rear',
        'perVehicleMinutes' => 120,
        'serviceReference' => 'svc-brakes',
    ], $overrides));
}

function onlineRequest(array $overrides = []): OnlineBookingRequest
{
    return new OnlineBookingRequest(...array_merge([
        'booking' => brakesContext(),
        'contactName' => 'Pat Example',
        'contactPhone' => '719-555-0142',
        'contactEmail' => 'pat@example.test',
        'preferredDate' => '2026-11-10',
        'preferredPeriod' => 'morning',
        'concern' => 'Grinding noise when braking',
        'vehicles' => [['year' => 2016, 'make' => 'Honda', 'model' => 'Civic']],
    ], $overrides));
}

function submitOnline(array $overrides = []): AppointmentRequest
{
    return app(OnlineBooking::class)->submit(onlineRequest($overrides))->request;
}

function refusal(array $overrides): BookingRefused
{
    try {
        submitOnline($overrides);
    } catch (BookingRefused $e) {
        return $e;
    }

    throw new RuntimeException('Expected the booking to be refused.');
}

test('a request waits for the shop, reserves nothing, and keeps what the booking product sent', function (): void {
    Event::fake([AppointmentRequestReceived::class]);

    $request = submitOnline([
        'answers' => [['label' => 'Under warranty?', 'answer' => 'Yes']],
        'context' => ['host' => 'shop.example.test', 'embedded' => true],
        'unsafeToDrive' => true,
    ]);

    expect($request->status)->toBe(AppointmentRequestStatus::Pending)
        ->and($request->mode)->toBe(BookingMode::Request)
        ->and($request->appointment_id)->toBeNull()
        ->and($request->serviceLabel())->toBe('Brakes · Rear')
        ->and($request->service_reference)->toBe('svc-brakes')
        ->and($request->duration_minutes)->toBe(120)
        ->and((float) $request->workload_hours)->toBe(2.0)
        ->and($request->preferred_date->toDateString())->toBe('2026-11-10')
        ->and($request->concern)->toContain('Brakes (Rear)')->toContain('Grinding noise')->toContain('Unsafe to drive')
        ->and($request->staffNotes())->toContain('Under warranty? Yes')
        ->and($request->context['host'])->toBe('shop.example.test')
        ->and($request->lead->state)->toBe(LeadState::Received)
        ->and(Appointment::query()->count())->toBe(0);

    Event::assertDispatched(AppointmentRequestReceived::class);
});

test('a request copies the referring cms path onto the lead metadata', function (): void {
    Event::fake([AppointmentRequestReceived::class]);

    $request = submitOnline([
        'context' => ['page' => '/brakes', 'host' => 'shop.example.test'],
    ]);

    expect($request->context['page'])->toBe('/brakes')
        ->and($request->lead->metadata)->toBeArray()
        ->and($request->lead->metadata['source_page'] ?? null)->toBe('/brakes')
        ->and($request->lead->metadata['public_page'] ?? null)->toBe('book')
        ->and($request->lead->metadata['public_host'] ?? null)->toBe('shop.example.test');
});

test('a direct book visit does not fabricate source_page on the lead', function (): void {
    Event::fake([AppointmentRequestReceived::class]);

    $request = submitOnline([
        'context' => ['host' => 'shop.example.test'],
    ]);

    expect($request->context)->not->toHaveKey('page')
        ->and($request->lead->metadata)->toBeArray()
        ->and($request->lead->metadata)->not->toHaveKey('source_page')
        ->and($request->lead->metadata['public_page'] ?? null)->toBe('book');
});

test('staff see the request on the schedule, schedule it, and the request is answered', function (): void {
    Event::fake([AppointmentRequestDecided::class]);
    $request = submitOnline();

    $this->actingAs($this->admin)->get(route('operations.appointments.index', ['day' => '2026-11-10']))
        ->assertOk()
        ->assertSee('Appointment requests')
        ->assertSee('Pat Example')
        ->assertSee('Tue, Nov 10 · Morning');

    $this->actingAs($this->admin)->get(route('operations.schedule', ['lead' => $request->lead_id, 'appointment_request' => $request->id, 'preferred_date' => '2026-11-10']))
        ->assertOk()
        ->assertSee('Online request')
        ->assertSee('name="appointment_request_id" value="'.$request->id.'"', false);

    // Staff picks 1 PM, outside the customer's morning preference: the shop decides the time.
    $this->actingAs($this->admin)->post(route('operations.appointments.store'), [
        'lead_id' => $request->lead_id,
        'appointment_request_id' => $request->id,
        'contact_name' => 'Pat Example',
        'contact_phone' => '719-555-0142',
        'starts_date' => '2026-11-10',
        'starts_time' => '13:00',
        'duration_minutes' => 60,
        'concern' => 'Grinding noise when braking',
    ])->assertRedirect();

    $request->refresh();
    $appointment = Appointment::query()->sole();
    expect($request->status)->toBe(AppointmentRequestStatus::Scheduled)
        ->and($request->appointment_id)->toBe($appointment->id)
        ->and($request->decided_by_user_id)->toBe($this->admin->id)
        ->and($request->lead->state)->toBe(LeadState::Scheduled)
        ->and(ShopDisplayTimezone::format($appointment->starts_at, 'Y-m-d H:i'))->toBe('2026-11-10 13:00');

    Event::assertDispatched(AppointmentRequestDecided::class);

    // The schedule still labels the day-availability control "Appointment requests".
    // After answering, only the pending-request panel must be gone.
    $this->actingAs($this->admin)->get(route('operations.appointments.index', ['day' => '2026-11-10']))
        ->assertOk()
        ->assertSee('Appointment requests')
        ->assertDontSee('data-schedule-booking-requests', false)
        ->assertDontSee('data-booking-request-row="'.$request->id.'"', false);
});

test('staff can decline a request and it closes the lead', function (): void {
    $request = submitOnline();

    $this->actingAs($this->admin)->post(route('operations.appointment-requests.decline', $request), ['reason' => 'Fully booked'])
        ->assertRedirect();

    $request->refresh();
    expect($request->status)->toBe(AppointmentRequestStatus::Declined)
        ->and($request->decline_reason)->toBe('Fully booked')
        ->and($request->lead->state)->toBe(LeadState::Lost);

    $this->actingAs($this->admin)->post(route('operations.appointment-requests.decline', $request))
        ->assertSessionHas('status', 'That request was already handled.');
});

test('closed dates and closed weekdays are not offered and cannot be submitted', function (): void {
    AppointmentRequestException::query()->create(['date' => '2026-11-11', 'mode' => 'disable', 'reason' => 'Veterans Day']);

    $dates = array_column(app(OnlineBooking::class)->availability(brakesContext())['dates'], 'date');
    expect($dates)->not->toContain('2026-11-11')->not->toContain('2026-11-14')->toContain('2026-11-12');

    expect(refusal(['preferredDate' => '2026-11-11'])->getMessage())->toBe('That day is no longer available. Pick another day.')
        ->and(refusal(['preferredDate' => '2026-11-14'])->field)->toBe('preferred_date')
        ->and(AppointmentRequest::query()->count())->toBe(0);
});

test('a daily intake limit fills a day', function (): void {
    bookingPolicy(['limits' => ['daily_requests' => 2]]);

    submitOnline(['contactPhone' => '719-555-0101']);
    submitOnline(['contactPhone' => '719-555-0102']);
    expect(refusal(['contactPhone' => '719-555-0103'])->getMessage())->toBe('Fully booked');

    $day = collect(app(OnlineBooking::class)->availability(brakesContext())['dates'])->firstWhere('date', '2026-11-10');
    expect($day['available'])->toBeFalse()->and($day['reason'])->toBe('Fully booked');
});

test('a day at its scheduling target is not offered', function (): void {
    Appointment::query()->create([
        'contact_name' => 'Existing',
        'contact_phone' => '7195550199',
        'created_by_user_id' => $this->admin->id,
        'starts_at' => ShopDisplayTimezone::parseLocal('2026-11-10 08:00')->utc(),
        'ends_at' => ShopDisplayTimezone::parseLocal('2026-11-10 16:30')->utc(),
        'estimated_labor_hours' => 8.5,
        'concern' => 'Engine swap',
        'status' => AppointmentStatus::Scheduled,
    ]);

    $day = fn () => collect(app(OnlineBooking::class)->availability(brakesContext())['dates'])->firstWhere('date', '2026-11-10');
    expect($day()['available'])->toBeFalse();

    bookingPolicy(['limits' => ['respect_capacity' => false]]);
    expect($day()['available'])->toBeTrue();
});

test('confirmed booking takes only an open time, and never twice', function (): void {
    bookingPolicy(['mode' => 'instant', 'limits' => ['concurrent_appointments' => 1]]);
    $oil = new BookingContext(serviceName: 'Oil change', perVehicleMinutes: 60);

    $slots = array_column(app(OnlineBooking::class)->availability($oil, '2026-11-10')['slots'], 'value');
    expect($slots)->toContain('08:00')->toContain('16:00')->not->toContain('16:30');

    $request = submitOnline(['booking' => $oil, 'preferredTime' => '09:00', 'preferredPeriod' => null]);
    $appointment = Appointment::query()->sole();
    expect($appointment->status)->toBe(AppointmentStatus::Scheduled)
        ->and($appointment->created_by_user_id)->toBeNull()
        ->and($request->status)->toBe(AppointmentRequestStatus::Scheduled)
        ->and($request->appointment_id)->toBe($appointment->id)
        ->and($request->lead->state)->toBe(LeadState::Scheduled)
        ->and(ShopDisplayTimezone::format($appointment->starts_at, 'H:i'))->toBe('09:00');

    expect(refusal(['booking' => $oil, 'preferredTime' => '09:00', 'contactPhone' => '719-555-0177'])->getMessage())->toBe('That time was just taken. Pick another time.');
    refusal(['booking' => $oil, 'preferredTime' => '09:30', 'contactPhone' => '719-555-0177']);
    expect(Appointment::query()->count())->toBe(1);

    $slots = array_column(app(OnlineBooking::class)->availability($oil, '2026-11-10')['slots'], 'value');
    expect($slots)->not->toContain('09:00')->not->toContain('08:30')->toContain('10:00');
});

test('a booking that needs approval stays a request even when the shop takes confirmed bookings', function (): void {
    bookingPolicy(['mode' => 'instant']);
    $diag = new BookingContext(serviceName: 'Diagnostics', perVehicleMinutes: 60, requiresApproval: true);

    expect(app(OnlineBooking::class)->availability($diag)['mode'])->toBe('request');

    $request = submitOnline(['booking' => $diag, 'preferredTime' => '09:00']);
    expect(Appointment::query()->count())->toBe(0)->and($request->status)->toBe(AppointmentRequestStatus::Pending);
});

test('on-site work must be inside the service area and carries its address to the appointment', function (): void {
    bookingPolicy(['service_area' => ['postal_codes' => ['80903', '80904'], 'message' => 'We only drive to central Springs.']]);
    $at = fn (string $zip) => new BookingContext(serviceName: 'Mobile battery swap', perVehicleMinutes: 60, location: ServiceLocationType::CustomerSite,
        address: ['line1' => '12 Pine St', 'city' => 'Colorado Springs', 'postal_code' => $zip, 'notes' => 'Blue gate']);

    expect(refusal(['booking' => $at('81001')])->getMessage())->toBe('We only drive to central Springs.');

    $request = submitOnline(['booking' => $at('80903')]);
    expect($request->locationType())->toBe(ServiceLocationType::CustomerSite)
        ->and($request->addressLabel())->toBe('12 Pine St, Colorado Springs, 80903')
        ->and($request->staffNotes())->toContain('Access notes: Blue gate');

    $this->actingAs($this->admin)->post(route('operations.appointments.store'), [
        'lead_id' => $request->lead_id,
        'appointment_request_id' => $request->id,
        'contact_name' => 'Pat Example',
        'contact_phone' => '719-555-0142',
        'starts_date' => '2026-11-10',
        'starts_time' => '09:00',
        'duration_minutes' => 60,
        'concern' => 'Battery',
    ])->assertRedirect();

    $appointment = Appointment::query()->sole();
    expect($appointment->service_location_type)->toBe(ServiceLocationType::CustomerSite)
        ->and($appointment->service_address['line1'])->toBe('12 Pine St');
});

test('a fleet visit scales its length and workload with the vehicle count', function (): void {
    $pm = new BookingContext(serviceName: 'Fleet PM', perVehicleMinutes: 60, perVehicleHours: 1.5, vehicleCount: 3, location: ServiceLocationType::FleetSite,
        address: ['line1' => '1 Yard Rd', 'city' => 'Pueblo', 'postal_code' => '81001']);

    $request = submitOnline(['booking' => $pm, 'vehicles' => [
        ['year' => 2019, 'make' => 'Ford', 'model' => 'Transit'],
        ['year' => 2020, 'make' => 'Ford', 'model' => 'Transit'],
        ['year' => 2021, 'make' => 'Ram', 'model' => 'ProMaster'],
    ]]);

    expect($request->vehicle_count)->toBe(3)
        ->and($request->duration_minutes)->toBe(180)
        ->and((float) $request->workload_hours)->toBe(4.5)
        ->and($request->vehicleLabels())->toHaveCount(3)
        ->and($request->staffNotes())->toContain('Vehicles (3)');
});

test('a resubmitted booking or a second request for the same day saves one request', function (): void {
    $first = submitOnline(['submissionKey' => 'abc123']);
    $again = submitOnline(['submissionKey' => 'abc123']);
    $sameDay = submitOnline(['concern' => 'Also the wipers']);

    expect($again->id)->toBe($first->id)->and($sameDay->id)->toBe($first->id)
        ->and(AppointmentRequest::query()->count())->toBe(1);
});

test('spam is recorded as a quiet lead without a request', function (): void {
    $outcome = app(OnlineBooking::class)->submit(onlineRequest(['spam' => true, 'spamSignals' => ['too_fast']]));

    expect($outcome->request)->toBeNull()
        ->and(AppointmentRequest::query()->count())->toBe(0)
        ->and(Lead::query()->sole()->state)->toBe(LeadState::Spam);
});

test('settings hold only the scheduling policy, and staff without settings access cannot change it', function (): void {
    $this->actingAs($this->admin)->get(route('operations.settings.booking'))->assertOk()
        ->assertSee('Booking Settings')
        ->assertSee('Requests or confirmed appointments')
        ->assertSee('Several services in one visit')
        ->assertDontSee('Website popup');

    $this->actingAs($this->admin)->patch(route('operations.settings.booking.update'), [
        'mode' => 'instant', 'visit_length' => 'sequential', 'daily_requests' => 8, 'respect_capacity' => '1', 'service_area_postal_codes' => '80903 80904',
    ])->assertRedirect();

    expect(BookingSettings::forShop())->toBe([
        'mode' => 'instant',
        'visit_length' => 'sequential',
        'service_area' => ['postal_codes' => ['80903', '80904'], 'message' => ''],
        'limits' => ['daily_requests' => 8, 'respect_capacity' => true, 'concurrent_appointments' => null],
    ]);

    $this->actingAs($this->admin)->post(route('operations.settings.booking.closed-dates.store'), ['date' => '2026-11-26', 'reason' => 'Thanksgiving'])->assertRedirect();
    expect(AppointmentRequestException::query()->sole()->disablesRequests())->toBeTrue();

    $tech = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $this->actingAs($tech)->patch(route('operations.settings.booking.update'), ['mode' => 'request'])->assertRedirect();
    expect(BookingSettings::mode())->toBe(BookingMode::Instant);
});

test('booking settings keeps the shop settings menu, with booking settings current', function (): void {
    $dom = new DOMDocument;
    @$dom->loadHTML($this->actingAs($this->admin)->get(route('operations.settings.booking'))->assertOk()->getContent());
    $xpath = new DOMXPath($dom);
    $nav = '//nav[@aria-label="Shop settings sections"]';
    $current = $xpath->query($nav.'//a[@aria-current="page"]');

    expect($current->length)->toBe(1)
        ->and(trim($current->item(0)->textContent))->toBe('Booking Settings')
        ->and($current->item(0)->getAttribute('href'))->toBe(route('operations.settings.booking'))
        ->and($xpath->query($nav.'//a[@href="'.route('operations.settings.shop.edit', ['section' => 'general']).'"]')->length)->toBe(1)
        ->and($xpath->query($nav.'//a[@href="'.route('operations.settings.shop.edit', ['section' => 'financial']).'"]')->length)->toBe(1)
        ->and($xpath->query($nav.'//a[@href="'.route('operations.shop.communications').'"]')->length)->toBe(1)
        ->and($xpath->query($nav.'//button')->length)->toBe(0)
        ->and($xpath->query('//select[@id="settings-section"]/optgroup/option[@selected]')->item(0)?->getAttribute('value'))->toBe(route('operations.settings.booking'))
        ->and($xpath->query('//*[@data-online-request-settings]')->length)->toBe(1);

    $settings = $this->actingAs($this->admin)->get(route('operations.settings.shop.edit'))->assertOk()->getContent();

    expect($settings)->toContain('<a href="'.route('operations.settings.booking').'" class="list-group-item list-group-item-action">Booking Settings</a>')
        ->toContain('@click="setActive(\'general\')"');
});

test('a host can add an availability rule such as travel time', function (): void {
    app()->bind('test.travel', fn () => new class implements BookingAvailabilityConstraint
    {
        public function refuse(BookingCandidate $candidate): ?string
        {
            return $candidate->date === '2026-11-12' ? 'No technician near you that day' : null;
        }

        public function label(): string
        {
            return 'Travel time';
        }
    });
    app()->tag(['test.travel'], BookingConstraints::TAG);

    $day = collect(app(OnlineBooking::class)->availability(brakesContext())['dates'])->firstWhere('date', '2026-11-12');
    expect($day['available'])->toBeFalse()->and($day['reason'])->toBe('No technician near you that day')
        ->and(refusal(['preferredDate' => '2026-11-12'])->getMessage())->toBe('No technician near you that day');
});

function failingTravelCheck(bool $advisory = false): object
{
    $check = $advisory
        ? new class implements AdvisoryBookingConstraint
        {
            public int $calls = 0;

            public function refuse(BookingCandidate $candidate): ?string
            {
                $this->calls++;

                throw new RuntimeException('Maps provider timed out');
            }

            public function label(): string
            {
                return 'Nearby technician';
            }
        }
    : new class implements BookingAvailabilityConstraint
    {
        public int $calls = 0;

        public function refuse(BookingCandidate $candidate): ?string
        {
            $this->calls++;

            throw new RuntimeException('Maps provider timed out');
        }

        public function label(): string
        {
            return 'Travel time';
        }
    };

    app()->instance('test.travel', $check);
    app()->tag(['test.travel'], BookingConstraints::TAG);

    return $check;
}

function mobileContext(): BookingContext
{
    return new BookingContext(serviceName: 'Mobile battery swap', perVehicleMinutes: 60, location: ServiceLocationType::CustomerSite,
        address: ['line1' => '12 Pine St', 'city' => 'Colorado Springs', 'state' => 'CO', 'postal_code' => '80903']);
}

test('when a required travel check cannot run, nothing is confirmed and the booking becomes a request', function (): void {
    Exceptions::fake();
    Log::spy();
    bookingPolicy(['mode' => 'instant']);
    $check = failingTravelCheck();

    $availability = app(OnlineBooking::class)->availability(mobileContext(), '2026-11-10');
    expect($availability['mode'])->toBe('request')
        ->and($availability['slots'])->toBe([])
        ->and($availability['periods'])->not->toBe([])
        ->and($availability['notice'])->toBe(BookingAvailability::UNCHECKED_NOTICE)
        ->and($check->calls)->toBe(1);

    $request = submitOnline(['booking' => mobileContext(), 'preferredTime' => '09:00', 'preferredPeriod' => null, 'concern' => 'Battery dead in the driveway']);

    expect(Appointment::query()->count())->toBe(0)
        ->and($request->status)->toBe(AppointmentRequestStatus::Pending)
        ->and($request->mode)->toBe(BookingMode::Request)
        ->and($request->preferred_period)->toBe('morning')
        ->and($request->requested_starts_at)->toBeNull()
        ->and($request->uncheckedRules())->toBe(['Travel time'])
        ->and($request->preferenceLabel())->toBe('Tue, Nov 10 · Morning, around 9:00 AM')
        ->and($request->staffNotes())->toContain('Not checked online: Travel time. Confirm before scheduling.');

    $this->actingAs($this->admin)->get(route('operations.appointments.index', ['day' => '2026-11-10']))
        ->assertOk()
        ->assertSee('Not checked online: Travel time');

    Exceptions::assertReported(fn (RuntimeException $e): bool => $e->getMessage() === 'Maps provider timed out');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message, array $context = []): bool => $message === 'Online booking check could not run.' && $context['required'] === true);
});

test('a refusal from a working check still wins when another required check cannot run', function (): void {
    Exceptions::fake();
    bookingPolicy(['mode' => 'instant', 'service_area' => ['postal_codes' => ['80903'], 'message' => 'We only drive to central Springs.']]);
    failingTravelCheck();

    $far = new BookingContext(serviceName: 'Mobile battery swap', location: ServiceLocationType::CustomerSite, address: ['line1' => '1 Far Rd', 'city' => 'Pueblo', 'postal_code' => '81001']);
    expect(refusal(['booking' => $far, 'preferredTime' => '09:00'])->getMessage())->toBe('We only drive to central Springs.')
        ->and(AppointmentRequest::query()->count())->toBe(0);
});

test('an advisory check that cannot run does not stop a confirmed booking', function (): void {
    Exceptions::fake();
    bookingPolicy(['mode' => 'instant', 'limits' => ['concurrent_appointments' => 1]]);
    $check = failingTravelCheck(advisory: true);
    $oil = new BookingContext(serviceName: 'Oil change', perVehicleMinutes: 60);

    $availability = app(OnlineBooking::class)->availability($oil, '2026-11-10');
    expect($availability['mode'])->toBe('instant')->and($availability['notice'])->toBeNull()
        ->and(array_column($availability['slots'], 'value'))->toContain('09:00')
        ->and($check->calls)->toBe(1);

    $request = submitOnline(['booking' => $oil, 'preferredTime' => '09:00', 'preferredPeriod' => null]);
    expect(Appointment::query()->sole()->status)->toBe(AppointmentStatus::Scheduled)->and($request->uncheckedRules())->toBe([]);
});

function visitWork(): array
{
    return [
        new BookingWorkItem(BookingWorkItem::SERVICE, 'Oil change', minutes: 45, hours: 0.5, reference: 'svc-oil'),
        new BookingWorkItem(BookingWorkItem::SERVICE, 'Brakes', option: 'Front · Ceramic', minutes: 120, hours: 1.8, details: 'Squeals when cold',
            answers: [['label' => 'Under warranty?', 'answer' => 'No']]),
        new BookingWorkItem(BookingWorkItem::CONCERN, 'Check engine light', minutes: 60, hours: 1.0, details: 'Flashing on the highway'),
    ];
}

test('a drop-off visit lasts as long as its longest item and counts every item as workload', function (): void {
    $context = BookingContext::forWork(visitWork());

    expect($context->durationMinutes())->toBe(120)
        ->and($context->workloadHours())->toBe(3.3)
        ->and($context->serviceName)->toBe('Oil change, Brakes, Check engine light')
        ->and($context->serviceReference)->toBeNull()
        ->and($context->serviceLabel())->toBe('Oil change + Brakes · Front · Ceramic + Check engine light');

    $fleet = BookingContext::forWork(visitWork(), vehicleCount: 2);
    expect($fleet->durationMinutes())->toBe(240)->and($fleet->workloadHours())->toBe(6.6);
});

test('a sequential visit adds the items up, and a visit longer than a day is only ever a request', function (): void {
    bookingPolicy(['mode' => 'instant', 'visit_length' => BookingSettings::VISIT_SEQUENTIAL]);

    $context = BookingContext::forWork(visitWork());
    expect($context->durationMinutes())->toBe(225)
        ->and($context->mode(BookingSettings::forShop()))->toBe(BookingMode::Instant);

    $long = BookingContext::forWork([...visitWork(), new BookingWorkItem(BookingWorkItem::SERVICE, 'Transmission rebuild', minutes: 300)]);
    expect($long->durationMinutes())->toBe(480)
        ->and($long->requiresApproval)->toBeTrue()
        ->and($long->mode(BookingSettings::forShop()))->toBe(BookingMode::Request);

    bookingPolicy(['visit_length' => 'anything else']);
    expect(BookingSettings::forShop()['visit_length'])->toBe(BookingSettings::VISIT_DROP_OFF);
});

test('one submission keeps every selection, in order, for staff', function (): void {
    $request = submitOnline(['booking' => BookingContext::forWork(visitWork()), 'concern' => 'Please call first']);

    expect(AppointmentRequest::query()->count())->toBe(1)
        ->and($request->workItems())->toHaveCount(3)
        ->and($request->workItems()[1])->toMatchArray(['kind' => 'service', 'name' => 'Brakes', 'option' => 'Front · Ceramic', 'duration_minutes' => 120, 'labor_hours' => 1.8, 'details' => 'Squeals when cold'])
        ->and($request->duration_minutes)->toBe(120)
        ->and($request->serviceLabel())->toBe('Oil change + Brakes · Front · Ceramic + Check engine light')
        ->and($request->concern)->toContain('• Brakes · Front · Ceramic — Squeals when cold')->toContain('Please call first')
        ->and($request->staffNotes())->toContain('Booked online: 3 items')->toContain('- Brakes · Front · Ceramic')->toContain('Under warranty? No');
});

test('saved vehicles and recommended work must belong to the recognized customer and stay untouched', function (): void {
    $pat = Customer::query()->create(['first_name' => 'Pat', 'last_name' => 'Example', 'phone' => '7195550142']);
    $sam = Customer::query()->create(['first_name' => 'Sam', 'last_name' => 'Example', 'phone' => '7195550199']);
    $camry = Vehicle::query()->create(['customer_id' => $pat->id, 'year' => 2019, 'make' => 'Toyota', 'model' => 'Camry']);
    $truck = Vehicle::query()->create(['customer_id' => $sam->id, 'year' => 2020, 'make' => 'Ford', 'model' => 'F-150']);
    $pads = Recommendation::query()->create(['customer_id' => $pat->id, 'vehicle_id' => $camry->id, 'title' => 'Front pads', 'lifecycle' => 'open', 'discovered_at' => now()]);
    $samPads = Recommendation::query()->create(['customer_id' => $sam->id, 'vehicle_id' => $truck->id, 'title' => 'Sam pads', 'lifecycle' => 'open', 'discovered_at' => now()]);
    $done = Recommendation::query()->create(['customer_id' => $pat->id, 'vehicle_id' => $camry->id, 'title' => 'Done', 'lifecycle' => 'resolved', 'discovered_at' => now()]);

    expect(refusal(['customerId' => $pat->id, 'vehicleId' => $truck->id])->field)->toBe('vehicle')
        ->and(refusal(['customerId' => null, 'vehicleId' => $camry->id])->field)->toBe('vehicle');

    foreach ([$samPads, $done] as $foreign) {
        expect(refusal(['customerId' => $pat->id, 'vehicleId' => $camry->id,
            'booking' => BookingContext::forWork([BookingWorkItem::recommendation($foreign->id, 'Pads', $camry->id)])])->field)->toBe('recommendations');
    }

    $request = submitOnline(['customerId' => $pat->id, 'vehicleId' => $camry->id, 'booking' => BookingContext::forWork([
        visitWork()[0],
        BookingWorkItem::recommendation($pads->id, 'Front pads', $camry->id),
    ])]);

    expect($request->vehicle_id)->toBe($camry->id)
        ->and($request->workItems()[1])->toMatchArray(['kind' => 'recommendation', 'recommendation_id' => $pads->id, 'reference' => 'recommendation:'.$pads->id])
        ->and($request->staffNotes())->toContain('Recommended: Front pads (recommendation #'.$pads->id.'; customer asked to discuss it, nothing approved)')
        ->and($pads->refresh()->lifecycle->value)->toBe('open')
        ->and($pads->events()->count())->toBe(0);
});

function countingProof(bool $valid = true): BookingProof
{
    return new class($valid) implements BookingProof
    {
        public int $calls = 0;

        public function __construct(private readonly bool $valid) {}

        public function consume(): bool
        {
            $this->calls++;
            DB::table('cache')->insert(['key' => 'proof-spent-'.$this->calls, 'value' => '1', 'expiration' => time() + 60]);

            return $this->valid;
        }
    };
}

test('the proof is spent once, inside the booking, and only after every check passed', function (): void {
    $proof = countingProof();
    expect(refusal(['preferredDate' => '2026-11-14', 'proof' => $proof])->field)->toBe('preferred_date')
        ->and($proof->calls)->toBe(0);

    $request = submitOnline(['proof' => $proof, 'submissionKey' => 'visit-1']);
    expect($proof->calls)->toBe(1)
        ->and($request->lead->metadata['identity'])->toBe('verified');

    $retry = app(OnlineBooking::class)->submit(onlineRequest(['proof' => $proof, 'submissionKey' => 'visit-1']));
    expect($retry->created)->toBeFalse()
        ->and($retry->request->id)->toBe($request->id)
        ->and($proof->calls)->toBe(1, 'A retry with the same submission key gets the first outcome without spending anything.')
        ->and(app(OnlineBooking::class)->forSubmission('visit-1')?->id)->toBe($request->id);
});

test('a spent or expired proof books nothing', function (): void {
    $error = refusal(['proof' => countingProof(valid: false), 'submissionKey' => 'visit-2']);

    expect($error->field)->toBe('verification')
        ->and(AppointmentRequest::query()->count())->toBe(0)
        ->and(Lead::query()->count())->toBe(0)
        ->and(DB::table('cache')->where('key', 'like', 'proof-spent-%')->count())->toBe(0, 'The refused booking rolled the spend back.');
});

test('a booking that fails after spending the proof leaves it unspent', function (): void {
    bookingPolicy(['mode' => 'instant']);
    Appointment::creating(fn () => throw new RuntimeException('Calendar write failed'));

    expect(fn () => submitOnline(['preferredTime' => '10:00', 'preferredPeriod' => null, 'proof' => countingProof()]))->toThrow(RuntimeException::class);
    expect(DB::table('cache')->where('key', 'like', 'proof-spent-%')->count())->toBe(0)
        ->and(AppointmentRequest::query()->count())->toBe(0);
});

test('online bookings send nothing themselves and leave the acknowledgment to the booking product', function (): void {
    Bus::fake([SendWebsiteLeadConfirmationJob::class]);

    $request = submitOnline();

    Bus::assertNotDispatchedAfterResponse(SendWebsiteLeadConfirmationJob::class);
    expect($request->lead->metadata['identity'])->toBe('unverified');
});

test('a submission key answers only the contact that used it', function (): void {
    $first = submitOnline(['submissionKey' => 'form-1']);

    expect(app(OnlineBooking::class)->submit(onlineRequest(['submissionKey' => 'form-1']))->request->id)->toBe($first->id)
        ->and(refusal(['submissionKey' => 'form-1', 'contactPhone' => '719-555-0199'])->field)->toBe('submission_key')
        ->and(AppointmentRequest::query()->count())->toBe(1);
});
