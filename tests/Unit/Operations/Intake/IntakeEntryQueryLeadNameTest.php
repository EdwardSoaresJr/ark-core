<?php

use App\Ark\Operations\Intake\IntakeEntryQuery;
use App\Ark\Operations\Leads\Lead;
use App\Ark\Operations\Leads\LeadSource;
use App\Ark\Operations\Leads\LeadState;

test('fromLead carries explicit first and last name with phone', function (): void {
    $lead = new Lead([
        'id' => 42,
        'source' => LeadSource::Website,
        'state' => LeadState::Received,
        'concern' => 'Brakes squeal',
        'contact_name' => 'Maria Hernandez',
        'contact_phone' => '7195550142',
        'contact_email' => 'maria@example.test',
    ]);
    $lead->id = 42;

    $params = IntakeEntryQuery::fromLead($lead);

    expect($params)->toMatchArray([
        'lead_id' => 42,
        'first_name' => 'Maria',
        'last_name' => 'Hernandez',
        'phone' => '7195550142',
        'email' => 'maria@example.test',
        'q' => 'Maria Hernandez',
        'concern' => 'Brakes squeal',
    ]);
});

test('fromLead prefers contact_name parts and falls back to metadata names', function (): void {
    $lead = new Lead([
        'id' => 7,
        'source' => LeadSource::Website,
        'state' => LeadState::Received,
        'concern' => 'Oil change',
        'contact_name' => null,
        'contact_phone' => '7195550199',
        'metadata' => [
            'first_name' => 'Jordan',
            'last_name' => 'Lee',
        ],
    ]);
    $lead->id = 7;

    $params = IntakeEntryQuery::fromLead($lead);

    expect($params['first_name'])->toBe('Jordan')
        ->and($params['last_name'])->toBe('Lee')
        ->and($params['q'])->toBe('Jordan Lee');
});

test('fromLead keeps single-word names without inventing a surname', function (): void {
    $lead = new Lead([
        'id' => 9,
        'source' => LeadSource::Website,
        'state' => LeadState::Received,
        'concern' => 'Quote',
        'contact_name' => 'Madonna',
        'contact_phone' => '7195550100',
    ]);
    $lead->id = 9;

    $params = IntakeEntryQuery::fromLead($lead);

    expect($params['first_name'])->toBe('Madonna')
        ->and($params)->not->toHaveKey('last_name')
        ->and($params['q'])->toBe('Madonna');
});
