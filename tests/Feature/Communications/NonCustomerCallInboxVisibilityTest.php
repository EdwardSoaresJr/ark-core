<?php

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Telephony\CallSession;
use App\Ark\Operations\Telephony\CallSessionDirection;
use App\Ark\Operations\Telephony\CallSessionStatus;
use App\Ark\Platform\Communications\PlatformCommunicationsInboxProjection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('projects new outbound and answered inbound non-customer calls into the inbox without recordings or duplicates', function () {
    $user = User::factory()->create();

    $first = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAwarranty00000000000000000000001',
        'direction' => CallSessionDirection::Outbound,
        'from_number' => 'sip:wp820@lnp-chelton.sip.twilio.com',
        'to_number' => '+13037998613',
        'normalized_from' => '7194136227',
        'normalized_to' => '3037998613',
        'status' => CallSessionStatus::Completed,
        'customer_id' => null,
        'repair_order_id' => null,
        'recording_url' => null,
        'started_at' => now()->subHours(3),
        'ended_at' => now()->subHours(3)->addMinutes(8),
    ]);

    $second = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAwarranty00000000000000000000002',
        'direction' => CallSessionDirection::Outbound,
        'from_number' => 'sip:wp820@lnp-chelton.sip.twilio.com',
        'to_number' => '+13037998613',
        'normalized_from' => '7194136227',
        'normalized_to' => '3037998613',
        'status' => CallSessionStatus::Completed,
        'customer_id' => null,
        'repair_order_id' => null,
        'recording_url' => null,
        'started_at' => now()->subHour(),
        'ended_at' => now()->subHour()->addMinutes(5),
    ]);

    $inbound = CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAunknownin0000000000000000000001',
        'direction' => CallSessionDirection::Inbound,
        'from_number' => '+18633036333',
        'to_number' => '+17194136227',
        'normalized_from' => '8633036333',
        'normalized_to' => '7194136227',
        'status' => CallSessionStatus::Completed,
        'customer_id' => null,
        'repair_order_id' => null,
        'recording_url' => null,
        'started_at' => now()->subMinutes(30),
        'answered_at' => now()->subMinutes(30)->addSeconds(5),
        'ended_at' => now()->subMinutes(28),
    ]);

    $warrantyConvs = Conversation::query()
        ->where('contact_surface', ConversationContactSurface::Phone)
        ->where('contact_address', '3037998613')
        ->get();

    expect($warrantyConvs)->toHaveCount(1);
    expect($warrantyConvs->first()->customer_id)->toBeNull();
    expect($first->fresh()->conversation_id)->toBe($warrantyConvs->first()->id);
    expect($second->fresh()->conversation_id)->toBe($warrantyConvs->first()->id);

    $inboundConv = Conversation::query()
        ->where('contact_surface', ConversationContactSurface::Phone)
        ->where('contact_address', '8633036333')
        ->sole();

    expect($inboundConv->customer_id)->toBeNull();
    expect($inbound->fresh()->conversation_id)->toBe($inboundConv->id);

    $projection = app(PlatformCommunicationsInboxProjection::class)->inbox($user, null, 'all');
    $phones = collect($projection['list_items'] ?? [])->pluck('normalized_phone')->all();

    expect($phones)->toContain('3037998613');
    expect($phones)->toContain('8633036333');
});

it('projects historical orphan non-customer calls with null conversation_id into the inbox', function () {
    $user = User::factory()->create();

    $historical = CallSession::withoutEvents(fn () => CallSession::query()->create([
        'provider' => 'twilio',
        'provider_call_sid' => 'CAhistwarr00000000000000000000001',
        'direction' => CallSessionDirection::Outbound,
        'from_number' => 'sip:wp820@lnp-chelton.sip.twilio.com',
        'to_number' => '+13037998613',
        'normalized_from' => '7194136227',
        'normalized_to' => '3037998613',
        'status' => CallSessionStatus::Completed,
        'customer_id' => null,
        'conversation_id' => null,
        'repair_order_id' => null,
        'recording_url' => null,
        'started_at' => now()->subDays(2),
        'ended_at' => now()->subDays(2)->addMinutes(9),
    ]));

    expect(Conversation::query()->where('contact_address', '3037998613')->count())->toBe(0);

    $projection = app(PlatformCommunicationsInboxProjection::class)->inbox($user, null, 'all');
    $phones = collect($projection['list_items'] ?? [])->pluck('normalized_phone')->all();

    expect($phones)->toContain('3037998613');
    expect(Conversation::query()->where('contact_address', '3037998613')->count())->toBe(1);
    expect($historical->fresh()->conversation_id)->not->toBeNull();
});
