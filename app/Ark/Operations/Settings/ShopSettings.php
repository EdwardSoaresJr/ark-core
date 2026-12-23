<?php

namespace App\Ark\Operations\Settings;

use App\Ark\Runtime\HostedRuntime;
use App\Ark\Operations\Appointments\AppointmentCapacityBasis;
use App\Ark\Operations\Appointments\AppointmentCapacityEnforcement;
use App\Ark\Operations\Appointments\AppointmentRequestAvailability;
use App\Ark\Operations\Appointments\AppointmentSlotMinutes;
use App\Ark\Operations\Appointments\SchedulingHours;
use App\Ark\Operations\Communications\CommunicationsQuickReplyTemplates;
use App\Ark\Operations\Customers\Customer;
use App\Ark\Operations\Financial\FinancialDocumentType;
use App\Ark\Operations\Labor\LaborAuthority;
use App\Ark\Operations\Parts\CustomerPartDescriptionMode;
use App\Ark\Operations\Documents\DocumentTypography;
use App\Ark\Operations\Parts\CustomerDocumentPresentation;
use App\Ark\Operations\Parts\CustomerPartPresentationProfile;
use App\Ark\Operations\RepairOrders\ConcernBillingPosture;
use App\Ark\Operations\RepairOrders\RepairOrder;
use App\Ark\Operations\RepairOrders\RepairOrderStatus;
use App\Ark\Operations\RepairOrders\RepairOrderVisitMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

#[Fillable([
    'shop_name',
    'shop_timezone',
    'phone',
    'email',
    'website',
    'logo_path',
    'document_typography',
    'address_line_1',
    'address_line_2',
    'city',
    'state',
    'postal_code',
    'default_labor_rate_cents',
    'labor_pricing_profile_version',
    'commercial_pricing_profile_version',
    'labor_billing_minimums',
    'labor_rounding',
    'custom_labor_billing_classes',
    'labor_categories',
    'tax_enabled',
    'tax_label',
    'default_tax_rate',
    'taxable_labor',
    'taxable_parts',
    'taxable_shop_fees',
    'tax_profiles',
    'tax_jurisdictions',
    'tax_document_presentation',
    'shop_fee_enabled',
    'shop_fee_mode',
    'shop_fee_applies_to',
    'shop_fee_rate',
    'shop_fee_flat_cents',
    'shop_fee_cap_cents',
    'default_deposit_enabled',
    'default_deposit_include_parts',
    'default_deposit_include_diagnostics',
    'default_deposit_diagnostic_labor_category_keys',
    'deposit_policy_mode',
    'deposit_amount_kind',
    'deposit_percent',
    'deposit_parts_percent',
    'deposit_labor_percent',
    'deposit_include_tax_and_fees',
    'deposit_min_approved_parts_cents',
    'deposit_min_approved_repair_cents',
    'deposit_min_amount_cents',
    'deposit_max_amount_cents',
    'deposit_excluded_billing_class_keys',
    'deposit_voluntary_advances_enabled',
    'deposit_fixed_cents',
    'deposit_required_before_scheduling',
    'deposit_required_before_ordering_parts',
    'deposit_required_before_starting_repairs',
    'parts_matrix',
    'parts_matrices',
    'parts_pricing_draft',
    'parts_pricing_revisions',
    'parts_category_policies',
    'parts_category_pricing_draft',
    'parts_category_pricing_revisions',
    'customer_types',
    'estimate_disclaimer',
    'invoice_disclaimer',
    'recommendation_disclaimer',
    'authorization_language',
    'portal_signature_required',
    'customer_part_description_mode',
    'customer_part_show_manufacturer_number',
    'customer_part_show_supplier',
    'customer_part_show_supplier_sku',
    'customer_part_allow_description_override',
    'customer_type_disclaimers',
    'shop_warranty',
    'estimate_validity_days',
    'default_recommendation_intent',
    'default_recommendation_priority',
    'default_information_only',
    'default_notes_private',
    'default_notes_visible_to_advisor',
    'default_notes_visible_to_technician',
    'default_notes_visible_to_customer',
    'default_visit_mode',
    'key_tag_mileage_requirement',
    'default_estimate_state',
    'qz_printing_enabled',
    'qz_printing_key_tag_printer',
    'qz_printing_oil_sticker_printer',
    'qz_key_tag_label_width_mm',
    'qz_key_tag_label_height_mm',
    'qz_key_tag_vin_display',
    'qz_key_tag_media_type',
    'qz_key_tag_orientation',
    'qz_raster_dpi',
    'oil_change_sticker_next_due_months',
    'oil_change_interval_miles',
    'maintenance_engine_oil',
    'square_enabled',
    'square_terminal_device_id',
    'square_terminal_enabled',
    'square_keyed_enabled',
    'square_portal_pay_enabled',
    'square_email_pay_enabled',
    'telephony_enabled',
    'telephony_inbound_number',
    'telephony_provider',
    'telephony_call_flow',
    'asterisk_voice',
    'mobile_push',
    'mobile_push_firebase_service_account',
    'communications_channels',
    'message_actions',
    'quick_reply_templates',
    'manual_payment_methods',
    'payment_reader_names',
    'payment_billing_country',
    'square_application_id',
    'square_location_id',
    'square_environment',
    'repairlink_url',
    'repairlink_enabled',
    'nexpart_url',
    'nexpart_enabled',
    'parts_catalog_links',
    'parts_catalog_button_colors',
    'postmark_reply_to',
    'postmark_reply_to_name',
    'installation_mail_enabled',
    'installation_mail_mode',
    'installation_mail_mailer',
    'installation_mail_host',
    'installation_mail_port',
    'installation_mail_encryption',
    'installation_mail_username',
    'installation_mail_password',
    'installation_mail_from_address',
    'installation_mail_from_name',
    'installation_mail_reply_to',
    'installation_mail_password_set_at',
    'installation_mail_last_tested_at',
    'installation_mail_last_test_status',
    'installation_mail_last_error',
    'installation_mail_imap_enabled',
    'installation_mail_imap_host',
    'installation_mail_imap_port',
    'installation_mail_imap_encryption',
    'installation_mail_imap_username',
    'installation_mail_imap_password',
    'installation_mail_imap_mailbox',
    'installation_mail_imap_password_set_at',
    'ark_mail_status',
    'ark_mail_tenant_public_id',
    'ark_mail_from_email',
    'ark_mail_service_url',
    'cloud_status',
    'cloud_base_url',
    'cloud_shop_public_id',
    'cloud_pairing_public_id',
    'cloud_pairing_code',
    'platform_status',
    'platform_base_url',
    'platform_shop_public_id',
    'platform_pairing_public_id',
    'platform_pairing_code',
    'shop_overhead_state',
    'shop_overhead_per_hour_cents',
    'shop_excellence_targets',
    'google_reviews_url',
    'google_place_id',
    'google_maps_url',
    'learn_training_gate_enabled',
    'appointments_enabled',
    'shop_memory',
    'inspection_comparison',
    'inspection_lifecycle_policy',
    'appointment_slot_minutes',
    'appointment_capacity_basis',
    'appointment_scheduling_target_percent',
    'appointment_capacity_enforcement',
    'operational_profile',
    'business_hours',
    'scheduling_hours',
    'appointment_request_availability',
    'online_booking',
    'workstation_idle_lock_minutes',
])]
class ShopSettings extends Model
{
    /** Used only for first install / migration backfill - not a runtime display fallback. */
    public const INSTALL_DEFAULT_TIMEZONE = 'America/Denver';

    public const DEFAULT_PARTS_MATRIX = [
        ['from' => '0', 'to' => '50', 'multiplier' => '2.20'],
        ['from' => '50', 'to' => '100', 'multiplier' => '1.90'],
        ['from' => '100', 'to' => '250', 'multiplier' => '1.60'],
        ['from' => '250', 'to' => null, 'multiplier' => '1.40'],
    ];

    public const DEFAULT_PARTS_MATRIX_KEY = 'aft-parts';

    public const DEFAULT_LABOR_CATEGORY_KEY = 'mechanical';

    public const WARRANTY_REPAIRPAL_LABOR_CATEGORY_KEY = 'repairpal';

    public const WARRANTY_OTHER_LABOR_CATEGORY_KEY = 'warranty-other';

    /** @var list<string> */
    public const LABOR_MODIFIER_LOCKED_BY_DEFAULT_CATEGORY_KEYS = [
        self::WARRANTY_REPAIRPAL_LABOR_CATEGORY_KEY,
        self::WARRANTY_OTHER_LABOR_CATEGORY_KEY,
    ];

    public const COMEBACK_LABOR_CATEGORY_KEY = 'comeback';

    /** @var list<string> */
    public const PRIMARY_BILLING_CLASSES = [
        'Retail',
        'Fleet',
        'Warranty',
        'RepairPal',
        'Internal',
        'Wholesale',
        'Comeback',
    ];

    public const DEFAULT_DEPOSIT_DIAGNOSTIC_LABOR_CATEGORY_KEYS = [
        'diagnostic',
    ];

    public const DEFAULT_LABOR_CATEGORIES = [
        [
            'key' => 'mechanical',
            'name' => 'Mechanical',
            'rate_cents' => 16500,
            'minimum_hours' => '0.50',
            'rounding_rule' => 'quarter',
            'is_default' => true,
            'allows_modifiers' => true,
            'is_active' => true,
        ],
        [
            'key' => 'diagnostic',
            'name' => 'Diagnostic',
            'rate_cents' => 16500,
            'minimum_hours' => '1.00',
            'rounding_rule' => 'quarter',
            'is_default' => false,
            'allows_modifiers' => true,
            'is_active' => true,
        ],
        [
            'key' => 'programming',
            'name' => 'Programming',
            'rate_cents' => 16500,
            'minimum_hours' => '0.50',
            'rounding_rule' => 'quarter',
            'is_default' => false,
            'allows_modifiers' => true,
            'is_active' => true,
        ],
        [
            'key' => 'fabrication',
            'name' => 'Fabrication',
            'rate_cents' => 16500,
            'minimum_hours' => '0.50',
            'rounding_rule' => 'quarter',
            'is_default' => false,
            'allows_modifiers' => true,
            'is_active' => true,
        ],
        [
            'key' => 'courtesy',
            'name' => 'Courtesy',
            'rate_cents' => 0,
            'minimum_hours' => '0.00',
            'rounding_rule' => 'tenth',
            'is_default' => false,
            'allows_modifiers' => true,
            'is_active' => true,
        ],
        [
            'key' => self::COMEBACK_LABOR_CATEGORY_KEY,
            'name' => 'Comeback',
            'rate_cents' => 0,
            'minimum_hours' => '0.00',
            'rounding_rule' => 'tenth',
            'is_default' => false,
            'allows_modifiers' => true,
            'is_active' => true,
        ],
        [
            'key' => self::WARRANTY_REPAIRPAL_LABOR_CATEGORY_KEY,
            'name' => 'RepairPal',
            'rate_cents' => 15000,
            'minimum_hours' => '1.00',
            'rounding_rule' => 'quarter',
            'is_default' => false,
            'allows_modifiers' => false,
            'is_active' => true,
        ],
        [
            'key' => self::WARRANTY_OTHER_LABOR_CATEGORY_KEY,
            'name' => 'Warranty - Other',
            'rate_cents' => 16500,
            'minimum_hours' => '1.00',
            'rounding_rule' => 'quarter',
            'is_default' => false,
            'allows_modifiers' => false,
            'is_active' => true,
        ],
    ];

    public const SURVIVABILITY_TARGETS = [
        'parts_gp' => '45-60%',
        'labor_gp' => '70-80%+',
        'blended_ro_gp' => '55-65%',
        'diagnostics' => 'Protected high-value labor',
    ];

    public const DEFAULT_PARTS_MATRICES = [
        [
            'key' => 'oem-parts',
            'name' => 'OEM Parts',
            'is_default' => false,
            'rows' => [
                ['min_cost' => '0.00', 'max_cost' => '25.00', 'markup_percentage' => '90.00', 'sort_order' => 1],
                ['min_cost' => '25.01', 'max_cost' => '100.00', 'markup_percentage' => '70.00', 'sort_order' => 2],
                ['min_cost' => '100.01', 'max_cost' => '250.00', 'markup_percentage' => '55.00', 'sort_order' => 3],
                ['min_cost' => '250.01', 'max_cost' => '500.00', 'markup_percentage' => '45.00', 'sort_order' => 4],
                ['min_cost' => '500.01', 'max_cost' => '1000.00', 'markup_percentage' => '40.00', 'sort_order' => 5],
                ['min_cost' => '1000.01', 'max_cost' => '2500.00', 'markup_percentage' => '35.00', 'sort_order' => 6],
                ['min_cost' => '2500.01', 'max_cost' => '99999.99', 'markup_percentage' => '32.00', 'sort_order' => 7],
            ],
        ],
        [
            'key' => 'aft-parts',
            'name' => 'AFT Parts',
            'is_default' => true,
            'rows' => [
                ['min_cost' => '0.00', 'max_cost' => '5.00', 'markup_percentage' => '180.00', 'sort_order' => 1],
                ['min_cost' => '5.01', 'max_cost' => '10.00', 'markup_percentage' => '150.00', 'sort_order' => 2],
                ['min_cost' => '10.01', 'max_cost' => '25.00', 'markup_percentage' => '120.00', 'sort_order' => 3],
                ['min_cost' => '25.01', 'max_cost' => '50.00', 'markup_percentage' => '110.00', 'sort_order' => 4],
                ['min_cost' => '50.01', 'max_cost' => '100.00', 'markup_percentage' => '95.00', 'sort_order' => 5],
                ['min_cost' => '100.01', 'max_cost' => '200.00', 'markup_percentage' => '85.00', 'sort_order' => 6],
                ['min_cost' => '200.01', 'max_cost' => '500.00', 'markup_percentage' => '70.00', 'sort_order' => 7],
                ['min_cost' => '500.01', 'max_cost' => '1000.00', 'markup_percentage' => '55.00', 'sort_order' => 8],
                ['min_cost' => '1000.01', 'max_cost' => '2500.00', 'markup_percentage' => '45.00', 'sort_order' => 9],
                ['min_cost' => '2500.01', 'max_cost' => '99999.99', 'markup_percentage' => '38.00', 'sort_order' => 10],
            ],
        ],
        [
            'key' => 'fluids',
            'name' => 'Fluids',
            'is_default' => false,
            'rows' => [
                ['min_cost' => '0.00', 'max_cost' => '10.00', 'markup_percentage' => '150.00', 'sort_order' => 1],
                ['min_cost' => '10.01', 'max_cost' => '25.00', 'markup_percentage' => '110.00', 'sort_order' => 2],
                ['min_cost' => '25.01', 'max_cost' => '50.00', 'markup_percentage' => '80.00', 'sort_order' => 3],
                ['min_cost' => '50.01', 'max_cost' => '100.00', 'markup_percentage' => '65.00', 'sort_order' => 4],
                ['min_cost' => '100.01', 'max_cost' => '250.00', 'markup_percentage' => '55.00', 'sort_order' => 5],
                ['min_cost' => '250.01', 'max_cost' => '99999.99', 'markup_percentage' => '45.00', 'sort_order' => 6],
            ],
        ],
        [
            'key' => 'warranty-no-markup',
            'name' => 'Warranty (No Markup)',
            'is_default' => false,
            'rows' => [
                ['min_cost' => '0.00', 'max_cost' => null, 'markup_percentage' => '0.00', 'sort_order' => 1],
            ],
        ],
        [
            'key' => 'filters',
            'name' => 'Filters',
            'is_default' => false,
            'rows' => [
                ['min_cost' => '0.00', 'max_cost' => '10.00', 'markup_percentage' => '130.00', 'sort_order' => 1],
                ['min_cost' => '10.01', 'max_cost' => '25.00', 'markup_percentage' => '95.00', 'sort_order' => 2],
                ['min_cost' => '25.01', 'max_cost' => '50.00', 'markup_percentage' => '75.00', 'sort_order' => 3],
                ['min_cost' => '50.01', 'max_cost' => '100.00', 'markup_percentage' => '60.00', 'sort_order' => 4],
                ['min_cost' => '100.01', 'max_cost' => '250.00', 'markup_percentage' => '50.00', 'sort_order' => 5],
                ['min_cost' => '250.01', 'max_cost' => '99999.99', 'markup_percentage' => '45.00', 'sort_order' => 6],
            ],
        ],
    ];

    public const DEFAULT_CUSTOMER_TYPES = [
        ['key' => 'retail', 'labor_column_key' => 'customer_pay', 'name' => 'Retail', 'is_default' => true, 'document_show_part_number' => false, 'document_show_part_brand' => false, 'document_show_vendor' => false, 'document_presentation_profile' => 'retail', 'shop_fees_enabled' => true, 'shop_fee_rate_override' => null, 'fee_override' => null, 'discount_type' => 'none', 'discount_amount' => null, 'default_parts_matrix_key' => null, 'warranty_mode' => 'inherit_shop', 'document_terms_mode' => 'append'],
        ['key' => 'fleet', 'labor_column_key' => 'fleet', 'name' => 'Fleet', 'is_default' => false, 'document_show_part_number' => false, 'document_show_part_brand' => false, 'document_show_vendor' => false, 'document_presentation_profile' => 'fleet', 'shop_fees_enabled' => true, 'shop_fee_rate_override' => null, 'fee_override' => null, 'discount_type' => 'none', 'discount_amount' => null, 'default_parts_matrix_key' => null, 'warranty_mode' => 'inherit_shop', 'document_terms_mode' => 'append'],
        ['key' => 'warranty', 'labor_column_key' => 'warranty_other', 'name' => 'Warranty', 'is_default' => false, 'document_show_part_number' => true, 'document_show_part_brand' => false, 'document_show_vendor' => true, 'document_presentation_profile' => 'warranty', 'shop_fees_enabled' => false, 'shop_fee_rate_override' => null, 'fee_override' => 'none', 'discount_type' => 'none', 'discount_amount' => null, 'default_parts_matrix_key' => 'warranty-no-markup', 'warranty_mode' => 'class_specific', 'document_terms_mode' => 'append'],
        ['key' => 'repairpal', 'labor_column_key' => 'repairpal', 'name' => 'RepairPal', 'is_default' => false, 'document_show_part_number' => true, 'document_show_part_brand' => false, 'document_show_vendor' => false, 'document_presentation_profile' => 'repairpal', 'shop_fees_enabled' => false, 'shop_fee_rate_override' => null, 'fee_override' => 'none', 'discount_type' => 'none', 'discount_amount' => null, 'default_parts_matrix_key' => 'warranty-no-markup', 'warranty_mode' => 'class_specific', 'document_terms_mode' => 'append'],
        ['key' => 'internal', 'labor_column_key' => 'internal', 'name' => 'Internal', 'is_default' => false, 'document_show_part_number' => false, 'document_show_part_brand' => false, 'document_show_vendor' => false, 'document_presentation_profile' => 'retail', 'shop_fees_enabled' => false, 'shop_fee_rate_override' => null, 'fee_override' => 'none', 'discount_type' => 'none', 'discount_amount' => null, 'default_parts_matrix_key' => 'warranty-no-markup', 'warranty_mode' => 'none', 'document_terms_mode' => 'append'],
        ['key' => 'wholesale', 'labor_column_key' => 'wholesale', 'name' => 'Wholesale', 'is_default' => false, 'document_show_part_number' => false, 'document_show_part_brand' => false, 'document_show_vendor' => false, 'document_presentation_profile' => 'retail', 'shop_fees_enabled' => true, 'shop_fee_rate_override' => null, 'fee_override' => null, 'discount_type' => 'none', 'discount_amount' => null, 'default_parts_matrix_key' => null, 'warranty_mode' => 'inherit_shop', 'document_terms_mode' => 'append'],
        ['key' => 'comeback', 'labor_column_key' => 'comeback', 'name' => 'Comeback', 'is_default' => false, 'document_show_part_number' => false, 'document_show_part_brand' => false, 'document_show_vendor' => false, 'document_presentation_profile' => 'retail', 'shop_fees_enabled' => false, 'shop_fee_rate_override' => null, 'fee_override' => 'none', 'discount_type' => 'none', 'discount_amount' => null, 'default_parts_matrix_key' => 'warranty-no-markup', 'warranty_mode' => 'inherit_shop', 'document_terms_mode' => 'append'],
        ['key' => 'business', 'name' => 'Business', 'is_default' => false, 'document_show_part_number' => false, 'document_show_part_brand' => false, 'document_show_vendor' => false, 'document_presentation_profile' => 'retail', 'shop_fees_enabled' => true, 'shop_fee_rate_override' => null, 'fee_override' => null, 'discount_type' => 'none', 'discount_amount' => null, 'default_parts_matrix_key' => null, 'warranty_mode' => 'inherit_shop', 'document_terms_mode' => 'append'],
        ['key' => 'military', 'name' => 'Military', 'is_default' => false, 'document_show_part_number' => false, 'document_show_part_brand' => false, 'document_show_vendor' => false, 'document_presentation_profile' => 'retail', 'shop_fees_enabled' => true, 'shop_fee_rate_override' => null, 'fee_override' => null, 'discount_type' => 'labor', 'discount_amount' => '10.00', 'default_parts_matrix_key' => null, 'warranty_mode' => 'inherit_shop', 'document_terms_mode' => 'append'],
    ];

    public const DEFAULT_ESTIMATE_DISCLAIMER = <<<'TEXT'
Diagnostic findings are based on conditions observed at the time of inspection. Additional repairs may be required if further issues are discovered during disassembly. Parts and labor are covered by the shop warranty unless otherwise noted. Customer-supplied and used parts may carry no warranty. Pricing is valid for a limited time and may change due to supplier availability. Vehicle may require road testing before and after repairs.
TEXT;

    public const DEFAULT_INVOICE_DISCLAIMER = <<<'TEXT'
Diagnostic findings are based on conditions observed at the time of inspection. Additional repairs may be required if further issues are discovered during disassembly. Parts and labor are covered by the shop warranty unless otherwise noted. Customer-supplied and used parts may carry no warranty. Vehicle may require road testing before and after repairs.
TEXT;

    public const DEFAULT_RECOMMENDATION_DISCLAIMER = 'Recommendations are based on verified findings and current operating conditions. Further testing or disassembly may change the recommended repair path.';

    public const DEFAULT_AUTHORIZATION_LANGUAGE = <<<'TEXT'
By approving this estimate, I authorize {shop_name} to perform the approved repairs and services described above.

I acknowledge that additional repairs may require separate authorization and agree to pay for authorized work performed, including diagnostic charges where applicable.
TEXT;

    public const DEFAULT_INVOICE_SUMMARY_LANGUAGE = <<<'TEXT'
This invoice reflects the authorized repairs and services described above.

I agree to pay the amount due for work performed, including applicable taxes and fees.
TEXT;

    public const DEFAULT_CUSTOMER_TYPE_DISCLAIMERS = [
        'retail' => 'This estimate reflects repairs recommended based on our inspection. Additional concerns may exist that were not apparent during initial evaluation.',
        'fleet' => 'Repairs will not begin until authorization is received from the fleet management company. Additional repairs requiring authorization may affect completion time.',
        'warranty' => 'Estimate subject to third-party warranty authorization. Customer remains responsible for any non-covered charges.',
        'internal' => 'Internal repair order. Customer authorization not required.',
        'dealer' => 'Pricing and warranty terms are governed by the dealer agreement on file.',
        'wholesale' => 'Pricing and warranty terms are governed by the wholesale agreement on file.',
        'business' => 'This estimate reflects repairs recommended based on our inspection. Additional concerns may exist that were not apparent during initial evaluation.',
        'repairpal' => 'RepairPal program estimate. Customer remains responsible for any non-covered charges.',
        'comeback' => 'Comeback repair order for shop warranty rework. Labor is not billed unless authorized separately.',
        'military' => 'This estimate reflects repairs recommended based on our inspection. Additional concerns may exist that were not apparent during initial evaluation.',
    ];

    protected $casts = [
        'default_notes_private' => 'boolean',
        'default_information_only' => 'boolean',
        'qz_printing_enabled' => 'boolean',
        'qz_key_tag_label_width_mm' => 'decimal:2',
        'qz_key_tag_label_height_mm' => 'decimal:2',
        'qz_raster_dpi' => 'integer',
        'oil_change_sticker_next_due_months' => 'integer',
        'oil_change_interval_miles' => 'integer',
        'maintenance_engine_oil' => 'array',
        'tax_enabled' => 'boolean',
        'taxable_labor' => 'boolean',
        'taxable_parts' => 'boolean',
        'taxable_shop_fees' => 'boolean',
        'tax_profiles' => 'array',
        'tax_jurisdictions' => 'array',
        'shop_fee_enabled' => 'boolean',
        'shop_fee_flat_cents' => 'integer',
        'default_deposit_enabled' => 'boolean',
        'default_deposit_include_parts' => 'boolean',
        'default_deposit_include_diagnostics' => 'boolean',
        'default_deposit_diagnostic_labor_category_keys' => 'array',
        'deposit_percent' => 'integer',
        'deposit_parts_percent' => 'integer',
        'deposit_labor_percent' => 'integer',
        'deposit_include_tax_and_fees' => 'boolean',
        'deposit_min_approved_parts_cents' => 'integer',
        'deposit_min_approved_repair_cents' => 'integer',
        'deposit_min_amount_cents' => 'integer',
        'deposit_max_amount_cents' => 'integer',
        'deposit_excluded_billing_class_keys' => 'array',
        'deposit_voluntary_advances_enabled' => 'boolean',
        'deposit_fixed_cents' => 'integer',
        'deposit_required_before_scheduling' => 'boolean',
        'deposit_required_before_ordering_parts' => 'boolean',
        'deposit_required_before_starting_repairs' => 'boolean',
        'square_enabled' => 'boolean',
        'telephony_enabled' => 'boolean',
        'telephony_call_flow' => 'array',
        'business_hours' => 'array',
        'asterisk_voice' => 'array',
        'mobile_push' => 'array',
        'mobile_push_firebase_service_account' => 'encrypted',
        'communications_channels' => 'array',
        'message_actions' => 'array',
        'quick_reply_templates' => 'array',
        'manual_payment_methods' => 'array',
        'payment_reader_names' => 'array',
        'default_notes_visible_to_advisor' => 'boolean',
        'default_notes_visible_to_technician' => 'boolean',
        'default_notes_visible_to_customer' => 'boolean',
        'repairlink_enabled' => 'boolean',
        'nexpart_enabled' => 'boolean',
        'parts_catalog_links' => 'array',
        'parts_catalog_button_colors' => 'array',
        'messenger_app_secret' => 'encrypted',
        'square_access_token' => 'encrypted',
        'square_webhook_signature_key' => 'encrypted',
        'installation_mail_enabled' => 'boolean',
        'installation_mail_port' => 'integer',
        'installation_mail_password' => 'encrypted',
        'installation_mail_password_set_at' => 'datetime',
        'installation_mail_last_tested_at' => 'datetime',
        'installation_mail_imap_enabled' => 'boolean',
        'installation_mail_imap_port' => 'integer',
        'installation_mail_imap_password' => 'encrypted',
        'installation_mail_imap_password_set_at' => 'datetime',
        'ark_mail_credential' => 'encrypted',
        'ark_mail_connected_at' => 'datetime',
        'cloud_credential' => 'encrypted',
        'cloud_connected_at' => 'datetime',
        'cloud_pairing_expires_at' => 'datetime',
        'platform_credential' => 'encrypted',
        'platform_connected_at' => 'datetime',
        'platform_pairing_expires_at' => 'datetime',
        'default_tax_rate' => 'decimal:3',
        'shop_fee_rate' => 'decimal:3',
        'shop_fee_cap_cents' => 'integer',
        'parts_matrix' => 'array',
        'parts_matrices' => 'array',
        'parts_pricing_draft' => 'array',
        'parts_pricing_revisions' => 'array',
        'parts_category_policies' => 'array',
        'parts_category_pricing_draft' => 'array',
        'parts_category_pricing_revisions' => 'array',
        'labor_categories' => 'array',
        'labor_billing_minimums' => 'array',
        'labor_rounding' => 'array',
        'custom_labor_billing_classes' => 'array',
        'labor_pricing_profile_version' => 'integer',
        'commercial_pricing_profile_version' => 'integer',
        'customer_types' => 'array',
        'customer_type_disclaimers' => 'array',
        'shop_warranty' => 'array',
        'shop_overhead_state' => 'array',
        'shop_overhead_per_hour_cents' => 'integer',
        'shop_excellence_targets' => 'array',
        'learn_training_gate_enabled' => 'boolean',
        'appointments_enabled' => 'boolean',
        'shop_memory' => 'array',
        'inspection_comparison' => 'array',
        'appointment_slot_minutes' => 'integer',
        'appointment_capacity_basis' => 'string',
        'appointment_scheduling_target_percent' => 'integer',
        'appointment_capacity_enforcement' => 'string',
        'scheduling_hours' => 'array',
        'appointment_request_availability' => 'array',
        'online_booking' => 'array',
        'portal_signature_required' => 'boolean',
        'customer_part_show_manufacturer_number' => 'boolean',
        'customer_part_show_supplier' => 'boolean',
        'customer_part_show_supplier_sku' => 'boolean',
        'customer_part_allow_description_override' => 'boolean',
    ];

    private static ?self $current = null;

    public static function current(): self
    {
        if (self::$current !== null) {
            return self::$current;
        }

        if (! HostedRuntime::tenantDatabaseSelected()) {
            return self::unsavedInstallDefaults();
        }

        if (! \App\Ark\Runtime\Database\SchemaPresence::hasTable('shop_settings')) {
            return self::unsavedInstallDefaults();
        }

        $existing = self::query()->first();

        if ($existing !== null) {
            return self::$current = $existing;
        }

        $defaults = self::installDefaultsForExistingColumns();

        if ($defaults === []) {
            return self::unsavedInstallDefaults();
        }

        return self::$current = self::query()->create($defaults);
    }

    public static function reloadCurrent(): self
    {
        self::forgetCurrent();

        return self::current();
    }

    public static function forgetCurrent(): void
    {
        self::$current = null;
        ShopDisplayTimezone::forget();
    }

    public static function bindCurrent(self $settings): void
    {
        self::$current = $settings;
    }

    /**
     * Street line formatted to match Google Business Profile prominence (suite as trailing token).
     */
    public function googleMatchedStreetAddress(): string
    {
        $line1 = rtrim(trim((string) $this->address_line_1), '.');
        $line2 = trim((string) $this->address_line_2);

        if ($line1 === '') {
            return $line2;
        }

        if ($line2 === '') {
            return $line1;
        }

        $unit = preg_replace('/^(?:unit|suite|ste|#)\s*/iu', '', $line2) ?? $line2;
        $unit = trim($unit);

        return $unit !== '' ? trim($line1.' '.$unit) : $line1;
    }

    /**
     * Public Google Maps / Business Profile destination for directions and embeds.
     * Prefer an explicit maps URL, then Place ID search, then business name + address.
     */
    public function googleMapsDestinationUrl(): string
    {
        $explicit = trim((string) ($this->google_maps_url ?? ''));
        if ($explicit !== '' && self::isAllowedGoogleMapsUrl($explicit)) {
            return $explicit;
        }

        $placeId = self::normalizeGooglePlaceId($this->google_place_id ?? null);
        $label = trim($this->displayName().' '.$this->googleMatchedPostalAddress());

        if ($placeId !== null) {
            $query = [
                'api' => '1',
                'destination' => $label !== '' ? $label : $placeId,
                'destination_place_id' => $placeId,
            ];

            return 'https://www.google.com/maps/dir/?'.http_build_query($query);
        }

        if ($label === '') {
            return '';
        }

        // Name + address fallback until a Place ID is configured — still a directions destination.
        return 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($label);
    }

    /** Embeddable Google Maps URL that does not require a paid Places API key. */
    public function googleMapsEmbedUrl(): string
    {
        $explicit = trim((string) ($this->google_maps_url ?? ''));
        if ($explicit !== '' && self::isAllowedGoogleMapsUrl($explicit)) {
            if (str_contains($explicit, 'output=embed')) {
                return $explicit;
            }
            if (preg_match('#^https://(www\.)?(google\.[^/]+/maps|maps\.google\.[^/]+)#i', $explicit) === 1) {
                return $explicit.(str_contains($explicit, '?') ? '&' : '?').'output=embed';
            }
        }

        $placeId = self::normalizeGooglePlaceId($this->google_place_id ?? null);
        $label = trim($this->displayName().' '.$this->googleMatchedPostalAddress());
        $query = $label !== '' ? $label : (string) $placeId;

        if ($query === '') {
            return '';
        }

        return 'https://maps.google.com/maps?q='.rawurlencode($query).'&z=15&output=embed';
    }

    public static function isAllowedGoogleMapsUrl(string $url): bool
    {
        if (preg_match('#^https://#i', $url) !== 1) {
            return false;
        }

        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        $path = strtolower((string) (parse_url($url, PHP_URL_PATH) ?: ''));

        // maps.app.goo.gl is Google Maps' share host. Bare goo.gl is rejected (generic shortener).
        if ($host === 'maps.google.com' || $host === 'maps.app.goo.gl') {
            return true;
        }

        if (preg_match('#^(www\.)?google\.[a-z.]+$#', $host) === 1) {
            return str_contains($path, '/maps') || str_contains(strtolower($url), '/maps');
        }

        return false;
    }

    public static function normalizeGooglePlaceId(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // Google Place IDs are opaque tokens (commonly ChIJ…). Reject free-form URLs here.
        if (preg_match('#^https?://#i', $value) === 1) {
            return null;
        }

        return preg_match('#^[A-Za-z0-9_-]{10,255}$#', $value) === 1 ? $value : null;
    }

    public function googleMatchedPostalAddress(): string
    {
        $cityState = trim(implode(', ', array_filter([
            trim((string) ($this->city ?? '')),
            trim((string) ($this->state ?? '')),
        ])));
        $postal = trim((string) ($this->postal_code ?? ''));
        $cityLine = trim($cityState.($postal !== '' ? ' '.$postal : ''));

        return trim(implode(', ', array_filter([
            $this->googleMatchedStreetAddress(),
            $cityLine,
        ])));
    }

    /**
     * Street line for public NAP / JSON-LD when shop settings have no street yet.
     */
    public function publicationStreetAddress(): string
    {
        $matched = $this->googleMatchedStreetAddress();

        return $matched !== '' ? $matched : '100 Main Street Suite A';
    }

    public function displayName(): string
    {
        $name = trim((string) $this->shop_name);

        return $name !== '' ? $name : 'Demo Auto Repair';
    }

    protected static function booted(): void
    {
        static::saved(static function (): void {
            self::forgetCurrent();
        });

        static::deleted(static function (): void {
            self::forgetCurrent();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function installDefaults(): array
    {
        return [
            'shop_timezone' => self::INSTALL_DEFAULT_TIMEZONE,
            'default_labor_rate_cents' => 16500,
            'labor_categories' => self::DEFAULT_LABOR_CATEGORIES,
            'tax_enabled' => false,
            'tax_label' => 'Tax',
            'default_tax_rate' => 0,
            'taxable_labor' => false,
            'taxable_parts' => true,
            'taxable_shop_fees' => false,
            'tax_profiles' => null,
            'tax_jurisdictions' => null,
            'tax_document_presentation' => 'combined',
            'shop_fee_enabled' => false,
            'shop_fee_mode' => 'percent',
            'shop_fee_applies_to' => 'both',
            'shop_fee_rate' => 0,
            'shop_fee_flat_cents' => null,
            'shop_fee_cap_cents' => null,
            'default_deposit_enabled' => true,
            'default_deposit_include_parts' => true,
            'default_deposit_include_diagnostics' => true,
            'default_deposit_diagnostic_labor_category_keys' => self::DEFAULT_DEPOSIT_DIAGNOSTIC_LABOR_CATEGORY_KEYS,
            'deposit_policy_mode' => null,
            'deposit_amount_kind' => 'full',
            'deposit_percent' => null,
            'deposit_parts_percent' => null,
            'deposit_labor_percent' => null,
            'deposit_include_tax_and_fees' => false,
            'deposit_min_approved_parts_cents' => null,
            'deposit_min_approved_repair_cents' => null,
            'deposit_min_amount_cents' => null,
            'deposit_max_amount_cents' => null,
            'deposit_excluded_billing_class_keys' => [],
            'deposit_voluntary_advances_enabled' => true,
            'deposit_fixed_cents' => null,
            'deposit_required_before_scheduling' => false,
            'deposit_required_before_ordering_parts' => false,
            'deposit_required_before_starting_repairs' => false,
            'parts_matrix' => self::DEFAULT_PARTS_MATRIX,
            'parts_matrices' => self::DEFAULT_PARTS_MATRICES,
            'commercial_pricing_profile_version' => 1,
            'customer_types' => self::DEFAULT_CUSTOMER_TYPES,
            'estimate_disclaimer' => self::DEFAULT_ESTIMATE_DISCLAIMER,
            'invoice_disclaimer' => self::DEFAULT_INVOICE_DISCLAIMER,
            'recommendation_disclaimer' => self::DEFAULT_RECOMMENDATION_DISCLAIMER,
            'authorization_language' => self::DEFAULT_AUTHORIZATION_LANGUAGE,
            'portal_signature_required' => false,
            'document_typography' => DocumentTypography::DEFAULT->value,
            'customer_part_description_mode' => CustomerPartDescriptionMode::Cleaned->value,
            'customer_part_show_manufacturer_number' => false,
            'customer_part_show_supplier' => false,
            'customer_part_show_supplier_sku' => false,
            'customer_part_allow_description_override' => true,
            'customer_type_disclaimers' => self::defaultCustomerTypeDisclaimerMap(),
            'shop_warranty' => \App\Ark\Operations\EstimatePricing\BillingClassWarranty::shopDefault()->toArray(),
            'estimate_validity_days' => 30,
            'default_recommendation_intent' => 'maintenance',
            'default_recommendation_priority' => null,
            'default_information_only' => false,
            'inspection_lifecycle_policy' => 'optional',
            'default_notes_private' => true,
            'default_notes_visible_to_advisor' => true,
            'default_notes_visible_to_technician' => false,
            'default_notes_visible_to_customer' => false,
            'default_visit_mode' => RepairOrderVisitMode::DropOff->value,
            'key_tag_mileage_requirement' => 'none',
            'default_estimate_state' => RepairOrderStatus::Estimate->value,
            'learn_training_gate_enabled' => false,
            'repairlink_url' => null,
            'repairlink_enabled' => false,
            'nexpart_url' => null,
            'nexpart_enabled' => false,
            'parts_catalog_links' => null,
            'parts_catalog_button_colors' => null,
            'appointments_enabled' => false,
            'shop_memory' => \App\Ark\ShopMemory\ShopMemoryProviderCatalog::defaultSettings(),
            'appointment_slot_minutes' => 30,
            'appointment_capacity_basis' => AppointmentCapacityBasis::LimitingResource->value,
            'appointment_scheduling_target_percent' => 100,
            'appointment_capacity_enforcement' => AppointmentCapacityEnforcement::Warn->value,
            'scheduling_hours' => null,
            'appointment_request_availability' => null,
            'online_booking' => null,
            'quick_reply_templates' => CommunicationsQuickReplyTemplates::defaults(),
        ];
    }

    public function defaultRecommendationPriority(): ?\App\Ark\Operations\RepairOrders\RecommendationPriority
    {
        $priority = $this->default_recommendation_priority;

        return $priority instanceof \App\Ark\Operations\RepairOrders\RecommendationPriority
            ? $priority
            : \App\Ark\Operations\RepairOrders\RecommendationPriority::tryFromStored(is_string($priority) ? $priority : null);
    }

    public function defaultsToInformationOnly(): bool
    {
        return (bool) $this->default_information_only;
    }

    /**
     * @return array<string, mixed>
     */
    private static function installDefaultsForExistingColumns(): array
    {
        $columns = array_flip(array_map(
            strtolower(...),
            Schema::getColumnListing('shop_settings'),
        ));

        return collect(self::installDefaults())
            ->filter(fn (mixed $value, string $column): bool => isset($columns[strtolower($column)]))
            ->all();
    }

    private static function unsavedInstallDefaults(): self
    {
        $settings = new self;
        $settings->forceFill(self::installDefaults());

        return $settings;
    }

    public function appointmentsEnabled(): bool
    {
        return (bool) $this->appointments_enabled;
    }

    public function appointmentSlotMinutes(): int
    {
        return AppointmentSlotMinutes::resolve($this);
    }

    public function operationalProfile(): ?OperationalProfile
    {
        return OperationalProfile::tryFrom((string) ($this->operational_profile ?? ''));
    }

    /**
     * Public business hours for Shop Settings forms (weekly open/closed + holiday closures).
     * Shop-owned `business_hours` is authoritative; older embedded weekly JSON is a fallback only.
     *
     * @return array{
     *     weekly: array<string, array{enabled: bool, open: string, close: string}>,
     *     closed_dates: list<string>
     * }
     */
    public function businessHoursSnapshot(): array
    {
        $owned = is_array($this->business_hours) ? $this->business_hours : null;
        if ($owned !== null && $owned !== []) {
            return BusinessHours::normalize($owned);
        }

        return BusinessHours::fromLegacyDocument(
            is_array($this->telephony_call_flow) ? $this->telephony_call_flow : null,
        );
    }

    /**
     * Persist shop-owned Business Hours and mirror weekly/closed for open/closed consumers
     * that still read the embedded schedule mirror.
     *
     * @param  array{
     *     weekly?: array<string, mixed>,
     *     closed_dates?: list<string>|string
     * }  $hours
     */
    public function persistBusinessHours(array $hours, ?string $timezone = null): void
    {
        $normalized = BusinessHours::normalize([
            'weekly' => $hours['weekly'] ?? null,
            'closed_dates' => $hours['closed_dates'] ?? [],
        ]);

        $flow = is_array($this->telephony_call_flow) ? $this->telephony_call_flow : [];
        $flow['weekly_hours'] = $normalized['weekly'];
        $flow['closed_dates'] = $normalized['closed_dates'];
        if ($timezone !== null && $timezone !== '') {
            $flow['timezone'] = $timezone;
        }

        $payload = [
            'business_hours' => $normalized,
            'telephony_call_flow' => $flow,
        ];
        if ($timezone !== null && $timezone !== '') {
            $payload['shop_timezone'] = $timezone;
        }

        $this->update($payload);
    }

    /**
     * Effective staff booking windows: custom overrides, else Business Hours.
     *
     * @return array<string, array{enabled: bool, open: string, close: string}>
     */
    public function schedulingHours(): array
    {
        if ($this->usesCustomSchedulingHours()) {
            return SchedulingHours::normalize($this->scheduling_hours);
        }

        return SchedulingHours::fromBusinessHours($this->businessHoursSnapshot()['weekly']);
    }

    /**
     * True when the shop blacklisted days or narrowed hours for scheduling.
     */
    public function usesCustomSchedulingHours(): bool
    {
        return SchedulingHours::isCustom(
            is_array($this->scheduling_hours) ? $this->scheduling_hours : null,
        );
    }

    /**
     * @return array{
     *     weekly: array<string, array{enabled: bool}>,
     *     horizon_days: int,
     *     minimum_notice_days: int
     * }
     */
    public function appointmentRequestAvailability(): array
    {
        return AppointmentRequestAvailability::forShop($this);
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultTelephonyCallFlow(): array
    {
        return [
            'timezone' => self::INSTALL_DEFAULT_TIMEZONE,
            'weekly_hours' => [
                'monday' => ['enabled' => true, 'open' => '09:00', 'close' => '18:00'],
                'tuesday' => ['enabled' => true, 'open' => '09:00', 'close' => '18:00'],
                'wednesday' => ['enabled' => true, 'open' => '09:00', 'close' => '18:00'],
                'thursday' => ['enabled' => true, 'open' => '09:00', 'close' => '18:00'],
                'friday' => ['enabled' => true, 'open' => '09:00', 'close' => '18:00'],
                'saturday' => ['enabled' => false, 'open' => '09:00', 'close' => '18:00'],
                'sunday' => ['enabled' => false, 'open' => '09:00', 'close' => '18:00'],
            ],
            'closed_dates' => [],
            'hours_bypass_numbers' => [],
            'voicemail_greeting' => 'Thank you for calling. We are unable to take your call right now. Please leave a message after the tone.',
            'closed_greeting' => 'Thank you for calling. We are currently closed. Please leave a message after the tone.',
            'recording_disclaimer' => 'This call may be recorded for quality and training purposes.',
            'cell_whisper_prompt' => '',
            'caller_ring_tone' => 'us',
            'record_inbound_calls' => false,
            'record_outbound_calls' => false,
            'dial_timeout_seconds' => 25,
            'presence_timeout_minutes' => 30,
            'owned_popup_timeout_seconds' => 8,
            'comms_attention_gate_enabled' => true,
            'comms_escalation_enabled' => true,
            'comms_escalation_delay_minutes' => 3,
            'comms_escalation_cooldown_minutes' => 30,
            'comms_browser_notifications_enabled' => true,
            'missed_call_rescue_enabled' => false,
            'missed_call_rescue_delay_seconds' => 120,
            'missed_call_rescue_cooldown_minutes' => 60,
            'missed_call_rescue_text_open' => '',
            'missed_call_rescue_text_closed' => '',
        ];
    }

    public function defaultVisitMode(): RepairOrderVisitMode
    {
        return RepairOrderVisitMode::tryFrom((string) $this->default_visit_mode)
            ?? RepairOrderVisitMode::DropOff;
    }

    public function defaultLaborRate(): string
    {
        return number_format($this->defaultLaborRateCents() / 100, 2, '.', '');
    }

    public function defaultLaborRateCents(): int
    {
        return (int) ($this->defaultLaborCategory()['rate_cents'] ?? $this->default_labor_rate_cents);
    }

    public function laborCategoryAllowsModifiers(string $key): bool
    {
        $stored = collect($this->labor_categories ?: [])
            ->firstWhere('key', $key);

        if (is_array($stored)) {
            return $this->resolveAllowsModifiers($stored);
        }

        $default = collect(self::DEFAULT_LABOR_CATEGORIES)
            ->firstWhere('key', $key);

        if (is_array($default)) {
            return $this->resolveAllowsModifiers($default);
        }

        return $this->defaultAllowsModifiersForCategoryKey($key);
    }

    public function defaultAllowsModifiersForCategoryKey(string $key): bool
    {
        return ! in_array($key, self::LABOR_MODIFIER_LOCKED_BY_DEFAULT_CATEGORY_KEYS, true);
    }

    /**
     * @param  array<string, mixed>  $category
     */
    public function resolveAllowsModifiers(array $category): bool
    {
        if (array_key_exists('allows_modifiers', $category)) {
            return (bool) $category['allows_modifiers'];
        }

        return $this->defaultAllowsModifiersForCategoryKey((string) $category['key']);
    }

    /**
     * All labor categories including archived (is_active=false). Settings uses this.
     *
     * @return array<int, array{key: string, name: string, rate_cents: int, minimum_hours: string, rounding_rule: string, is_default: bool, allows_modifiers: bool, is_active: bool}>
     */
    public function laborCategories(): array
    {
        return collect($this->labor_categories ?: self::DEFAULT_LABOR_CATEGORIES)
            ->map(fn (array $category): array => [
                'key' => (string) $category['key'],
                'name' => (string) $category['name'],
                'rate_cents' => (int) $category['rate_cents'],
                'minimum_hours' => (string) $category['minimum_hours'],
                'rounding_rule' => (string) $category['rounding_rule'],
                'is_default' => (bool) ($category['is_default'] ?? false),
                'allows_modifiers' => $this->resolveAllowsModifiers($category),
                'is_active' => (bool) ($category['is_active'] ?? true),
            ])
            ->sortBy(fn (array $category): string => mb_strtolower($category['name']))
            ->values()
            ->all();
    }

    /**
     * Categories available on new estimate lines. Archived categories stay on historical lines.
     *
     * @return array<int, array{key: string, name: string, rate_cents: int, minimum_hours: string, rounding_rule: string, is_default: bool, allows_modifiers: bool, is_active: bool}>
     */
    public function activeLaborCategories(): array
    {
        return collect($this->laborCategories())
            ->filter(fn (array $category): bool => $category['is_active'])
            ->values()
            ->all();
    }

    /**
     * Shop-defined billing classes with independent labor_policies keys.
     * Special fee/parts behavior uses base_posture (a built-in ConcernBillingPosture value).
     *
     * @return list<array{key: string, label: string, base_posture: string, is_active: bool}>
     */
    public function customLaborBillingClasses(): array
    {
        return collect($this->allCustomLaborBillingClasses())
            ->filter(fn (array $row): bool => $row['is_active'])
            ->values()
            ->all();
    }

    /**
     * @return list<array{key: string, label: string, base_posture: string, is_active: bool}>
     */
    public function allCustomLaborBillingClasses(): array
    {
        return collect(is_array($this->custom_labor_billing_classes) ? $this->custom_labor_billing_classes : [])
            ->filter(fn ($row): bool => is_array($row) && filled($row['key'] ?? null) && filled($row['label'] ?? null))
            ->map(fn (array $row): array => [
                'key' => (string) $row['key'],
                'label' => (string) $row['label'],
                'base_posture' => (string) ($row['base_posture'] ?? ConcernBillingPosture::CustomerPay->value),
                'is_active' => (bool) ($row['is_active'] ?? true),
            ])
            ->values()
            ->all();
    }

    public function customLaborBillingClass(string $key): ?array
    {
        return collect($this->allCustomLaborBillingClasses())->firstWhere('key', $key);
    }

    /**
     * Customer Billing Classes available for new customer selection.
     *
     * @return list<array<string, mixed>>
     */
    public function activeCustomerTypeRows(): array
    {
        return collect($this->customerTypeRows())
            ->filter(fn (array $row): bool => (bool) ($row['is_active'] ?? true))
            ->values()
            ->all();
    }

    /**
     * @return array{key: string, name: string, rate_cents: int, minimum_hours: string, rounding_rule: string, is_default: bool, allows_modifiers: bool, is_active: bool}
     */
    public function defaultLaborCategory(): array
    {
        $categories = $this->laborCategories();

        return collect($categories)->first(
            fn (array $category): bool => $category['is_default'] && $category['is_active'],
        )
            ?? collect($categories)->firstWhere('is_active', true)
            ?? $categories[0];
    }

    /**
     * Flip which labor category is the shop default for new labor lines / Operation Class fallback.
     */
    public function setDefaultLaborCategoryKey(string $categoryKey): void
    {
        $categories = $this->laborCategories();
        $keys = collect($categories)->pluck('key')->all();

        if (! in_array($categoryKey, $keys, true)) {
            throw new InvalidArgumentException("Unknown labor category [{$categoryKey}].");
        }

        $updated = collect($categories)
            ->map(function (array $category) use ($categoryKey): array {
                $category['is_default'] = $category['key'] === $categoryKey;

                return $category;
            })
            ->values()
            ->all();

        $defaultRateCents = (int) collect($updated)->firstWhere('is_default', true)['rate_cents'];

        $this->update([
            'labor_categories' => $updated,
            'default_labor_rate_cents' => $defaultRateCents,
        ]);
    }

    /**
     * @return array{key: string, name: string, rate_cents: int, minimum_hours: string, rounding_rule: string, is_default: bool}|null
     */
    public function laborCategoryByKey(?string $key): ?array
    {
        if (! $key) {
            return $this->defaultLaborCategory();
        }

        return collect($this->laborCategories())->firstWhere('key', $key);
    }

    /**
     * @return array{category_key: string, rate: string, rate_cents: int}
     */
    public function laborDefaultsForBillingPosture(ConcernBillingPosture $posture): array
    {
        $categoryKey = match ($posture) {
            ConcernBillingPosture::RepairPal, ConcernBillingPosture::WarrantyRepairPal => self::WARRANTY_REPAIRPAL_LABOR_CATEGORY_KEY,
            ConcernBillingPosture::WarrantyOther, ConcernBillingPosture::Warranty => self::WARRANTY_OTHER_LABOR_CATEGORY_KEY,
            ConcernBillingPosture::Comeback => self::COMEBACK_LABOR_CATEGORY_KEY,
            default => $this->defaultLaborCategory()['key'],
        };

        $category = $this->laborCategoryByKey($categoryKey) ?? $this->defaultLaborCategory();
        $rateCents = app(LaborAuthority::class)->policyRateCentsFor((string) $category['key'], $posture, $this);

        return [
            'category_key' => (string) $category['key'],
            'rate_cents' => $rateCents,
            'rate' => number_format($rateCents / 100, 2, '.', ''),
        ];
    }

    /**
     * Labor categories priced for a concern with this billing: each rate is the labor
     * policy rate a new line in that category is saved at, not the category's own rate.
     *
     * @return array<int, array{key: string, name: string, rate_cents: int, minimum_hours: string, rounding_rule: string, is_default: bool, allows_modifiers: bool}>
     */
    public function laborCategoriesForBillingPosture(ConcernBillingPosture $posture): array
    {
        $laborAuthority = app(LaborAuthority::class);

        return collect($this->laborCategories())
            ->map(fn (array $category): array => [
                ...$category,
                'rate_cents' => $laborAuthority->policyRateCentsFor($category['key'], $posture, $this),
            ])
            ->all();
    }

    /**
     * @return array{category_key: string, rate: string, rate_cents: int}
     */
    public function laborDefaultsForConcern(ConcernBillingPosture $posture, ?Customer $customer = null): array
    {
        return $this->laborDefaultsForBillingPosture($posture);
    }

    /**
     * @return array<string, string> billing posture value => formatted hourly rate
     */
    public function laborRatesByAdvisorBillingPosture(?Customer $customer = null): array
    {
        $rates = [];

        foreach (ConcernBillingPosture::advisorSelectableCases() as $posture) {
            $rates[$posture->value] = $this->laborDefaultsForBillingPosture($posture)['rate'];
        }

        return $rates;
    }

    /**
     * @return array{
     *     label: string,
     *     title: string,
     *     rate: string,
     *     matrix_name: string,
     *     shop_fee_summary: string
     * }
     */
    public function billingPostureOptionPresentation(ConcernBillingPosture $posture, ?RepairOrder $repairOrder = null): array
    {
        $labor = $this->laborDefaultsForBillingPosture($posture);
        $rate = $labor['rate'];
        $matrix = $posture->defaultPartsMatrix($this);
        $matrixName = (string) ($matrix['name'] ?? 'Shop matrix');
        $shopFee = $repairOrder?->shopFeePolicyFor($posture, $this) ?? $posture->shopFeePolicy($this);

        // decimal:3 cast stringifies as e.g. "5.000" - present "5" / "5.25".
        $feeRate = filled($shopFee['rate'])
            ? rtrim(rtrim(number_format((float) $shopFee['rate'], 3, '.', ''), '0'), '.')
            : null;

        $feeMode = $this->shopFeeMode();
        $flatFee = filled($this->shop_fee_flat_cents)
            ? number_format(((int) $this->shop_fee_flat_cents) / 100, 2, '.', '')
            : null;

        $shopFeeSummary = match (true) {
            ! $shopFee['enabled'] => 'No shop fees',
            $feeMode === 'flat' && $flatFee !== null => '$'.$flatFee.' shop fee per RO',
            $feeMode === 'per_concern' && $flatFee !== null => '$'.$flatFee.' shop fee per concern',
            $feeRate !== null => $feeRate.'% shop fee',
            default => 'Shop fees apply',
        };

        $shopFeeInline = match (true) {
            ! $shopFee['enabled'] => 'No fees',
            $feeMode === 'flat' && $flatFee !== null => '$'.$flatFee.' fee/RO',
            $feeMode === 'per_concern' && $flatFee !== null => '$'.$flatFee.' fee/concern',
            $feeRate !== null => $feeRate.'% fees',
            default => 'Fees apply',
        };

        $label = implode(' · ', [
            $posture->label(),
            '$'.$rate.'/hr',
            $matrixName,
            $shopFeeInline,
        ]);

        $title = implode(' · ', [
            $posture->helpText(),
            '$'.$rate.'/hr labor',
            $matrixName.' parts',
            $shopFeeSummary,
        ]);

        return [
            'label' => $label,
            'title' => $title,
            'rate' => $rate,
            'matrix_name' => $matrixName,
            'shop_fee_summary' => $shopFeeSummary,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $categories
     * @return array<int, array{key: string, name: string, rate_cents: int, minimum_hours: string, rounding_rule: string, is_default: bool, allows_modifiers: bool, is_active: bool}>
     */
    public function normalizeLaborCategories(array $categories, string $defaultCategoryKey): array
    {
        $existingCategories = collect($this->labor_categories ?: self::DEFAULT_LABOR_CATEGORIES)->keyBy('key');

        return collect($categories)
            ->filter(fn (array $category): bool => filled($category['key'] ?? null))
            ->map(function (array $category) use ($existingCategories, $defaultCategoryKey): array {
                $key = (string) $category['key'];
                $existing = $existingCategories->get($key, []);
                $isDefault = $key === $defaultCategoryKey;
                $isActive = filter_var(
                    $category['is_active'] ?? $existing['is_active'] ?? true,
                    FILTER_VALIDATE_BOOLEAN,
                );

                // The shop default must remain available for new labor lines.
                if ($isDefault) {
                    $isActive = true;
                }

                return [
                    'key' => $key,
                    'name' => trim((string) $category['name']),
                    'rate_cents' => (int) round(((float) $category['rate']) * 100),
                    'minimum_hours' => number_format((float) $category['minimum_hours'], 2, '.', ''),
                    'rounding_rule' => (string) ($category['rounding_rule'] ?? $existing['rounding_rule'] ?? 'quarter'),
                    'is_default' => $isDefault,
                    'allows_modifiers' => filter_var(
                        $category['allows_modifiers'] ?? $existing['allows_modifiers'] ?? $this->defaultAllowsModifiersForCategoryKey($key),
                        FILTER_VALIDATE_BOOLEAN,
                    ),
                    'is_active' => $isActive,
                ];
            })
            ->sortBy(fn (array $category): string => mb_strtolower($category['name']))
            ->values()
            ->all();
    }

    public function salesTaxRate(): string
    {
        return rtrim(rtrim(number_format((float) $this->default_tax_rate, 2, '.', ''), '0'), '.');
    }

    public function taxLabel(): string
    {
        return filled($this->tax_label) ? $this->tax_label : 'Tax';
    }

    /**
     * Named tax profiles for settings UI. Falls back to a single legacy-derived profile.
     *
     * @return list<array<string, mixed>>
     */
    public function taxProfiles(): array
    {
        return \App\Ark\Operations\EstimatePricing\ShopTaxCatalog::profilesFromShopSettings($this);
    }

    public function taxDocumentPresentation(): string
    {
        return \App\Ark\Operations\EstimatePricing\ShopTaxCatalog::documentPresentation($this);
    }

    public function shopFeeCap(): string
    {
        return $this->shop_fee_cap_cents === null
            ? ''
            : number_format($this->shop_fee_cap_cents / 100, 2, '.', '');
    }

    public function shopFeeFlat(): string
    {
        return $this->shop_fee_flat_cents === null
            ? ''
            : number_format($this->shop_fee_flat_cents / 100, 2, '.', '');
    }

    public function shopFeeMode(): string
    {
        $mode = (string) ($this->shop_fee_mode ?? 'percent');

        return in_array($mode, ['percent', 'flat', 'per_concern'], true) ? $mode : 'percent';
    }

    /**
     * Which line categories feed the shop fee: labor | parts | both.
     * Default both preserves the historical Labor+Part+Package eligible set.
     */
    public function shopFeeAppliesTo(): string
    {
        $appliesTo = (string) ($this->shop_fee_applies_to ?? 'both');

        return in_array($appliesTo, ['labor', 'parts', 'both'], true) ? $appliesTo : 'both';
    }

    public function defaultDepositEnabled(): bool
    {
        return (bool) ($this->default_deposit_enabled ?? true);
    }

    public function depositPolicyMode(): \App\Ark\Operations\Financial\ShopDepositPolicyMode
    {
        $mode = \App\Ark\Operations\Financial\ShopDepositPolicyMode::tryFrom((string) ($this->deposit_policy_mode ?? ''));

        // Existing suggested-deposit settings stay staff-facing. Portal collection
        // does not automatically demand a deposit until a shop chooses a policy.
        return $mode ?? \App\Ark\Operations\Financial\ShopDepositPolicyMode::Manual;
    }

    public function depositCollectionMode(): \App\Ark\Operations\Financial\ShopDepositPolicyMode
    {
        return $this->depositPolicyMode()->collectionMode();
    }

    public function depositAmountKind(): \App\Ark\Operations\Financial\ShopDepositAmountKind
    {
        return \App\Ark\Operations\Financial\ShopDepositAmountKind::tryFrom((string) ($this->deposit_amount_kind ?? ''))
            ?? \App\Ark\Operations\Financial\ShopDepositAmountKind::Full;
    }

    public function depositPercent(): int
    {
        return max(0, min(100, (int) ($this->deposit_percent ?? 0)));
    }

    public function depositPartsPercent(): int
    {
        if ($this->deposit_parts_percent !== null) {
            return max(0, min(100, (int) $this->deposit_parts_percent));
        }

        return match ($this->depositPolicyMode()) {
            \App\Ark\Operations\Financial\ShopDepositPolicyMode::AutomaticParts => $this->depositAmountKind() === \App\Ark\Operations\Financial\ShopDepositAmountKind::Percent
                ? $this->depositPercent()
                : 100,
            \App\Ark\Operations\Financial\ShopDepositPolicyMode::AutomaticTotal => $this->depositAmountKind() === \App\Ark\Operations\Financial\ShopDepositAmountKind::Percent
                ? $this->depositPercent()
                : 100,
            default => 0,
        };
    }

    public function depositLaborPercent(): int
    {
        if ($this->deposit_labor_percent !== null) {
            return max(0, min(100, (int) $this->deposit_labor_percent));
        }

        return match ($this->depositPolicyMode()) {
            \App\Ark\Operations\Financial\ShopDepositPolicyMode::AutomaticTotal => $this->depositAmountKind() === \App\Ark\Operations\Financial\ShopDepositAmountKind::Percent
                ? $this->depositPercent()
                : 100,
            default => 0,
        };
    }

    public function depositIncludeTaxAndFees(): bool
    {
        if ($this->deposit_include_tax_and_fees !== null) {
            return (bool) $this->deposit_include_tax_and_fees;
        }

        return $this->depositPolicyMode() === \App\Ark\Operations\Financial\ShopDepositPolicyMode::AutomaticTotal;
    }

    /**
     * True after the shop saved the unified calculation fields.
     */
    public function depositCalculationSaved(): bool
    {
        return $this->deposit_parts_percent !== null || $this->deposit_labor_percent !== null;
    }

    /**
     * Parts percentage used for suggested and required deposit math.
     * Unsaved Manual shops keep the legacy parts-inclusion rule.
     */
    public function depositCalculationPartsPercent(): int
    {
        if ($this->deposit_parts_percent !== null) {
            return max(0, min(100, (int) $this->deposit_parts_percent));
        }

        if ($this->depositPolicyMode()->isAutomatic()) {
            return $this->depositPartsPercent();
        }

        return $this->defaultDepositEnabled() && $this->defaultDepositIncludeParts() ? 100 : 0;
    }

    /**
     * Labor percentage used for eligible labor lines.
     * Unsaved Manual shops keep labor at 0 and include diagnostics separately.
     */
    public function depositCalculationLaborPercent(): int
    {
        if ($this->deposit_labor_percent !== null) {
            return max(0, min(100, (int) $this->deposit_labor_percent));
        }

        if ($this->depositPolicyMode()->isAutomatic()) {
            return $this->depositLaborPercent();
        }

        return 0;
    }

    public function depositCalculationDiagnosticPercent(): int
    {
        if (! $this->defaultDepositIncludeDiagnostics()) {
            return 0;
        }

        $laborPercent = $this->depositCalculationLaborPercent();

        return $laborPercent > 0 ? $laborPercent : 100;
    }

    /**
     * Legacy suggested deposits always included line tax and shop fees.
     * After the unified calculation is saved, the shop tax-and-fee flag wins.
     */
    public function depositCalculationIncludeTaxAndFees(): bool
    {
        if ($this->depositCalculationSaved() || $this->depositPolicyMode()->isAutomatic()) {
            return $this->depositIncludeTaxAndFees();
        }

        return true;
    }

    public function depositSuggestionsEnabled(): bool
    {
        if ($this->depositCollectionMode() === \App\Ark\Operations\Financial\ShopDepositPolicyMode::None) {
            return false;
        }

        if ($this->depositCalculationSaved()) {
            return $this->depositCalculationPartsPercent() > 0
                || $this->depositCalculationLaborPercent() > 0
                || $this->depositCalculationDiagnosticPercent() > 0
                || $this->depositAmountKind() === \App\Ark\Operations\Financial\ShopDepositAmountKind::Fixed;
        }

        return $this->defaultDepositEnabled();
    }

    public function depositMinApprovedPartsCents(): int
    {
        return max(0, (int) ($this->deposit_min_approved_parts_cents ?? 0));
    }

    public function depositMinApprovedRepairCents(): int
    {
        return max(0, (int) ($this->deposit_min_approved_repair_cents ?? 0));
    }

    public function depositMinAmountCents(): int
    {
        return max(0, (int) ($this->deposit_min_amount_cents ?? 0));
    }

    public function depositMaxAmountCents(): int
    {
        return max(0, (int) ($this->deposit_max_amount_cents ?? 0));
    }

    /**
     * @return list<string>
     */
    public function depositExcludedBillingClassKeys(): array
    {
        return collect($this->deposit_excluded_billing_class_keys ?? [])
            ->filter(fn (mixed $key): bool => is_string($key) && $key !== '')
            ->values()
            ->all();
    }

    public function depositVoluntaryAdvancesEnabled(): bool
    {
        return (bool) ($this->deposit_voluntary_advances_enabled ?? true);
    }

    public function depositFixedCents(): int
    {
        return max(0, (int) ($this->deposit_fixed_cents ?? 0));
    }

    public function depositRequiredBeforeScheduling(): bool
    {
        return (bool) ($this->deposit_required_before_scheduling ?? false);
    }

    public function depositRequiredBeforeOrderingParts(): bool
    {
        return (bool) ($this->deposit_required_before_ordering_parts ?? false);
    }

    public function depositRequiredBeforeStartingRepairs(): bool
    {
        return (bool) ($this->deposit_required_before_starting_repairs ?? false);
    }

    public function defaultDepositIncludeParts(): bool
    {
        return (bool) ($this->default_deposit_include_parts ?? true);
    }

    public function defaultDepositIncludeDiagnostics(): bool
    {
        return (bool) ($this->default_deposit_include_diagnostics ?? true);
    }

    /**
     * @return list<string>
     */
    public function defaultDepositDiagnosticLaborCategoryKeys(): array
    {
        if ($this->default_deposit_diagnostic_labor_category_keys === null) {
            return self::DEFAULT_DEPOSIT_DIAGNOSTIC_LABOR_CATEGORY_KEYS;
        }

        $keys = collect($this->default_deposit_diagnostic_labor_category_keys)
            ->filter(fn (mixed $key): bool => filled($key))
            ->map(fn (mixed $key): string => (string) $key)
            ->unique()
            ->values()
            ->all();

        // An empty selection is only valid while diagnostics are left out of the deposit.
        return $keys === [] && $this->defaultDepositIncludeDiagnostics()
            ? self::DEFAULT_DEPOSIT_DIAGNOSTIC_LABOR_CATEGORY_KEYS
            : $keys;
    }

    /**
     * @param  list<string>  $selectedKeys
     * @return list<string>
     */
    public function normalizeDefaultDepositDiagnosticLaborCategoryKeys(array $selectedKeys): array
    {
        $allowedKeys = collect($this->laborCategories())->pluck('key')->all();

        return collect($selectedKeys)
            ->filter(fn (mixed $key): bool => filled($key))
            ->map(fn (mixed $key): string => (string) $key)
            ->filter(fn (string $key): bool => in_array($key, $allowedKeys, true))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{from: string, to: string|null, multiplier: string}>
     */
    public function partsMatrixRows(): array
    {
        return $this->defaultPartsMatrix()['rows'];
    }

    /**
     * Active category policies. Missing storage means every suggested category inherits
     * the assigned matrix, so live prices stay unchanged until an owner activates a policy.
     *
     * @return list<array<string, mixed>>
     */
    public function categoryPolicies(): array
    {
        return \App\Ark\Operations\PartsPricing\PartsPricingCategoryCatalog::normalizePolicies(
            $this->parts_category_policies,
        );
    }

    /**
     * Draft category policies for owner review. Drafts never change live prices.
     *
     * @return list<array<string, mixed>>
     */
    public function categoryPolicyDraft(): array
    {
        $draft = $this->parts_category_pricing_draft;
        if (is_array($draft) && isset($draft['policies']) && is_array($draft['policies'])) {
            return \App\Ark\Operations\PartsPricing\PartsPricingCategoryCatalog::normalizePolicies($draft['policies']);
        }

        return $this->categoryPolicies();
    }

    /**
     * Active parts matrices for shop UI and new-RO stamps.
     * Archived matrices remain in storage for historical RO stamps but are excluded here.
     *
     * @return array<int, array{key: string, name: string, is_default: bool, rows: array<int, array<string, mixed>>, is_active?: bool}>
     */
    public function partsMatrices(): array
    {
        return collect($this->parts_matrices ?: self::DEFAULT_PARTS_MATRICES)
            ->filter(fn (array $matrix): bool => ($matrix['is_active'] ?? true) !== false)
            ->map(function (array $matrix): array {
                $matrix['rows'] = collect($matrix['rows'])
                    ->map(function (array $row): array {
                        $row['margin_percentage'] = $this->marginPercentageForMarkup($row['markup_percentage'] ?? null);

                        return $row;
                    })
                    ->sortBy(fn (array $row): float => (float) $row['min_cost'])
                    ->values()
                    ->all();
                $matrix['is_active'] = true;

                return $matrix;
            })
            ->sortBy(fn (array $matrix): string => mb_strtolower($matrix['name']))
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{key: string, name: string, is_default: bool, rows: array<int, array<string, mixed>>, is_active?: bool}>
     */
    public function archivedPartsMatrices(): array
    {
        return collect($this->parts_matrices ?: [])
            ->filter(fn ($matrix): bool => is_array($matrix)
                && filled($matrix['key'] ?? null)
                && ($matrix['is_active'] ?? true) === false)
            ->values()
            ->all();
    }

    /**
     * @return array{key: string, name: string, is_default: bool, rows: array<int, array<string, mixed>>}
     */
    public function defaultPartsMatrix(): array
    {
        return collect($this->partsMatrices())
            ->firstWhere('is_default', true)
            ?? $this->partsMatrices()[0];
    }

    /**
     * @return array{key: string, name: string, is_default: bool, rows: array<int, array<string, mixed>>}|null
     */
    public function partsMatrixByKey(?string $key): ?array
    {
        if (! $key) {
            return $this->defaultPartsMatrix();
        }

        return collect($this->partsMatrices())->firstWhere('key', $key);
    }

    /**
     * @return array<int, array{
     *     name: string,
     *     shop_fees_enabled: bool,
     *     shop_fee_rate_override: string|null,
     *     fee_override: string|null,
     *     discount_type: string,
     *     discount_amount: string|null,
     *     default_parts_matrix_key: string|null
     * }>
     */
    public function customerTypesWithoutPartsMatrix(string $matrixKey): array
    {
        return collect($this->customer_types ?: self::DEFAULT_CUSTOMER_TYPES)
            ->map(function (array $row) use ($matrixKey): array {
                if (($row['default_parts_matrix_key'] ?? null) === $matrixKey) {
                    $row['default_parts_matrix_key'] = null;
                }

                return $this->normalizeStoredCustomerTypeRow($row);
            })
            ->values()
            ->all();
    }

    /**
     * @return array{key: string, name: string, is_default: bool, rows: array<int, array<string, mixed>>}
     */
    public function defaultPartsMatrixForCustomerType(?string $customerType): array
    {
        return $this->partsMatrixForCustomerTypeProfile($customerType)
            ?? $this->defaultPartsMatrix();
    }

    /**
     * Billing profile role for named billing classes used by scope billing postures.
     *
     * @return 'fleet'|'warranty'|null
     */
    public function customerTagBillingProfile(?string $tagName): ?string
    {
        $normalized = mb_strtolower(trim((string) $tagName));

        return match ($normalized) {
            'fleet' => 'fleet',
            'warranty' => 'warranty',
            'repairpal' => 'repairpal',
            'internal' => 'internal',
            'wholesale' => 'wholesale',
            'comeback' => 'comeback',
            default => null,
        };
    }

    /**
     * @return list<array{
     *     name: string,
     *     shop_fees_enabled: bool,
     *     shop_fee_rate_override: string|null,
     *     fee_override: string|null,
     *     discount_type: string,
     *     discount_amount: string|null,
     *     default_parts_matrix_key: string|null
     * }>
     */
    public function primaryBillingClassRows(): array
    {
        $primary = collect(self::PRIMARY_BILLING_CLASSES)
            ->map(fn (string $name): string => mb_strtolower($name));

        return collect($this->customerTypeRows())
            ->filter(fn (array $row): bool => $primary->contains(mb_strtolower($row['name'])))
            ->values()
            ->all();
    }

    public function isRepairPalBillingProfileTag(?string $tagName): bool
    {
        return $this->customerTagBillingProfile($tagName) === 'repairpal';
    }

    public function isComebackBillingProfileTag(?string $tagName): bool
    {
        return $this->customerTagBillingProfile($tagName) === 'comeback';
    }

    public function isFleetBillingProfileTag(?string $tagName): bool
    {
        return $this->customerTagBillingProfile($tagName) === 'fleet';
    }

    public function isWarrantyBillingProfileTag(?string $tagName): bool
    {
        return $this->customerTagBillingProfile($tagName) === 'warranty';
    }

    /**
     * @return list<string>
     */
    public static function standingDiscountTagNames(): array
    {
        return collect(self::DEFAULT_CUSTOMER_TYPES)
            ->filter(fn (array $row): bool => self::standingDiscountPolicyFromRow($row) !== null)
            ->pluck('name')
            ->values()
            ->all();
    }

    /**
     * Standing discount from billing class identity (not scope billing).
     *
     * @return array{type: string, percent: string}|null
     */
    public function standingDiscountPolicy(?string $customerTag): ?array
    {
        return self::standingDiscountPolicyFromRow($this->customerTypeFor($customerTag));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{type: string, percent: string}|null
     */
    public static function standingDiscountPolicyFromRow(array $row): ?array
    {
        $type = (string) ($row['discount_type'] ?? 'none');
        $amount = $row['discount_amount'] ?? null;

        if (! in_array($type, ['labor', 'parts', 'both'], true) || ! filled($amount)) {
            return null;
        }

        $percent = number_format((float) $amount, 2, '.', '');

        if ((float) $percent <= 0) {
            return null;
        }

        return [
            'type' => $type,
            'percent' => $percent,
        ];
    }

    /**
     * @return array{key: string, name: string, is_default: bool, rows: array<int, array<string, mixed>>}|null
     */
    public function partsMatrixForCustomerTypeProfile(?string $profileName): ?array
    {
        if (! filled($profileName)) {
            return null;
        }

        $row = collect($this->customerTypeRows())
            ->first(fn (array $row): bool => strcasecmp($row['name'], (string) $profileName) === 0);

        if ($row === null) {
            return null;
        }

        return $this->partsMatrixByKey($row['default_parts_matrix_key'] ?? null);
    }

    /**
     * Shop-standard billing defaults for customer-pay scopes (not customer tag driven).
     *
     * @return array{enabled: bool, rate: string|null}
     */
    public function shopFeePolicyForBillingDefault(): array
    {
        if (! $this->shop_fee_enabled) {
            return ['enabled' => false, 'rate' => null];
        }

        return [
            'enabled' => true,
            'rate' => filled($this->shop_fee_rate) ? (string) $this->shop_fee_rate : null,
        ];
    }

    public function marginPercentageForMarkup(string|float|int|null $markupPercentage): ?string
    {
        if ($markupPercentage === null || $markupPercentage === '') {
            return null;
        }

        $markup = (float) $markupPercentage;

        if ($markup < 0) {
            return null;
        }

        return (string) (int) round(($markup / (100 + $markup)) * 100);
    }

    /**
     * @return array{
     *     name: string,
     *     shop_fees_enabled: bool,
     *     shop_fee_rate_override: string|null,
     *     fee_override: string|null,
     *     discount_type: string,
     *     discount_amount: string|null,
     *     default_parts_matrix_key: string|null
     * }
     */
    public function customerTypeFor(?string $customerType): array
    {
        $normalized = mb_strtolower(trim((string) $customerType));

        return collect($this->customerTypeRows())
            ->first(fn (array $row): bool => mb_strtolower($row['name']) === $normalized)
            ?? $this->customerTypeRows()[0];
    }

    public function documentPresentationFor(?string $customerType): CustomerDocumentPresentation
    {
        return CustomerDocumentPresentation::fromStoredRow($this->customerTypeFor($customerType));
    }

    public function documentPresentationProfileFor(?string $customerType): CustomerPartPresentationProfile
    {
        $presentation = $this->documentPresentationFor($customerType);

        return match (true) {
            $presentation->showPartNumber && $presentation->showVendor => CustomerPartPresentationProfile::Warranty,
            $presentation->showPartNumber && ! $presentation->showVendor => CustomerPartPresentationProfile::RepairPal,
            default => CustomerPartPresentationProfile::Retail,
        };
    }

    /**
     * @return array{enabled: bool, rate: string|null}
     */
    public function shopFeePolicyForCustomerType(?string $customerType): array
    {
        $row = $this->customerTypeFor($customerType);

        if (! $row['shop_fees_enabled']) {
            return ['enabled' => false, 'rate' => null];
        }

        return [
            'enabled' => true,
            'rate' => filled($row['shop_fee_rate_override'] ?? null)
                ? (string) $row['shop_fee_rate_override']
                : null,
        ];
    }

    /**
     * @return array<int, array{
     *     name: string,
     *     shop_fees_enabled: bool,
     *     shop_fee_rate_override: string|null,
     *     fee_override: string|null,
     *     discount_type: string,
     *     discount_amount: string|null,
     *     default_parts_matrix_key: string|null
     * }>
     */
    public function customerTypeRows(): array
    {
        // Inheriting concerns resolve their customer's class on every posture read; memoize per stored value.
        $source = $this->customer_types ?: self::DEFAULT_CUSTOMER_TYPES;
        $signature = md5((string) json_encode($source));
        if ($this->customerTypeRowsMemo !== null && $this->customerTypeRowsMemo[0] === $signature) {
            return $this->customerTypeRowsMemo[1];
        }

        $normalized = collect($source)
            ->filter(fn ($row): bool => is_array($row))
            ->map(fn (array $row): array => $this->normalizeCustomerTypeRow($row))
            ->values()
            ->all();

        $rows = \App\Ark\Operations\EstimatePricing\CustomerBillingClassIdentity::ensureKeysOnRows($normalized);
        $this->customerTypeRowsMemo = [$signature, $rows];

        return $rows;
    }

    /** @var array{0: string, 1: list<array<string, mixed>>}|null */
    private ?array $customerTypeRowsMemo = null;

    /**
     * Billing classes as saved, in the same order as customerTypeRows(). A null
     * discount_amount here means the class has no discount % override.
     *
     * @return list<array<string, mixed>>
     */
    public function storedCustomerTypeRows(): array
    {
        $normalized = collect($this->customer_types ?: self::DEFAULT_CUSTOMER_TYPES)
            ->filter(fn ($row): bool => is_array($row))
            ->map(fn (array $row): array => $this->normalizeStoredCustomerTypeRow($row))
            ->values()
            ->all();

        return \App\Ark\Operations\EstimatePricing\CustomerBillingClassIdentity::ensureKeysOnRows($normalized);
    }

    /**
     * Locate a customer billing class by stable key (preferred) or display name.
     *
     * @return array<string, mixed>|null
     */
    public function customerTypeRowByKeyOrName(?string $key, ?string $name = null): ?array
    {
        $rows = $this->customerTypeRows();
        $key = trim((string) $key);
        if ($key !== '') {
            $match = collect($rows)->first(fn (array $row): bool => ($row['key'] ?? '') === $key);
            if (is_array($match)) {
                return $match;
            }
        }

        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        return collect($rows)->first(
            fn (array $row): bool => strcasecmp((string) $row['name'], $name) === 0,
        );
    }

    /**
     * Normalize posted/API customer_types payloads for persistence (stable keys included).
     *
     * @param  list<array<string, mixed>>  $customerTypes
     * @param  list<array<string, mixed>>|null  $partsMatrices
     * @return list<array<string, mixed>>
     */
    public function normalizeCustomerTypesInput(array $customerTypes, ?array $partsMatrices = null): array
    {
        $partsMatrices ??= $this->partsMatrices();
        $existingRows = $this->storedCustomerTypeRows();
        $existingByKey = collect($existingRows)
            ->filter(fn (array $row): bool => filled($row['key'] ?? null))
            ->keyBy(fn (array $row): string => (string) $row['key']);
        $existingByName = collect($existingRows)
            ->keyBy(fn (array $row): string => mb_strtolower($row['name']));
        $matrixKeys = collect($partsMatrices)->pluck('key');
        $reservedKeys = [];

        $normalized = collect($customerTypes)
            ->filter(fn (array $row): bool => filled($row['name'] ?? null))
            ->map(function (array $row) use ($existingByKey, $existingByName, $matrixKeys, &$reservedKeys): array {
                $name = trim((string) $row['name']);
                $postedKey = filled($row['key'] ?? null) ? (string) $row['key'] : null;
                $existing = ($postedKey !== null ? $existingByKey->get($postedKey) : null)
                    ?? $existingByName->get(mb_strtolower($name), []);
                $matrixKey = filled($row['default_parts_matrix_key'] ?? null)
                    ? $row['default_parts_matrix_key']
                    : null;

                $stableKey = \App\Ark\Operations\EstimatePricing\CustomerBillingClassIdentity::keyForRow([
                    'key' => $postedKey ?? ($existing['key'] ?? null),
                    'name' => $name,
                ], $reservedKeys);
                $reservedKeys[] = $stableKey;

                $payload = [
                    'key' => $stableKey,
                    'name' => $name,
                    'document_show_part_number' => array_key_exists('document_show_part_number', $row)
                        ? $row['document_show_part_number']
                        : ($existing['document_show_part_number'] ?? null),
                    'document_show_part_brand' => array_key_exists('document_show_part_brand', $row)
                        ? $row['document_show_part_brand']
                        : ($existing['document_show_part_brand'] ?? null),
                    'document_show_vendor' => array_key_exists('document_show_vendor', $row)
                        ? $row['document_show_vendor']
                        : ($existing['document_show_vendor'] ?? null),
                    'document_presentation_profile' => filled($row['document_presentation_profile'] ?? null)
                        ? $row['document_presentation_profile']
                        : ($existing['document_presentation_profile'] ?? null),
                    'is_active' => array_key_exists('is_active', $row)
                        ? $row['is_active']
                        : ($existing['is_active'] ?? true),
                    'shop_fees_enabled' => (bool) ($row['shop_fees_enabled'] ?? $existing['shop_fees_enabled'] ?? true),
                    'shop_fee_rate_override' => array_key_exists('shop_fee_rate_override', $row)
                        ? $row['shop_fee_rate_override']
                        : ($existing['shop_fee_rate_override'] ?? null),
                    'discount_type' => $row['discount_type'] ?? $existing['discount_type'] ?? 'none',
                    'discount_amount' => array_key_exists('discount_amount', $row)
                        ? $row['discount_amount']
                        : ($existing['discount_amount'] ?? null),
                    'default_parts_matrix_key' => $matrixKey !== null && $matrixKeys->contains($matrixKey) ? $matrixKey : null,
                    'pill_color' => $row['pill_color'] ?? $existing['pill_color'] ?? null,
                    'concern_billing_posture' => array_key_exists('concern_billing_posture', $row)
                        ? $row['concern_billing_posture']
                        : ($existing['concern_billing_posture'] ?? null),
                    'is_default' => array_key_exists('is_default', $row)
                        ? (bool) $row['is_default']
                        : (bool) ($existing['is_default'] ?? false),
                    'warranty_mode' => $row['warranty_mode'] ?? $existing['warranty_mode'] ?? null,
                    'warranty' => array_key_exists('warranty', $row)
                        ? $row['warranty']
                        : ($existing['warranty'] ?? null),
                    'document_terms_mode' => $row['document_terms_mode'] ?? $existing['document_terms_mode'] ?? null,
                    'document_terms' => array_key_exists('document_terms', $row)
                        ? $row['document_terms']
                        : ($existing['document_terms'] ?? null),
                ];

                // Drop null flag placeholders so legacy profile migration can still run.
                foreach (['document_show_part_number', 'document_show_part_brand', 'document_show_vendor'] as $flag) {
                    if ($payload[$flag] === null) {
                        unset($payload[$flag]);
                    }
                }

                if (filled($row['labor_column_key'] ?? null)) {
                    $payload['labor_column_key'] = (string) $row['labor_column_key'];
                } elseif (filled($existing['labor_column_key'] ?? null)) {
                    $payload['labor_column_key'] = (string) $existing['labor_column_key'];
                }

                return $this->normalizeStoredCustomerTypeRow($payload);
            })
            ->values()
            ->all();

        return \App\Ark\Operations\EstimatePricing\CustomerBillingClassIdentity::ensureKeysOnRows($normalized);
    }

    /**
     * Discount % a built-in billing class uses when it has no override, such as Military.
     */
    public static function builtInDiscountAmountFor(?string $customerType): ?string
    {
        $default = collect(self::DEFAULT_CUSTOMER_TYPES)
            ->first(fn (array $row): bool => strcasecmp($row['name'], trim((string) $customerType)) === 0);

        return self::formatDiscountAmount($default['discount_amount'] ?? null);
    }

    private static function formatDiscountAmount(mixed $amount): ?string
    {
        return filled($amount) ? number_format((float) $amount, 2, '.', '') : null;
    }

    /**
     * @return array<string, string>
     */
    public static function defaultCustomerTypeDisclaimerMap(): array
    {
        return self::DEFAULT_CUSTOMER_TYPE_DISCLAIMERS;
    }

    public function globalDocumentDisclaimerFor(FinancialDocumentType $documentType): string
    {
        $disclaimer = $documentType === FinancialDocumentType::Invoice
            ? $this->invoice_disclaimer
            : $this->estimate_disclaimer;

        if (! filled($disclaimer)) {
            return $documentType === FinancialDocumentType::Invoice
                ? self::DEFAULT_INVOICE_DISCLAIMER
                : self::DEFAULT_ESTIMATE_DISCLAIMER;
        }

        return trim((string) $disclaimer);
    }

    public function customerTypeDocumentDisclaimerFor(?string $customerType): ?string
    {
        $key = mb_strtolower(trim((string) $customerType));

        if ($key === '') {
            return null;
        }

        $disclaimer = $this->customerTypeDisclaimerMap()[$key] ?? null;

        return filled($disclaimer) ? trim((string) $disclaimer) : null;
    }

    public function authorizationLanguage(): ?string
    {
        if (! filled($this->authorization_language)) {
            return self::DEFAULT_AUTHORIZATION_LANGUAGE;
        }

        return trim((string) $this->authorization_language);
    }

    public function invoiceSummaryLanguage(): string
    {
        return self::DEFAULT_INVOICE_SUMMARY_LANGUAGE;
    }

    public function portalSignatureRequired(): bool
    {
        return (bool) $this->portal_signature_required;
    }

    /**
     * Shop-wide display names for card readers, keyed by the processor's device reference.
     *
     * @return array<string, string>
     */
    public function paymentReaderNames(): array
    {
        $names = [];
        foreach (is_array($this->payment_reader_names) ? $this->payment_reader_names : [] as $deviceRef => $name) {
            $deviceRef = (string) $deviceRef;
            $name = is_scalar($name) ? trim((string) $name) : '';
            if ($deviceRef !== '' && $name !== '') {
                $names[$deviceRef] = $name;
            }
        }

        return $names;
    }

    /**
     * ISO 3166-1 alpha-2 billing country supplied to card processors.
     * United States is the only active market; Canada remains reserved for a later activation.
     */
    public function paymentBillingCountry(): string
    {
        $country = strtoupper(trim((string) ($this->attributes['payment_billing_country'] ?? $this->payment_billing_country ?? 'US')));

        return $country === 'US' ? 'US' : 'US';
    }

    public function documentTypography(): DocumentTypography
    {
        return DocumentTypography::fromStored($this->attributes['document_typography'] ?? null);
    }

    public function customerPartDescriptionMode(): CustomerPartDescriptionMode
    {
        return CustomerPartDescriptionMode::fromStored(
            $this->attributes['customer_part_description_mode'] ?? $this->customer_part_description_mode ?? null,
        );
    }

    public function customerPartShowManufacturerNumber(): bool
    {
        return (bool) ($this->attributes['customer_part_show_manufacturer_number'] ?? $this->customer_part_show_manufacturer_number ?? false);
    }

    public function customerPartShowSupplier(): bool
    {
        return (bool) ($this->attributes['customer_part_show_supplier'] ?? $this->customer_part_show_supplier ?? false);
    }

    public function customerPartShowSupplierSku(): bool
    {
        return (bool) ($this->attributes['customer_part_show_supplier_sku'] ?? $this->customer_part_show_supplier_sku ?? false);
    }

    public function customerPartAllowDescriptionOverride(): bool
    {
        if (! array_key_exists('customer_part_allow_description_override', $this->attributes)
            && $this->customer_part_allow_description_override === null) {
            return true;
        }

        return (bool) ($this->attributes['customer_part_allow_description_override'] ?? $this->customer_part_allow_description_override ?? true);
    }

    /**
     * @return array<string, string>
     */
    public function customerTypeDisclaimerMap(): array
    {
        $stored = collect($this->customer_type_disclaimers ?: [])
            ->mapWithKeys(fn (mixed $disclaimer, string|int $key): array => [
                is_string($key) ? mb_strtolower(trim($key)) : mb_strtolower(trim((string) $key)) => trim((string) $disclaimer),
            ])
            ->filter(fn (string $disclaimer): bool => $disclaimer !== '')
            ->all();

        return [
            ...self::defaultCustomerTypeDisclaimerMap(),
            ...$stored,
        ];
    }

    /**
     * @param  array<string, string|null>  $disclaimers
     * @return array<string, string>
     */
    public function normalizeCustomerTypeDisclaimerInput(array $disclaimers): array
    {
        $allowed = collect($this->customerTypeRows())
            ->map(fn (array $row): string => mb_strtolower($row['name']))
            ->all();

        return collect($disclaimers)
            ->mapWithKeys(fn (mixed $disclaimer, string|int $key): array => [
                mb_strtolower(trim((string) $key)) => filled($disclaimer) ? trim((string) $disclaimer) : '',
            ])
            ->only($allowed)
            ->filter(fn (string $disclaimer): bool => $disclaimer !== '')
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{
     *     name: string,
     *     shop_fees_enabled: bool,
     *     shop_fee_rate_override: string|null,
     *     fee_override: string|null,
     *     discount_type: string,
     *     discount_amount: string|null,
     *     default_parts_matrix_key: string|null
     * }
     */
    public function normalizeCustomerTypeRow(array $row): array
    {
        $name = trim((string) ($row['name'] ?? 'Retail'));
        $defaults = collect(self::DEFAULT_CUSTOMER_TYPES)
            ->keyBy(fn (array $default): string => mb_strtolower($default['name']))
            ->get(mb_strtolower($name), []);
        $shopFeesEnabled = $row['shop_fees_enabled'] ?? $defaults['shop_fees_enabled'] ?? null;

        if ($shopFeesEnabled === null) {
            $feeOverride = $row['fee_override'] ?? null;
            $shopFeesEnabled = ! in_array($feeOverride, ['none', '0', '0.0', '0.00'], true);
        }

        $shopFeesEnabled = (bool) $shopFeesEnabled;
        $rateOverride = $shopFeesEnabled && filled($row['shop_fee_rate_override'] ?? null)
            ? number_format((float) $row['shop_fee_rate_override'], 3, '.', '')
            : null;

        $resolvedName = $name !== '' ? $name : 'Retail';
        $concernBillingPosture = self::selectableConcernBillingPosture($row['concern_billing_posture'] ?? null);

        $presentation = $this->documentPresentationFromCustomerTypeInput($row, $defaults, $resolvedName);

        $normalized = [
            'name' => $resolvedName,
            ...$presentation->toRow(),
            // Legacy label kept for older readers; checkbox flags are authoritative.
            'document_presentation_profile' => match (true) {
                $presentation->showPartNumber && $presentation->showVendor => CustomerPartPresentationProfile::Warranty->value,
                $presentation->showPartNumber && ! $presentation->showVendor => CustomerPartPresentationProfile::RepairPal->value,
                default => CustomerPartPresentationProfile::Retail->value,
            },
            'shop_fees_enabled' => $shopFeesEnabled,
            'shop_fee_rate_override' => $rateOverride,
            'fee_override' => $shopFeesEnabled ? $rateOverride : 'none',
            'discount_type' => $discountType = $row['discount_type'] ?? $defaults['discount_type'] ?? 'none',
            'discount_amount' => $discountType === 'none'
                ? null
                : (filled($row['discount_amount'] ?? $defaults['discount_amount'] ?? null)
                    ? number_format((float) ($row['discount_amount'] ?? $defaults['discount_amount']), 2, '.', '')
                    : null),
            'default_parts_matrix_key' => $row['default_parts_matrix_key'] ?? $defaults['default_parts_matrix_key'] ?? null,
            'pill_color' => BillingClassPillColor::resolve($row['pill_color'] ?? null, $resolvedName),
            'is_active' => array_key_exists('is_active', $row)
                ? (bool) $row['is_active']
                : (array_key_exists('is_active', $defaults) ? (bool) $defaults['is_active'] : true),
            'is_default' => array_key_exists('is_default', $row)
                ? (bool) $row['is_default']
                : (bool) ($defaults['is_default'] ?? false),
            'warranty_mode' => \App\Ark\Operations\EstimatePricing\BillingClassWarrantyMode::tryFromMixed(
                $row['warranty_mode'] ?? $defaults['warranty_mode'] ?? null,
            )->value,
            'warranty' => \App\Ark\Operations\EstimatePricing\BillingClassWarranty::fromArray(
                is_array($row['warranty'] ?? null)
                    ? $row['warranty']
                    : (is_array($defaults['warranty'] ?? null) ? $defaults['warranty'] : null),
            )->toArray(),
            'document_terms_mode' => \App\Ark\Operations\EstimatePricing\BillingClassDocumentTermsMode::tryFromMixed(
                $row['document_terms_mode'] ?? $defaults['document_terms_mode'] ?? null,
            )->value,
            'document_terms' => filled($row['document_terms'] ?? null)
                ? trim((string) $row['document_terms'])
                : (filled($defaults['document_terms'] ?? null) ? trim((string) $defaults['document_terms']) : null),
            ...($concernBillingPosture !== null ? ['concern_billing_posture' => $concernBillingPosture->value] : []),
        ];

        if (filled($row['key'] ?? null)) {
            $normalized['key'] = (string) $row['key'];
        } elseif (filled($defaults['key'] ?? null)) {
            $normalized['key'] = (string) $defaults['key'];
        }

        if (filled($row['labor_column_key'] ?? null)) {
            $normalized['labor_column_key'] = (string) $row['labor_column_key'];
        } elseif (filled($defaults['labor_column_key'] ?? null)) {
            $normalized['labor_column_key'] = (string) $defaults['labor_column_key'];
        }

        return $normalized;
    }

    public function shopWarranty(): \App\Ark\Operations\EstimatePricing\BillingClassWarranty
    {
        $stored = \App\Ark\Operations\EstimatePricing\BillingClassWarranty::fromArray(
            is_array($this->shop_warranty) ? $this->shop_warranty : null,
        );

        return $stored->isEmpty()
            ? \App\Ark\Operations\EstimatePricing\BillingClassWarranty::shopDefault()
            : $stored;
    }

    /**
     * Designated shop default billing class key (exactly one active default).
     */
    public function defaultBillingClassKey(): string
    {
        $rows = collect($this->customerTypeRows())
            ->filter(fn (array $row): bool => (bool) ($row['is_active'] ?? true));

        $default = $rows->first(fn (array $row): bool => (bool) ($row['is_default'] ?? false));

        return (string) (($default['key'] ?? null) ?: ($rows->first()['key'] ?? 'retail'));
    }

    /**
     * Display name for the designated shop default billing class.
     */
    public function defaultBillingClassName(): string
    {
        $row = $this->customerTypeRowByKeyOrName($this->defaultBillingClassKey());

        return (string) ($row['name'] ?? 'Retail');
    }

    /**
     * The billing a new concern starts with for a customer in this billing class: the billing the
     * class names when the shop chose one, otherwise the billing its name implies.
     */
    public function concernBillingPostureForCustomerType(?string $customerType): ConcernBillingPosture
    {
        $row = collect($this->customerTypeRows())
            ->first(fn (array $row): bool => strcasecmp($row['name'], trim((string) $customerType)) === 0);

        return self::selectableConcernBillingPosture($row['concern_billing_posture'] ?? null)
            ?? ConcernBillingPosture::defaultForCustomerTag($customerType);
    }

    private static function selectableConcernBillingPosture(mixed $value): ?ConcernBillingPosture
    {
        $posture = is_string($value) ? ConcernBillingPosture::tryFrom($value) : null;

        return $posture !== null && in_array($posture, ConcernBillingPosture::advisorSelectableCases(), true)
            ? $posture
            : null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $defaults
     */
    private function documentPresentationFromCustomerTypeInput(
        array $row,
        array $defaults,
        string $resolvedName,
    ): CustomerDocumentPresentation {
        if (array_key_exists('document_show_part_number', $row)
            || array_key_exists('document_show_part_brand', $row)
            || array_key_exists('document_show_vendor', $row)) {
            return CustomerDocumentPresentation::fromStoredRow([
                ...$row,
                'name' => $resolvedName,
            ]);
        }

        if (filled($row['document_presentation_profile'] ?? null)) {
            return CustomerDocumentPresentation::fromLegacyProfile(
                CustomerPartPresentationProfile::fromStored((string) $row['document_presentation_profile']),
            );
        }

        return CustomerDocumentPresentation::fromStoredRow([
            ...$defaults,
            'name' => $resolvedName,
        ]);
    }

    /**
     * The row to save. Unlike normalizeCustomerTypeRow(), a blank discount % stays
     * null, so a built-in class keeps resolving to its built-in percent.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function normalizeStoredCustomerTypeRow(array $row): array
    {
        $normalized = $this->normalizeCustomerTypeRow($row);
        $normalized['discount_amount'] = $normalized['discount_type'] === 'none'
            ? null
            : self::formatDiscountAmount($row['discount_amount'] ?? null);

        return $normalized;
    }

    public function billingClassPillClass(?string $name): string
    {
        $name = trim((string) ($name !== null && $name !== '' ? $name : 'Retail'));
        $row = collect($this->customerTypeRows())->first(
            fn (array $type): bool => strcasecmp($type['name'], $name) === 0,
        );

        return BillingClassPillColor::classFor($row['pill_color'] ?? null, $name);
    }

    /**
     * @return array<string, mixed>
     */
    public function shopOverheadStateArray(): array
    {
        return is_array($this->shop_overhead_state) ? $this->shop_overhead_state : [];
    }

    public function shopOverheadPerHour(): ?float
    {
        if ($this->shop_overhead_per_hour_cents === null) {
            return null;
        }

        return $this->shop_overhead_per_hour_cents / 100;
    }

    /**
     * Shop reply-to. Production dropped the Postmark columns; the shop email remains.
     */
    public function customerReplyToAddress(): ?string
    {
        if (ShopSettingsSchema::has('postmark_reply_to')) {
            $stored = $this->getAttributes()['postmark_reply_to'] ?? null;
            if (filled($stored)) {
                return (string) $stored;
            }
        }

        return filled($this->email) ? (string) $this->email : null;
    }

    public function customerReplyToName(): ?string
    {
        if (ShopSettingsSchema::has('postmark_reply_to_name')) {
            $stored = $this->getAttributes()['postmark_reply_to_name'] ?? null;
            if (filled($stored)) {
                return (string) $stored;
            }
        }

        return filled($this->shop_name) ? (string) $this->shop_name : null;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function persistTrusted(array $attributes): bool
    {
        $columns = array_flip(Schema::getColumnListing($this->getTable()));
        $stored = array_intersect_key($attributes, $columns);
        if ($stored === []) {
            return true;
        }

        return $this->forceFill($stored)->save();
    }
}
