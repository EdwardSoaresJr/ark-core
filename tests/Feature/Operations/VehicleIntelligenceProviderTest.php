<?php

use App\Ark\Vehicles\VehicleIntelligenceManager;
use Illuminate\Support\Facades\Http;

test('vehicle intelligence falls back from unavailable partstech to nhtsa', function () {
    config()->set('services.partstech.username', 'ark');
    config()->set('services.partstech.api_key', 'secret');
    config()->set('services.partstech.api_base_url', 'https://partstech.test');

    Http::fake([
        'partstech.test/*' => Http::response([], 500),
        'vpic.nhtsa.dot.gov/*' => Http::response([
            'Results' => [[
                'ModelYear' => '2019',
                'Make' => 'Toyota',
                'Model' => 'RAV4',
                'Trim' => 'XLE',
                'EngineModel' => '2.5L',
                'DriveType' => 'All-Wheel Drive',
                'TransmissionStyle' => 'Automatic',
                'FuelTypePrimary' => 'Gasoline',
                'BodyClass' => 'Sport Utility Vehicle',
            ]],
        ]),
    ]);

    $identity = app(VehicleIntelligenceManager::class)->decodeVin('2T3RFREV6KW020202');

    expect($identity)->not->toBeNull()
        ->and($identity->source)->toBe('nhtsa')
        ->and($identity->drivetrain?->value)->toBe('awd')
        ->and($identity->transmission?->label())->toBe('Automatic')
        ->and($identity->normalizedVehicleKey)->toBe('2019-toyota-rav4-xle-2-5l-awd-automatic');
});

test('standalone vehicle intelligence decodes vin through nhtsa without partstech', function () {
    config()->set('services.partstech.username', 'ark');
    config()->set('services.partstech.api_key', 'secret');
    config()->set('services.partstech.api_base_url', 'https://partstech.test');

    Http::fake(function (\Illuminate\Http\Client\Request $request) {
        if (str_contains($request->url(), '/oauth/access')) {
            return Http::response(['accessToken' => 'token']);
        }

        if (str_contains($request->url(), '/catalog/vin/')) {
            return Http::response([[
                'vin' => '2T3RFREV6KW020202',
                'vinDecode' => [
                    'year' => '2019',
                    'make' => 'Toyota',
                    'model' => 'RAV4',
                    'submodel' => 'XLE',
                    'engine' => '2.5L',
                ],
            ]]);
        }

        return Http::response([
            'Results' => [[
                'ModelYear' => '2019',
                'Make' => 'Toyota',
                'Model' => 'Wrong Model',
                'Trim' => 'Wrong Trim',
                'DriveType' => 'All-Wheel Drive',
                'TransmissionStyle' => 'Automatic',
            ]],
        ]);
    });

    $identity = app(VehicleIntelligenceManager::class)->decodeVin('2T3RFREV6KW020202');

    expect($identity)->not->toBeNull()
        ->and($identity->source)->toBe('nhtsa')
        ->and($identity->make)->toBe('Toyota')
        ->and($identity->model)->toBe('Wrong Model')
        ->and($identity->trim)->toBe('Wrong Trim')
        ->and($identity->drivetrain?->label())->toBe('AWD')
        ->and($identity->transmission?->label())->toBe('Automatic');
});

test('standalone nhtsa payload normalizes to a canonical vehicle key', function () {
    config()->set('services.partstech.username', 'ark');
    config()->set('services.partstech.api_key', 'secret');
    config()->set('services.partstech.api_base_url', 'https://partstech.test');

    Http::fake([
        'https://partstech.test/oauth/access' => Http::response(['accessToken' => 'token']),
        'https://partstech.test/catalog/*' => Http::response([[
            'vin' => '2T3RFREV6KW020202',
            'vinDecode' => [
                'year' => '2019',
                'make' => 'Toyota',
                'model' => 'RAV4',
                'submodel' => 'XLE',
                'engine' => '2.5L',
                'driveType' => 'AWD',
                'transmission' => 'Auto',
                'fuelType' => 'Gasoline',
                'body' => 'Sport Utility Vehicle',
            ],
        ]]),
    ]);

    Http::fake([
        'vpic.nhtsa.dot.gov/*' => Http::response([
            'Results' => [[
                'ModelYear' => '2019',
                'Make' => 'Toyota',
                'Model' => 'RAV4',
                'Trim' => 'XLE',
                'EngineModel' => '2.5L',
                'DriveType' => 'All-Wheel Drive',
                'TransmissionStyle' => 'Automatic',
                'FuelTypePrimary' => 'Gasoline',
                'BodyClass' => 'Sport Utility Vehicle',
            ]],
        ]),
    ]);

    $nhtsa = app(VehicleIntelligenceManager::class)->decodeVin('2T3RFREV6KW020202');

    expect($nhtsa)->not->toBeNull()
        ->and($nhtsa->source)->toBe('nhtsa')
        ->and($nhtsa->normalizedVehicleKey)->not->toBeNull()
        ->and($nhtsa->drivetrain?->value)->toBe('awd')
        ->and($nhtsa->transmission?->label())->toBe('Automatic');
});

test('standalone plate decode stays unavailable without a shop parts catalog', function () {
    config()->set('services.partstech.username', 'ark');
    config()->set('services.partstech.api_key', 'secret');
    config()->set('services.partstech.api_base_url', 'https://partstech.test');

    Http::fake(function (\Illuminate\Http\Client\Request $request) {
        if (str_contains($request->url(), '/oauth/access')) {
            return Http::response(['accessToken' => 'token']);
        }

        if (str_contains($request->url(), '/catalog/plate/')) {
            return Http::response([[
                'vin' => '2T3RFREV6KW020202',
                'vinDecode' => [
                    'year' => '2019',
                    'make' => 'Toyota',
                    'model' => 'RAV4',
                ],
            ]]);
        }

        if (str_contains($request->url(), '/catalog/vin/')) {
            return Http::response([[
                'vin' => '2T3RFREV6KW020202',
                'vinDecode' => [
                    'year' => '2019',
                    'make' => 'Toyota',
                    'model' => 'RAV4',
                    'submodel' => 'XLE',
                    'engine' => '2.5L',
                    'driveType' => 'AWD',
                    'transmission' => 'Auto',
                ],
            ]]);
        }

        if (str_contains($request->url(), 'vpic.nhtsa.dot.gov')) {
            return Http::response([
                'Results' => [[
                    'ModelYear' => '2019',
                    'Make' => 'Toyota',
                    'Model' => 'RAV4',
                    'Trim' => 'XLE',
                ]],
            ]);
        }

        return Http::response([], 500);
    });

    $identity = app(VehicleIntelligenceManager::class)->decodePlate('abc123', 'co');

    expect($identity)->toBeNull();


    $vin = app(VehicleIntelligenceManager::class)->decodeVin('2T3RFREV6KW020202');
    expect($vin)->not->toBeNull()
        ->and($vin->source)->toBe('nhtsa')
        ->and($vin->make)->toBe('Toyota');
});
