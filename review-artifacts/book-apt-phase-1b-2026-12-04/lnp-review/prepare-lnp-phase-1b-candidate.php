<?php

declare(strict_types=1);

/**
 * Phase 1B — refresh isolated lnpreview catalog + branding messages for design candidate.
 * Shop-based LNP catalog (no primary mobile card). Simulated PublicDemo only.
 * Does not touch production.
 */

$saasRoot = getenv('ARK_SAAS_ROOT') ?: '/Users/edwardsoares/Herd/ark-wt/ark-stancl-demo-comms';
require $saasRoot.'/vendor/autoload.php';
$app = require $saasRoot.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Ark\Operations\Booking\BookingSettings;
use App\Ark\Operations\Settings\ShopSettings;
use Ark\Saas\Booking\BookingProductSettings;
use Ark\Saas\Booking\BookingService;
use Central\Models\Tenant;
use Central\Shop\PublicDemo;
use Illuminate\Support\Str;

if (app()->isProduction()) {
    fwrite(STDERR, "refused: production\n");
    exit(1);
}

$tenant = Tenant::resolve('lnpreview');
if ($tenant === null || ! PublicDemo::is($tenant)) {
    fwrite(STDERR, "lnpreview PublicDemo tenant missing — run Phase 1A prepare first\n");
    exit(1);
}

$tenant->run(function (): void {
    ShopSettings::current()->forceFill([
        'shop_name' => 'LugsNPlugs Automotive (Review)',
        'appointments_enabled' => true,
        'online_booking' => BookingSettings::normalize([
            'mode' => 'request',
            'visit_length' => BookingSettings::VISIT_DROP_OFF,
            'limits' => ['concurrent_appointments' => 2],
        ]),
    ])->save();

    BookingProductSettings::merge([
        'enabled' => true,
        'title' => 'Request an appointment',
        'subtitle' => "Tell us what your vehicle needs, and we'll work with you to find a time.",
        'header_color' => '#007da6',
        'accent_color' => '#e6a000',
        'ink_color' => '#171717',
        'font_family' => 'Figtree, ui-sans-serif, system-ui, sans-serif',
        'offer_describe' => true,
        'show_durations' => false,
        'card_columns' => 2,
        'max_vehicles' => 1,
        'instructions' => 'Request an appointment with LugsNPlugs Automotive. Tell us what your vehicle needs and we will work with you to find a time.',
        'request_confirmation' => "We'll contact you to confirm a time. Your appointment isn't confirmed yet.",
        'labels' => [
            'next' => 'Continue',
            'back' => 'Back',
            'start_over' => 'Start over',
            'submit_request' => 'Send appointment request',
            'submit_instant' => 'Book this appointment',
            'open_button' => 'Request an appointment',
        ],
        'messages' => [
            'service' => 'What can we help you with?',
            'option1' => '',
            'option2' => '',
            'details' => 'Tell us a little more',
            'vehicle' => 'Which vehicle are we helping you with?',
            'contact' => "Let's find your information",
            'verify' => 'Verify your contact information so we can securely find your existing vehicles and contact you about your request.',
            'schedule' => 'When works best for you?',
            'review' => 'Review your request',
        ],
        'concern_choices' => [
            'Warning light',
            'Electrical / starting',
            'Brakes',
            'Steering / suspension',
            'Heating / A/C',
            'Maintenance',
            'Engine / drivability',
            'Pre-purchase inspection',
            'Other',
        ],
    ]);

    $option = static fn (string $label): array => [
        'key' => Str::slug($label),
        'label' => $label,
        'details_required' => str_contains(strtolower($label), 'something else')
            || str_contains(strtolower($label), 'not sure')
            || str_contains(strtolower($label), 'describe'),
    ];
    $stage = static fn (array $labels): array => [
        'heading' => '',
        'items' => array_map($option, $labels),
    ];

    BookingService::query()->delete();

    $catalog = [
        ['Warning lights & diagnostics', 'warning-lights-diagnostics', 'Check engine lights and vehicle concerns we should diagnose first.', 60, true, ['Check engine light', 'Other warning light', 'Something feels off — describe', 'Something else']],
        ['Electrical, starting & charging', 'electrical-starting-charging', 'Battery, no-start, and electrical issues.', 60, true, ['Won\'t start or slow crank', 'Battery or charging concern', 'Electrical gremlin', 'Something else']],
        ['Brakes', 'brakes', 'Noise, vibration, and stopping concerns.', 60, false, ['Noise or vibration', 'Pedal feel', 'Inspection', 'Something else']],
        ['Steering & suspension', 'steering-suspension', 'Handling, clunks, and ride quality.', 60, false, ['Clunk or rattle', 'Pulls or wanders', 'Ride quality', 'Something else']],
        ['Heating & A/C', 'heating-ac', 'Comfort and temperature concerns.', 60, false, ['No cold air', 'No heat', 'Weak airflow or odor', 'Something else']],
        ['Maintenance', 'maintenance', 'Oil, fluids, and routine service.', 45, false, ['Oil change', 'Fluids / filters', 'Multi-point inspection', 'Something else']],
        ['Engine & drivability', 'engine-drivability', 'Performance, leaks, and running concerns.', 60, true, ['Loss of power', 'Noise or leak', 'Overheating', 'Something else']],
        ['Pre-purchase inspection', 'ppi', 'Confidence before buying a vehicle.', 90, false, ['Used vehicle PPI', 'Something else']],
    ];

    foreach ($catalog as $i => [$name, $slug, $desc, $mins, $approval, $stage1]) {
        BookingService::query()->create([
            'name' => $name,
            'slug' => $slug,
            'description' => $desc,
            'duration_minutes' => $mins,
            'is_public' => true,
            'location_mode' => 'shop',
            'requires_approval' => $approval,
            'position' => $i + 1,
            'stages' => ['1' => $stage($stage1), '2' => $stage([])],
        ]);
    }
});

$n = $tenant->fresh()->run(fn () => BookingService::query()->offered()->count());
echo json_encode([
    'tenant' => $tenant->getTenantKey(),
    'review_url' => 'http://lnpreview.ark-demo-local.test/book',
    'services' => $n,
    'mode' => 'request',
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
