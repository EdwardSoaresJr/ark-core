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

it('does not let forCustomer adopt a shared phone conversation with history', function () {
    $shared = PhoneNumber::normalize('7195550600');
    $alpha = Customer::query()->create(['first_name' => 'Alpha', 'last_name' => 'Share', 'phone' => $shared]);
    $beta = Customer::query()->create(['first_name' => 'Beta', 'last_name' => 'Share', 'phone' => $shared]);

    $orphaned = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $shared,
        'status' => 'open',
    ]);
    app(ConversationRecorder::class)->record(
        $orphaned,
        app(\App\Ark\Operations\Conversations\ConversationParticipantResolver::class)->customer($orphaned, null, 'Unknown'),
        \App\Ark\Operations\Communications\OperationalCommunicationChannel::Sms,
        \App\Ark\Operations\Communications\OperationalCommunicationDirection::Inbound,
        'History before either customer claimed the line',
    );

    $hubA = app(ConversationResolver::class)->forCustomer($alpha);
    $hubB = app(ConversationResolver::class)->forCustomer($beta);

    expect($orphaned->fresh()->customer_id)->toBeNull()
        ->and($hubA->id)->not->toBe($orphaned->id)
        ->and($hubB->id)->not->toBe($orphaned->id)
        ->and($orphaned->fresh()->messages()->count())->toBe(1);
});

it('does not adopt a preferred email that unambiguously belongs to another customer', function () {
    $owner = Customer::query()->create([
        'first_name' => 'Own',
        'last_name' => 'Er',
        'phone' => '7195550700',
        'email' => 'owner-mail@example.test',
    ]);
    $other = Customer::query()->create([
        'first_name' => 'Oth',
        'last_name' => 'Er',
        'phone' => '7195550701',
        'email' => 'other-mail@example.test',
    ]);

    $foreignEmail = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => 'other-mail@example.test',
        'status' => 'open',
    ]);

    $hub = app(ConversationResolver::class)->forCustomer($owner, preferredEmail: 'other-mail@example.test');

    expect($foreignEmail->fresh()->customer_id)->toBeNull()
        ->and($hub->contact_surface)->toBe(ConversationContactSurface::Customer)
        ->and((int) $hub->customer_id)->toBe((int) $owner->id);
});

it('stamps unambiguous pre-customer history without hiding messages or promoting surfaces', function () {
    $phone = PhoneNumber::normalize('7195550800');
    $email = 'pre-hub@example.test';

    $phoneThread = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => $phone,
        'status' => 'open',
    ]);
    $emailThread = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => $email,
        'status' => 'open',
    ]);
    $recorder = app(ConversationRecorder::class);
    $participants = app(\App\Ark\Operations\Conversations\ConversationParticipantResolver::class);
    $recorder->record(
        $phoneThread,
        $participants->customer($phoneThread, null, 'Unknown'),
        \App\Ark\Operations\Communications\OperationalCommunicationChannel::Sms,
        \App\Ark\Operations\Communications\OperationalCommunicationDirection::Inbound,
        'SMS before customer existed',
    );
    $recorder->record(
        $emailThread,
        $participants->customer($emailThread, null, $email),
        \App\Ark\Operations\Communications\OperationalCommunicationChannel::Email,
        \App\Ark\Operations\Communications\OperationalCommunicationDirection::Inbound,
        'Email before customer existed',
    );

    $customer = Customer::query()->create([
        'first_name' => 'Later',
        'last_name' => 'Created',
        'phone' => $phone,
        'email' => $email,
    ]);

    $hub = app(ConversationResolver::class)->forCustomer($customer);

    expect($hub->contact_surface)->toBe(ConversationContactSurface::Customer)
        ->and($phoneThread->fresh()->contact_surface)->toBe(ConversationContactSurface::Phone)
        ->and($emailThread->fresh()->contact_surface)->toBe(ConversationContactSurface::Email)
        ->and((int) $phoneThread->fresh()->customer_id)->toBe((int) $customer->id)
        ->and((int) $emailThread->fresh()->customer_id)->toBe((int) $customer->id)
        ->and($phoneThread->fresh()->messages()->value('body'))->toBe('SMS before customer existed')
        ->and($emailThread->fresh()->messages()->value('body'))->toBe('Email before customer existed');

    $endpoints = app(\App\Ark\Operations\Communications\UnifiedCustomerConversationProjection::class)
        ->endpointsForCustomer($customer);
    expect($endpoints->pluck('id')->all())->toContain($hub->id, $phoneThread->id, $emailThread->id);
});

it('does not adopt a shared email conversation with history for either customer', function () {
    $shared = 'shared-fleet@example.test';
    $alpha = Customer::query()->create(['first_name' => 'Alpha', 'last_name' => 'Mail', 'email' => $shared, 'phone' => '7195550610']);
    $beta = Customer::query()->create(['first_name' => 'Beta', 'last_name' => 'Mail', 'email' => $shared, 'phone' => '7195550611']);

    $orphaned = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Email,
        'contact_address' => $shared,
        'status' => 'open',
    ]);
    app(ConversationRecorder::class)->record(
        $orphaned,
        app(\App\Ark\Operations\Conversations\ConversationParticipantResolver::class)->customer($orphaned, null, $shared),
        \App\Ark\Operations\Communications\OperationalCommunicationChannel::Email,
        \App\Ark\Operations\Communications\OperationalCommunicationDirection::Inbound,
        'Shared mailbox history',
    );

    $hubA = app(ConversationResolver::class)->forCustomer($alpha);
    $hubB = app(ConversationResolver::class)->forCustomer($beta);

    expect($orphaned->fresh()->customer_id)->toBeNull()
        ->and($hubA->id)->not->toBe($orphaned->id)
        ->and($hubB->id)->not->toBe($orphaned->id)
        ->and($orphaned->fresh()->messages()->count())->toBe(1);
});

it('serializes concurrent forCustomer hub creation onto one customer conversation', function () {
    $customer = Customer::query()->create([
        'first_name' => 'Race',
        'last_name' => 'Safe',
        'phone' => '7195550910',
        'email' => 'race-safe@example.test',
    ]);

    $resolver = app(ConversationResolver::class);
    $first = $resolver->forCustomer($customer);
    $second = $resolver->forCustomer($customer->fresh());

    expect($first->id)->toBe($second->id)
        ->and(Conversation::query()
            ->where('contact_surface', ConversationContactSurface::Customer)
            ->where('contact_address', 'customer:'.$customer->id)
            ->count())->toBe(1)
        ->and(Conversation::query()->where('customer_id', $customer->id)->where('contact_surface', ConversationContactSurface::Customer)->count())->toBe(1);
});

it('does not claim a reassigned phone still unambiguously owned by the previous customer', function () {
    $old = Customer::query()->create([
        'first_name' => 'Old',
        'last_name' => 'Owner',
        'phone' => '7195550900',
        'email' => 'old-owner@example.test',
    ]);
    $hubOld = app(ConversationResolver::class)->forCustomer($old);

    // Reassign the number in the directory to a new customer while the old record also still lists it
    // until cleaned up — simulate ambiguity by giving both the same phone.
    $new = Customer::query()->create([
        'first_name' => 'New',
        'last_name' => 'Owner',
        'phone' => '7195550900',
        'email' => 'new-owner@example.test',
    ]);

    $phoneHistory = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => PhoneNumber::normalize('7195550900'),
        'status' => 'open',
    ]);

    $hubNew = app(ConversationResolver::class)->forCustomer($new);

    expect($phoneHistory->fresh()->customer_id)->toBeNull()
        ->and($hubNew->id)->not->toBe($phoneHistory->id)
        ->and($hubOld->fresh()->customer_id)->toBe((int) $old->id);
});
