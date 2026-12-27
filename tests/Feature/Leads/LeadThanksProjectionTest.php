<?php

use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\Leads\LeadContactPreference;
use App\Ark\Operations\Leads\LeadFormRenderStamp;
use App\Ark\Operations\Leads\LeadSource;
use App\Ark\Operations\Leads\LeadState;
use App\Ark\Operations\Leads\Public\PublicAppointmentRequest;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Website\PublishWebsiteCatalog;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    ShopSettings::current()->update(['learn_training_gate_enabled' => false]);
});

test('lead thanks projection personalizes request summary', function (): void {
    $lead = Lead::query()->create([
        'source' => LeadSource::Website,
        'state' => LeadState::Received,
        'concern' => 'Front brake maintenance',
        'contact_name' => 'Corrine Smith',
        'contact_phone' => '7195550142',
        'contact_preference' => LeadContactPreference::Text,
        'vehicle_year' => 2017,
        'vehicle_make' => 'Toyota',
        'vehicle_model' => 'RAV4 LE',
    ]);

    publishThanksWebsite();

    $this->get(route('public.leads.thanks'))
        ->assertOk()
        ->assertSee('Message received', false)
        ->assertSee('The shop has your message.', false)
        ->assertDontSee('Corrine', false)
        ->assertDontSee('Front brake maintenance', false)
        ->assertDontSee('LEAD-', false)
        ->assertDontSee('scheduled', false);
});

test('appointment request thanks projection does not imply a scheduled appointment', function (): void {
    $lead = Lead::query()->create([
        'source' => LeadSource::Website,
        'state' => LeadState::Received,
        'concern' => PublicAppointmentRequest::composeConcern('Brake noise on highway.', 'Within a few days'),
        'contact_name' => 'Alex Morgan',
        'contact_phone' => '7195550142',
        'contact_preference' => LeadContactPreference::Text,
        'metadata' => PublicAppointmentRequest::metadataWithAvailability(
            ['public_surface' => ['page' => 'book', 'variant' => 'appointment_request']],
            '2026-07-28',
            'morning',
            'Tuesday, July 28 · Morning',
        ),
    ]);

    publishThanksWebsite();

    $this->get(route('public.leads.thanks'))
        ->assertOk()
        ->assertSee('Message received', false)
        ->assertSee('An advisor follows up during business hours.', false)
        ->assertDontSee('Appointment Requested', false)
        ->assertDontSee('Tuesday, July 28', false)
        ->assertDontSee('scheduled', false);
});

test('lead thanks page shows personalized onboarding after submit', function (): void {
    publishThanksWebsite();
    expect(Lead::query()->count())->toBe(0);

    $this->post(route('public.leads.store'), [
        'concern' => 'Front brake maintenance',
        'contact_phone' => '719-555-0142',
        'first_name' => 'Corrine',
        'last_name' => 'Smith',
        'vehicle_year' => 2017,
        'vehicle_make' => 'Toyota',
        'vehicle_model' => 'RAV4 LE',
        'form_rendered_at' => LeadFormRenderStamp::issue(now()->subSeconds(5)),
    ])->assertRedirect(route('public.leads.thanks'));

    $lead = Lead::query()->sole();

    expect($lead->contact_name)->toBe('Corrine Smith')
        ->and($lead->contact_phone)->toBe('7195550142')
        ->and($lead->concern)->toBe('Front brake maintenance')
        ->and($lead->source)->toBe(LeadSource::Website)
        ->and($lead->state)->not->toBe(LeadState::Spam);

    $this->get(route('public.leads.thanks'))
        ->assertOk()
        ->assertSee('Message received', false)
        ->assertSee('The shop has your message.', false)
        ->assertDontSee('LEAD-', false);

    expect(Lead::query()->count())->toBe(1)
        ->and(Lead::query()->sole()->is($lead))->toBeTrue();
});

test('direct thanks page visit without lead shows generic onboarding', function (): void {
    publishThanksWebsite();

    $this->get(route('public.leads.thanks'))
        ->assertOk()
        ->assertSee('Message received', false)
        ->assertSee('The shop has your message.', false)
        ->assertDontSee('LEAD-', false);
});

function publishThanksWebsite(): void
{
    $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';

    app(PublishWebsiteCatalog::class)->publish($host, [
        'headline' => 'Shop',
        'seo' => [
            'contact' => ['title' => 'Contact', 'description' => 'Call or send a message.'],
        ],
    ], true);
}
