<?php

use App\Ark\Operations\Conversations\ConversationCanonical;
use App\Ark\Operations\Conversations\ConversationResolver;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\PhoneNumber;

it('defaults the write gate off and enables standalone when the master switch is true', function (): void {
    config([
        'ark-communications.canonical_authority' => false,
        'ark-communications.canonical_authority_tenants' => [],
    ]);
    expect(app(ConversationCanonical::class)->writesEnabled())->toBeFalse();

    config(['ark-communications.canonical_authority' => true]);
    expect(app(ConversationCanonical::class)->writesEnabled())->toBeTrue();
});

it('enables only allowlisted tenant keys when a shared-host allowlist is set', function (): void {
    $lnp = '5a2384d9-0669-46eb-b747-2b851cb46262';
    $other = '00000000-0000-0000-0000-000000000099';

    config([
        'ark-communications.canonical_authority' => true,
        'ark-communications.canonical_authority_tenants' => [$lnp],
    ]);

    // No tenant context (CLI / mis-initialized worker) must not inherit another shop's gate.
    expect(app(ConversationCanonical::class)->writesEnabled())->toBeFalse();

    app()->instance('ark.communications.tenant_key', $lnp);
    expect(app(ConversationCanonical::class)->writesEnabled())->toBeTrue();

    app()->instance('ark.communications.tenant_key', $other);
    expect(app(ConversationCanonical::class)->writesEnabled())->toBeFalse();

    app()->forgetInstance('ark.communications.tenant_key');
});

it('still resolves historical redirects when the tenant write gate is off', function (): void {
    config([
        'ark-communications.canonical_authority' => true,
        'ark-communications.canonical_authority_tenants' => [],
    ]);

    $phone = PhoneNumber::normalize('7195554099');
    $resolver = app(ConversationResolver::class);
    $endpoint = $resolver->forPhone($phone);
    $customer = Customer::query()->create([
        'first_name' => 'Scope',
        'last_name' => 'Gate',
        'phone' => $phone,
        'email' => 'scope-gate@example.test',
    ]);
    $hub = $resolver->forCustomer($customer);
    $endpoint->refresh();

    config([
        'ark-communications.canonical_authority' => true,
        'ark-communications.canonical_authority_tenants' => ['not-this-tenant'],
    ]);
    app()->forgetInstance('ark.communications.tenant_key');

    expect(app(ConversationCanonical::class)->writesEnabled())->toBeFalse()
        ->and(app(ConversationCanonical::class)->resolve($endpoint->fresh())->id)->toBe($hub->id);
});
