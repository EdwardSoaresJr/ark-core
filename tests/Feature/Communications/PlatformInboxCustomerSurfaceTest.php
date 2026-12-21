<?php

use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationWork;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\Workstations\WorkstationPresence;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use Database\Seeders\ArkAuthorizationSeeder;

beforeEach(function () {
    $this->seed(ArkAuthorizationSeeder::class);
    session([WorkstationPresence::SESSION_BIND_DISMISSED => true]);

    config()->set('services.ark_platform.communications_authority', true);
    config()->set('services.ark_platform.communications_inbox', true);
    config()->set('services.ark_platform.communications_core_mirror', false);

    ShopSettings::current()->persistTrusted([
        'platform_status' => 'connected',
        'platform_credential' => 'test-platform-credential',
        'platform_base_url' => 'https://cloud.test',
    ]);
});

test('Core inbox names the thread from the customer phone', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Maricruz Floor');
    $customer = $repairOrder->customer;
    $customer->forceFill(['phone' => '7195557700'])->save();
    $conversation = app(ConversationWork::class)->ensureForPhone('7195557700', $customer);
    $recorder = app(ConversationRecorder::class);
    $recorder->recordOutboundSmsToConversation(
        conversation: $conversation,
        actor: $advisor,
        body: 'Your estimate is ready.',
        providerMessageSid: 'SM-floor-out',
    );
    $recorder->recordInboundSms(
        normalizedPhone: '7195557700',
        body: 'Ok, please call me.',
        providerMessageSid: 'SM-floor-in',
        customer: $customer,
    );

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox'))
        ->assertRedirect();

    $this->actingAs($advisor)
        ->get(route('operations.communications.inbox', [
            'filter' => 'needs',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertSee('Maricruz Floor')
        ->assertSee('Your estimate is ready.')
        ->assertSee('Ok, please call me.')
        ->assertDontSee('Customer wrote last', false)
        ->assertSee('Needs attention')
        ->assertSee('Estimate received')
        ->assertSee('Scheduling')
        ->assertSee('Send Estimate')
        ->assertSee('Actions')
        ->assertSee(route('operations.communications.conversations.work', $conversation), false)
        ->assertDontSee('Mark handled', false)
        ->assertDontSee('No customer', false);
});

test('Core inbox fragment poll keeps Core messages', function () {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $repairOrder = repairOrderForCommunication(RepairOrderStatus::InProgress, 'Maricruz Floor');
    $customer = $repairOrder->customer;
    $customer->forceFill(['phone' => '7195557700'])->save();
    $conversation = app(ConversationWork::class)->ensureForPhone('7195557700', $customer);
    $recorder = app(ConversationRecorder::class);
    $recorder->recordOutboundSmsToConversation(
        conversation: $conversation,
        actor: $advisor,
        body: 'Your estimate is ready.',
        providerMessageSid: 'SM-floor-out-2',
    );
    $recorder->recordInboundSms(
        normalizedPhone: '7195557700',
        body: 'Ok, please call me.',
        providerMessageSid: 'SM-floor-in-2',
        customer: $customer,
    );

    $this->actingAs($advisor)
        ->getJson(route('operations.communications.workspace.fragment', [
            'section' => 'inbox',
            'conversation' => $conversation->id,
        ]))
        ->assertOk()
        ->assertJsonPath('unchanged', false)
        ->assertSee('Maricruz Floor', false)
        ->assertSee('Your estimate is ready.', false)
        ->assertSee('Ok, please call me.', false);
});
