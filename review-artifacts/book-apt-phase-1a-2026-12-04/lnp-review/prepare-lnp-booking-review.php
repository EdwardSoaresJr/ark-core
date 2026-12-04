<?php

declare(strict_types=1);

/**
 * LOCAL-ONLY LugsNPlugs Book APT review tenant (Phase 1A).
 *
 * Creates/reuses synthetic shop lnpreview on ark-demo-local Herd stack.
 * Applies LNP marketing brand tokens + proposed diagnostics-first catalog via
 * Book Service Builder models — does NOT hardcode LNP services into ARK Shop app code.
 * Uses PublicDemo verification (no real SMS/email). No production hosts. No real customers.
 *
 * Usage (from SaaS demo-comms root):
 *   php /path/to/prepare-lnp-booking-review.php
 */

$saasRoot = getenv('ARK_SAAS_ROOT') ?: '/Users/edwardsoares/Herd/ark-wt/ark-stancl-demo-comms';
require $saasRoot.'/vendor/autoload.php';
$app = require $saasRoot.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Ark\Operations\Booking\BookingSettings;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Vehicles\Vehicle;
use Ark\Saas\Booking\BookingProductSettings;
use Ark\Saas\Booking\BookingService;
use Central\Actions\Onboarding\SignUpShop;
use Central\Models\ShopProvisioning;
use Central\Models\Tenant;
use Central\Models\User;
use Central\Shop\Jobs\ProvisionShop;
use Central\Shop\PublicDemo;
use Central\Shop\ShopDataClass;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

if (app()->isProduction()) {
    fwrite(STDERR, "refused: production\n");
    exit(1);
}

$db = (string) config('database.connections.mysql.database');
$prefix = (string) config('tenancy.database.prefix', '');
if (! str_starts_with($db, 'ark_local_demo') || ! str_starts_with($prefix, 'ark_local_demo')) {
    fwrite(STDERR, "refused: expected ark_local_demo_* DB/prefix, got db={$db} prefix={$prefix}\n");
    exit(1);
}

config(['queue.default' => 'sync']);

$subdomain = 'lnpreview';
$host = $subdomain.'.ark-demo-local.test';
$email = 'lnpreview-owner@ark-demo-local.test';
$password = 'lnp-phase1a-review-only';
$shopName = 'LugsNPlugs Automotive (Review)';

// Accepted marketing tokens (website baseline) — booking header uses header_color.
$cerulean = '#007da6';
$goldenrod = '#e6a000'; // documented for branding assessment; booking UI has one header color today
$charcoal = '#171717';

$subscriber = User::query()->firstOrCreate(
    ['email' => $email],
    [
        'name' => 'LNP Review Owner',
        'shop_name' => $shopName,
        'password' => Hash::make($password),
        'email_verified' => 1,
        'email_verified_at' => now(),
    ]
);
$subscriber->forceFill([
    'shop_name' => $shopName,
    'password' => Hash::make($password),
    'email_verified' => 1,
    'email_verified_at' => now(),
])->save();

$tenant = Tenant::resolve($subdomain);
if ($tenant === null) {
    $tenant = app(SignUpShop::class)->open($subscriber, $subdomain);
    ProvisionShop::dispatchSync((string) $tenant->getTenantKey());
    $tenant = $tenant->fresh();
    echo "provisioned {$tenant->getTenantKey()}\n";
} else {
    echo "reusing {$tenant->getTenantKey()}\n";
}

$tenant->domains()->where('domain', '!=', $host)->delete();
if (! $tenant->domains()->where('domain', $host)->exists()) {
    $tenant->domains()->create(['domain' => $host]);
}

$tenant->forceFill([
    'trial_started_at' => now(),
    'trial_ends_at' => now()->addDays(90),
])->save();

ShopProvisioning::query()
    ->where('tenant_id', $tenant->getTenantKey())
    ->whereNull('welcomed_at')
    ->update(['welcomed_at' => now()]);

if (ShopDataClass::of($tenant) !== ShopDataClass::SYNTHETIC) {
    ShopDataClass::markTestShop($tenant->fresh(), 'Phase 1A LNP booking review — synthetic only', 'cursor-phase-1a');
}

if (! PublicDemo::is($tenant)) {
    PublicDemo::enable($tenant, 'Phase 1A LNP Book APT isolated review', 'cursor-phase-1a');
}

$weekdays = array_fill_keys(
    ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
    ['enabled' => true, 'open' => '08:00', 'close' => '17:00']
) + [
    'saturday' => ['enabled' => true, 'open' => '09:00', 'close' => '13:00'],
    'sunday' => ['enabled' => false, 'open' => '08:00', 'close' => '17:00'],
];
$requestDays = array_fill_keys(
    ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'],
    ['enabled' => true]
) + ['sunday' => ['enabled' => false]];

$tenant->run(function () use ($shopName, $cerulean, $weekdays, $requestDays): void {
    $settings = ShopSettings::current();
    $settings->forceFill([
        'shop_name' => $shopName,
        'appointments_enabled' => true,
        'scheduling_hours' => $weekdays,
        'appointment_request_availability' => [
            'weekly' => $requestDays,
            'horizon_days' => 14,
            'minimum_notice_days' => 0,
        ],
        'online_booking' => BookingSettings::normalize([
            'mode' => 'request',
            'limits' => ['concurrent_appointments' => 2],
            'visit_length' => BookingSettings::VISIT_DROP_OFF,
        ]),
        // Simulated communications — never contact real people from this fixture.
        'telephony_inbound_number' => null,
    ])->save();

    BookingProductSettings::merge([
        'enabled' => true,
        'template' => 'custom_lnp_review',
        'intake_mode' => BookingProductSettings::INTAKE_SERVICE_FIRST,
        'offer_describe' => true,
        'show_durations' => false,
        'card_columns' => 2,
        'max_vehicles' => 1,
        'header_color' => $cerulean,
        'background' => 'none',
        'concern_choices' => [
            'Check engine / warning light',
            'Electrical',
            'Starting / charging',
            'Brakes',
            'Steering / suspension',
            'Heating / air conditioning',
            'Maintenance',
            'Engine / drivability',
            'Pre-purchase inspection',
            'Other',
        ],
        'public_demo' => true,
    ]);

    // Idempotent catalog rebuild for this review tenant only (tenant DB, not app code).
    BookingService::query()->delete();

    $option = static function (string $label, bool $details = false): array {
        return [
            'key' => Str::slug($label),
            'label' => $label,
            'details_required' => $details || str_contains(strtolower($label), 'something else') || str_contains(strtolower($label), 'not sure'),
        ];
    };
    $stage = static function (array $labels) use ($option): array {
        return [
            'heading' => '',
            'items' => array_map(static fn (string $label): array => $option($label), $labels),
        ];
    };

    $catalog = [
        [
            'name' => 'Check engine light & diagnostics',
            'slug' => 'cel-diagnostics',
            'description' => 'Warning lights, stored codes, or something feels off — we diagnose before recommending parts.',
            'duration_minutes' => 60,
            'requires_approval' => true,
            'stage1' => ['Check engine light', 'Other warning light', 'Runs rough or stalls', 'Failed emissions', 'Not sure — describe below', 'Something else'],
        ],
        [
            'name' => 'Electrical & computer systems',
            'slug' => 'electrical',
            'description' => 'Batteries, charging, wiring, modules, and electrical concerns.',
            'duration_minutes' => 60,
            'requires_approval' => true,
            'stage1' => ['Battery / won’t hold charge', 'Dim lights or slow crank', 'Alternator / charging concern', 'Wiring or fuse issue', 'Something else'],
        ],
        [
            'name' => 'Starting & charging',
            'slug' => 'starting-charging',
            'description' => 'No-start, slow crank, or starter/charging system concerns.',
            'duration_minutes' => 45,
            'requires_approval' => true,
            'stage1' => ['Won’t start', 'Clicks but won’t turn over', 'Slow crank', 'Jump-start only works', 'Something else'],
        ],
        [
            'name' => 'Brakes',
            'slug' => 'brakes',
            'description' => 'Noises, pedal feel, and stopping performance.',
            'duration_minutes' => 60,
            'requires_approval' => false,
            'stage1' => ['Front', 'Rear', 'Front and rear', 'Not sure'],
            'stage2' => ['Squealing', 'Grinding', 'Soft or low pedal', 'Pulsation', 'Pulls when braking', 'Inspection only', 'Something else'],
        ],
        [
            'name' => 'Steering & suspension',
            'slug' => 'steering-suspension',
            'description' => 'Noises, pull, worn parts, and ride concerns.',
            'duration_minutes' => 60,
            'requires_approval' => false,
            'stage1' => ['Clunk or rattle', 'Pulls to one side', 'Uneven tire wear', 'Wander or loose steering', 'Something else'],
        ],
        [
            'name' => 'Heating & air conditioning',
            'slug' => 'hvac',
            'description' => 'Cabin heat, A/C performance, and related concerns.',
            'duration_minutes' => 60,
            'requires_approval' => false,
            'stage1' => ['No cold air', 'Weak airflow', 'Strange smell', 'No heat', 'Something else'],
        ],
        [
            'name' => 'Maintenance',
            'slug' => 'maintenance',
            'description' => 'Oil, fluids, filters, and routine inspections.',
            'duration_minutes' => 45,
            'requires_approval' => false,
            'stage1' => ['Oil change', 'Fluids / filters', 'Multi-point inspection', 'Something else'],
        ],
        [
            'name' => 'Engine & drivability',
            'slug' => 'engine-drivability',
            'description' => 'Performance, noises, leaks, or drivability concerns.',
            'duration_minutes' => 60,
            'requires_approval' => true,
            'stage1' => ['Loss of power', 'Noise', 'Leak', 'Overheating', 'Something else'],
        ],
        [
            'name' => 'Pre-purchase inspection',
            'slug' => 'ppi',
            'description' => 'Independent inspection before you buy a vehicle.',
            'duration_minutes' => 90,
            'requires_approval' => false,
            'stage1' => ['Used vehicle PPI', 'Something else'],
        ],
        // Review-only mobile card so service-address UX can be captured without expanding dispatch scope.
        [
            'name' => 'Mobile battery test or replacement',
            'slug' => 'mobile-battery',
            'description' => 'On-site battery test or replacement (review fixture for service-address flow).',
            'duration_minutes' => 45,
            'requires_approval' => false,
            'location_mode' => 'mobile',
            'stage1' => ['Test only', 'Replacement if needed', 'Something else'],
        ],
    ];

    foreach ($catalog as $i => $card) {
        BookingService::query()->create([
            'name' => $card['name'],
            'slug' => $card['slug'],
            'description' => $card['description'],
            'duration_minutes' => $card['duration_minutes'],
            'is_public' => true,
            'location_mode' => $card['location_mode'] ?? 'shop',
            'requires_approval' => $card['requires_approval'],
            'position' => $i + 1,
            'stages' => [
                '1' => $stage($card['stage1']),
                '2' => $stage($card['stage2'] ?? []),
            ],
        ]);
    }

    // Synthetic verified-style customer + vehicle (local review only).
    $customer = Customer::query()->updateOrCreate(
        ['email' => 'alex.reviewer@example.test'],
        [
            'first_name' => 'Alex',
            'last_name' => 'Reviewer',
            'phone' => '+17195550142',
            'email' => 'alex.reviewer@example.test',
        ]
    );
    Vehicle::query()->updateOrCreate(
        ['customer_id' => $customer->id, 'vin' => '1HGCM82633A004352'],
        [
            'customer_id' => $customer->id,
            'year' => 2016,
            'make' => 'Honda',
            'model' => 'Civic',
            'vin' => '1HGCM82633A004352',
        ]
    );
});

$offered = $tenant->fresh()->run(fn () => BookingService::query()->offered()->count());
$channels = $tenant->fresh()->run(fn () => implode(',', app(Ark\Saas\Booking\BookingIdentity::class)->channels()));

$out = [
    'evidence' => 'book-apt-phase-1a-2026-12-04',
    'tenant' => (string) $tenant->getTenantKey(),
    'host' => $host,
    'review_url' => 'http://'.$host.'/book',
    'staff_url' => 'http://'.$host.'/app/login',
    'builder_url' => 'http://'.$host.'/app/booking-builder',
    'embed_url' => 'http://'.$host.'/book?embed=1',
    'owner_email' => $email,
    'owner_password_hint' => 'lnp-phase1a-review-only (local synthetic only)',
    'public_demo' => PublicDemo::is($tenant->fresh()),
    'data_class' => ShopDataClass::of($tenant->fresh()),
    'services_offered' => $offered,
    'verify_channels' => $channels,
    'brand' => [
        'header_color' => $cerulean,
        'marketing_accent_goldenrod' => $goldenrod,
        'marketing_ink_charcoal' => $charcoal,
        'shop_name' => $shopName,
    ],
    'mode' => 'appointment_request',
    'comms' => 'PublicDemo simulated verification only — no SMS/email to real people',
];

$path = dirname(__FILE__).'/SETUP_RESULT.json';
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
echo "Wrote {$path}\n";
echo "Review URL: http://{$host}/book\n";
