<?php

namespace App\Ark\Operations\Customers;

use App\Ark\Operations\Conversations\EnsureCustomerConversationHub;
use App\Ark\Operations\Encounters\EncounterSource;
use App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog;
use App\Ark\Operations\Intake\IntakeWorkspaceSession;
use App\Ark\Operations\Leads\LeadContactPreference;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerStoreController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $settings = ShopSettings::current();
        $selectable = CanonicalBillingClassCatalog::selectableForCustomers($settings);
        $customerTypes = collect($selectable)->pluck('name')->all();
        $classKeys = collect($selectable)->pluck('key')->all();
        $defaultKey = $settings->defaultBillingClassKey();
        $defaultName = $settings->defaultBillingClassName();

        $intakeCreate = $request->boolean('intake');

        if ($request->input('contact_preference') === '') {
            $request->merge(['contact_preference' => null]);
        }

        $rules = [
            ...CustomerIdentityAttributes::rules(intake: $intakeCreate),
            'phone' => [$intakeCreate ? 'required' : 'nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'contact_preference' => ['nullable', Rule::enum(LeadContactPreference::class)],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:32'],
            'postal_code' => ['nullable', 'string', 'max:16'],
            'referral_source' => ['nullable', Rule::enum(EncounterSource::class)],
            'billing_class_key' => ['nullable', 'string', Rule::in($classKeys)],
            'customer_type' => ['nullable', Rule::in($customerTypes)],
            'notes' => ['nullable', 'string'],
            'intake' => ['nullable', 'boolean'],
        ];

        $validator = validator($request->all(), $rules);
        $validator->after(CustomerIdentityAttributes::afterValidation());
        $data = $validator->validate();
        $data = CustomerIdentityAttributes::normalize($data);

        if (filled($data['billing_class_key'] ?? null)) {
            unset($data['customer_type']);
        } elseif (filled($data['customer_type'] ?? null)) {
            unset($data['billing_class_key']);
        } else {
            $data['billing_class_key'] = in_array($defaultKey, $classKeys, true)
                ? $defaultKey
                : ($classKeys[0] ?? 'retail');
            unset($data['customer_type']);
        }
        $returnToIntake = $request->boolean('intake');
        $returnToSchedule = $request->input('return_to') === 'schedule';
        unset($data['intake'], $data['return_to']);

        $customer = Customer::query()->create($data);
        app(EnsureCustomerConversationHub::class)->whenEligibleEmailPresent($customer);

        if ($returnToSchedule) {
            $scheduleContext = array_filter([
                'customer' => $customer->id,
                'conversation' => $request->integer('schedule_conversation') ?: null,
                'starts_at' => $request->filled('schedule_starts_at') ? (string) $request->string('schedule_starts_at') : null,
                'ends_at' => $request->filled('schedule_ends_at') ? (string) $request->string('schedule_ends_at') : null,
                'duration_minutes' => $request->integer('schedule_duration_minutes') ?: null,
                'technician_user_id' => $request->integer('schedule_technician_user_id') ?: null,
                'workstation_id' => $request->integer('schedule_workstation_id') ?: null,
            ]);

            return redirect()
                ->to(\App\Ark\Operations\Appointments\ScheduleUrl::to($scheduleContext))
                ->with('status', 'Customer added · finish scheduling. Vehicle can wait until they arrive.');
        }

        if ($returnToIntake) {
            return redirect()
                ->to(IntakeWorkspaceSession::routeFromRequestOrInput($request, [
                    'customer_id' => $customer->id,
                ]))
                ->with('status', 'Customer added · '.$customer->name);
        }

        return redirect()->route('operations.customers.show', $customer);
    }
}
