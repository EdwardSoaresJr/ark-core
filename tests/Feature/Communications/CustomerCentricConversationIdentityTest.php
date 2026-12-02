<?php

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationRecorder;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\Vehicles\Vehicle;
it('opens one customer hub for SMS and email instead of separate channel threads', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Pat',
        'last_name' => 'Owner',
        'phone' => '7195550100',
        'email' => 'owner@example.test',
    ]);

    $resolver = app(ConversationResolver::class);
    $sms = $resolver->forPhone($customer->phone);
    $email = $resolver->forEmail($customer->email);
    $hub = $resolver->forCustomer($customer);

    expect($sms->id)->toBe($hub->id)
        ->and($email->id)->toBe($hub->id)
        ->and($hub->contact_surface)->toBe(ConversationContactSurface::Customer)
        ->and((int) $hub->customer_id)->toBe((int) $customer->id);

    expect(Conversation::query()->where('customer_id', $customer->id)->count())->toBe(1);
});

it('keeps shared phone numbers unresolved instead of merging customers', function () {
    Customer::query()->create(['first_name' => 'Alpha', 'last_name' => 'One', 'phone' => '7195550200']);
    Customer::query()->create(['first_name' => 'Beta', 'last_name' => 'Two', 'phone' => '7195550200']);

    $conversation = app(ConversationResolver::class)->forPhone('7195550200');

    expect($conversation->contact_surface)->toBe(ConversationContactSurface::Phone)
        ->and($conversation->customer_id)->toBeNull()
        ->and($conversation->contact_address)->toBe(PhoneNumber::normalize('7195550200'));
});

it('supports customers with email only and no phone', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Mail',
        'last_name' => 'Only',
        'phone' => null,
        'email' => 'email-only@example.test',
    ]);

    $conversation = app(ConversationResolver::class)->forCustomer($customer);

    expect($conversation->contact_surface)->toBe(ConversationContactSurface::Customer)
        ->and((int) $conversation->customer_id)->toBe((int) $customer->id);
});

it('records inbound SMS and outbound email on the same customer conversation', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Multi',
        'last_name' => 'Channel',
        'phone' => '7195550300',
        'email' => 'multi@example.test',
    ]);
    $recorder = app(ConversationRecorder::class);
    $inbound = $recorder->recordInboundSms(
        normalizedPhone: PhoneNumber::normalize('7195550300'),
        body: 'Can you look at the brakes?',
        providerMessageSid: 'SM_IN_1',
        customer: $customer,
    );
    $hub = app(ConversationResolver::class)->forCustomer($customer);
    $outboundEmail = $recorder->recordSystemEmail(
        $hub,
        'multi@example.test',
        'Estimate attached',
        ['demo_synthetic' => true, 'subject' => 'Estimate'],
    );

    expect($inbound->conversation_id)->toBe($outboundEmail->conversation_id)
        ->and($inbound->conversation_id)->toBe($hub->id);

    $conversation = Conversation::query()->findOrFail($inbound->conversation_id);
    expect($conversation->contact_surface)->toBe(ConversationContactSurface::Customer)
        ->and($conversation->messages()->count())->toBe(2);
});

it('does not attach every open repair order when inbound SMS arrives', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Open',
        'last_name' => 'Orders',
        'phone' => '7195550400',
    ]);
    $vehicle = Vehicle::query()->create([
        'customer_id' => $customer->id,
        'year' => 2016,
        'make' => 'Toyota',
        'model' => 'Camry',
    ]);
    $openA = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::InProgress->value,
        'concern_summary' => 'Brakes',
    ]);
    $openB = RepairOrder::query()->create([
        'customer_id' => $customer->id,
        'vehicle_id' => $vehicle->id,
        'status' => RepairOrderStatus::InProgress->value,
        'concern_summary' => 'Oil leak',
    ]);

    $message = app(ConversationRecorder::class)->recordInboundSms(
        normalizedPhone: PhoneNumber::normalize('7195550400'),
        body: 'Checking in',
        providerMessageSid: 'SM_IN_2',
        customer: $customer,
    );

    $linkedRoIds = $message->conversation->links()
        ->where('linkable_type', (new RepairOrder)->getMorphClass())
        ->pluck('linkable_id')
        ->map(fn ($id): int => (int) $id)
        ->all();

    expect($linkedRoIds)->not->toContain((int) $openA->id)
        ->and($linkedRoIds)->not->toContain((int) $openB->id);
});

it('preserves an existing customer hub when contact details change', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Stable',
        'last_name' => 'Hub',
        'phone' => '7195550500',
        'email' => 'before@example.test',
    ]);

    $hub = app(ConversationResolver::class)->forCustomer($customer);
    $customer->forceFill(['phone' => '7195550501', 'email' => 'after@example.test'])->save();

    $again = app(ConversationResolver::class)->forCustomer($customer->fresh());

    expect($again->id)->toBe($hub->id)
        ->and((int) $again->customer_id)->toBe((int) $customer->id);
});
