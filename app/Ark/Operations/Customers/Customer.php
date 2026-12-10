<?php

namespace App\Ark\Operations\Customers;

use App\Ark\Operations\Directory\CustomerContactAssignment;
use App\Ark\Operations\Leads\LeadContactNameParser;
use App\Ark\Operations\Leads\LeadContactPreference;
use App\Ark\Operations\PhoneNumber;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\Settings\ShopSettings;
use App\Ark\Operations\EstimatePricing\CanonicalBillingClassCatalog;
use App\Ark\Operations\Vehicles\Vehicle;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'legacy_arksms_customer_id',
    'first_name',
    'last_name',
    'identity_type',
    'business_name',
    'phone',
    'sms_consent_status',
    'sms_consent_at',
    'last_sms_delivery_status',
    'last_sms_delivered_at',
    'last_sms_failed_at',
    'last_sms_error_code',
    'messenger_psid',
    'messenger_page_id',
    'email',
    'contact_preference',
    'address_line_1',
    'address_line_2',
    'city',
    'state',
    'postal_code',
    'referral_source',
    'customer_type',
    'billing_class_key',
    'store_credit_balance_cents',
    'overpayment_disposition_default',
    'notes',
])]
class Customer extends Model implements AuthenticatableContract
{
    use Authenticatable;

    protected static function booted(): void
    {
        // billing_class_key is identity; customer_type is the display name legacy readers use.
        // Whichever the caller changed, the other follows the canonical registry.
        // Changing Individual ↔ Business never rewrites billing_class_key.
        static::saving(function (Customer $customer): void {
            if ($customer->identity_type === null || $customer->identity_type === '') {
                $customer->identity_type = CustomerIdentityType::Individual;
            }

            if ($customer->isBusiness()) {
                $customer->business_name = trim((string) $customer->business_name) ?: null;
                // Keep non-null name columns for legacy NOT NULL schema and older readers.
                if (! filled($customer->first_name)) {
                    $customer->first_name = '';
                }
                if (! filled($customer->last_name)) {
                    $customer->last_name = (string) ($customer->business_name ?? 'Business');
                }
            }

            if (! $customer->isDirty(['customer_type', 'billing_class_key'])) {
                return;
            }

            $settings = ShopSettings::current();

            if ($customer->isDirty('billing_class_key') && filled($customer->billing_class_key)) {
                $row = $settings->customerTypeRowByKeyOrName($customer->billing_class_key);
                if ($row !== null) {
                    $customer->customer_type = $row['name'];
                }

                return;
            }

            if ($customer->isDirty('customer_type')) {
                $row = $settings->customerTypeRowByKeyOrName(null, $customer->customer_type);
                $customer->billing_class_key = $row['key'] ?? null;
            }
        });

        // The last delivery result describes the main phone; a new number starts without one.
        static::updating(function (Customer $customer): void {
            if ($customer->isDirty('phone') && ! $customer->isDirty('last_sms_delivery_status')) {
                $customer->forceFill([
                    'last_sms_delivery_status' => null,
                    'last_sms_delivered_at' => null,
                    'last_sms_failed_at' => null,
                    'last_sms_error_code' => null,
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'identity_type' => CustomerIdentityType::class,
            'sms_consent_status' => CustomerSmsConsentStatus::class,
            'contact_preference' => LeadContactPreference::class,
            'overpayment_disposition_default' => \App\Ark\Operations\Financial\OverpaymentDisposition::class,
            'sms_consent_at' => 'datetime',
            'last_sms_delivered_at' => 'datetime',
            'last_sms_failed_at' => 'datetime',
        ];
    }

    public function identityType(): CustomerIdentityType
    {
        return $this->identity_type instanceof CustomerIdentityType
            ? $this->identity_type
            : CustomerIdentityType::Individual;
    }

    public function isBusiness(): bool
    {
        return $this->identityType() === CustomerIdentityType::Business;
    }

    public function isIndividual(): bool
    {
        return ! $this->isBusiness();
    }

    /**
     * The customer's catalog row: stored key first, then the display name (legacy rows).
     *
     * @return array<string, mixed>|null
     */
    public function billingClassRow(): ?array
    {
        return ShopSettings::current()->customerTypeRowByKeyOrName(
            $this->billing_class_key,
            $this->customer_type,
        );
    }

    public function billingClassKey(): ?string
    {
        return $this->billingClassRow()['key'] ?? null;
    }

    public function billingClassName(): string
    {
        return $this->billingClassRow()['name'] ?? (filled($this->customer_type) ? (string) $this->customer_type : 'Retail');
    }

    /**
     * Labor column this customer's class prices at (retail -> customer_pay). Unlinked classes use Retail.
     */
    public function billingClassLaborColumnKey(): string
    {
        return CanonicalBillingClassCatalog::laborColumnForClassRow($this->billingClassRow());
    }

    /**
     * Who the shop talks to on this account, by role. Assignments are routing only: they do not grant
     * portal access and do not make the contact financially liable (the customer record stays the payer).
     */
    public function contactAssignments(): HasMany
    {
        return $this->hasMany(CustomerContactAssignment::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function repairOrders(): HasMany
    {
        return $this->hasMany(RepairOrder::class);
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(\App\Ark\Operations\Recommendations\Recommendation::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(\App\Ark\Operations\Documents\Document::class);
    }

    public function getNameAttribute(): string
    {
        if ($this->isBusiness() && filled($this->business_name)) {
            return trim((string) $this->business_name);
        }

        $person = LeadContactNameParser::formatFullName($this->first_name, $this->last_name);

        return $person !== '' ? $person : (string) ($this->business_name ?: 'Customer');
    }

    /**
     * Explicit staff classification to Business. Never inferred from LLC/Inc. in a personal name.
     */
    public function classifyAsBusiness(string $businessName): void
    {
        $this->forceFill([
            'identity_type' => CustomerIdentityType::Business,
            'business_name' => trim($businessName),
            'first_name' => '',
            'last_name' => trim($businessName) !== '' ? trim($businessName) : 'Business',
        ])->save();
    }

    public function classifyAsIndividual(?string $firstName = null, ?string $lastName = null): void
    {
        $existingFirst = trim((string) $this->first_name);
        $existingLast = trim((string) $this->last_name);
        $business = trim((string) $this->business_name);

        $this->forceFill([
            'identity_type' => CustomerIdentityType::Individual,
            'business_name' => null,
            'first_name' => $firstName ?? ($existingFirst !== '' ? $existingFirst : 'Customer'),
            'last_name' => $lastName ?? ($existingLast !== '' && $existingLast !== $business
                ? $existingLast
                : 'Account'),
        ])->save();
    }

    protected function phone(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => PhoneNumber::normalize($value),
        );
    }

    protected function email(): Attribute
    {
        return Attribute::make(
            set: function (?string $value): ?string {
                if ($value === null || trim($value) === '') {
                    return null;
                }

                return strtolower(trim($value));
            },
        );
    }

    protected function displayPhone(): Attribute
    {
        return Attribute::make(
            get: fn () => PhoneNumber::display($this->attributes['phone'] ?? null),
        );
    }

    public function hasPhone(): bool
    {
        return filled($this->phone);
    }

    public function hasEmail(): bool
    {
        return filled($this->email);
    }

    public function preferredContactLabel(): ?string
    {
        return $this->contact_preference?->outreachLabel();
    }

    public function hasAddress(): bool
    {
        return filled($this->address_line_1)
            || (filled($this->city) && filled($this->postal_code));
    }

    /**
     * @return list<string>
     */
    public function missingIdentityFieldLabels(): array
    {
        $missing = [];

        if (! $this->hasPhone()) {
            $missing[] = 'Phone';
        }

        if (! $this->hasEmail()) {
            $missing[] = 'Email';
        }

        if (! $this->hasAddress()) {
            $missing[] = 'Address';
        }

        return $missing;
    }

    public function identityPressure(): CustomerIdentityPressure
    {
        if ($this->hasPhone() && $this->hasEmail() && $this->hasAddress()) {
            return CustomerIdentityPressure::Complete;
        }

        if (! $this->hasPhone() && ! $this->hasEmail()) {
            return CustomerIdentityPressure::Critical;
        }

        return CustomerIdentityPressure::Incomplete;
    }

    public function identityPressureLabel(): string
    {
        return $this->identityPressure()->label();
    }

    public function identityPressureHint(): ?string
    {
        $missing = $this->missingIdentityFieldLabels();

        if ($missing === []) {
            return null;
        }

        return 'Missing: '.implode(', ', $missing);
    }

    protected function displayAddress(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $street = trim(implode(' ', array_filter([
                    $this->address_line_1,
                    $this->address_line_2,
                ])));

                $locality = trim(implode(', ', array_filter([
                    $this->city,
                    $this->state,
                ])));

                if (filled($this->postal_code)) {
                    $locality = trim($locality.' '.$this->postal_code);
                }

                $parts = array_filter([$street, $locality]);

                return $parts === [] ? null : implode(' · ', $parts);
            },
        );
    }
}
