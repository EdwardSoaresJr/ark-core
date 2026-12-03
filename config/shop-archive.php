<?php

/**
 * Portable Shop Archive v1 — machine-readable coverage and exclusion catalog.
 *
 * Human-readable companion: docs/installation/shop-archive-coverage-matrix.md
 */
return [

    'archive_type' => 'ark.portable_shop_archive',

    'format_version' => 1,

    /*
    |--------------------------------------------------------------------------
    | Payload encoding (not raw mysqldump SQL)
    |--------------------------------------------------------------------------
    */
    'payload_mode' => 'structured_jsonl',

    'forbidden_payload_extensions' => ['sql', 'dump', 'gz', 'bz2'],

    /*
    |--------------------------------------------------------------------------
    | Business-data coverage (phase 4 foundation = export parity with SaaS CSV)
    |--------------------------------------------------------------------------
    |
    | required: manifest must include this table bundle for completeness v1.
    | includes_files: binary payloads live under files/<table>/...
    */
    'coverage' => [
        'customers' => [
            'label' => 'Customers',
            'required' => true,
            'phase' => 1,
            'includes_files' => false,
        ],
        'vehicles' => [
            'label' => 'Vehicles',
            'required' => true,
            'phase' => 1,
            'includes_files' => false,
        ],
        'repair_orders' => [
            'label' => 'Repair orders',
            'required' => true,
            'phase' => 1,
            'includes_files' => false,
        ],
        'repair_order_concerns' => [
            'label' => 'Repair order concerns',
            'required' => true,
            'phase' => 1,
            'includes_files' => false,
        ],
        'repair_order_lines' => [
            'label' => 'Repair order lines',
            'required' => true,
            'phase' => 1,
            'includes_files' => false,
        ],
        'repair_order_ledger_entries' => [
            'label' => 'Repair order ledger entries',
            'required' => true,
            'phase' => 1,
            'includes_files' => false,
        ],
        'appointments' => [
            'label' => 'Appointments',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'estimate_documents' => [
            'label' => 'Estimate and invoice documents',
            'required' => false,
            'phase' => 1,
            'includes_files' => true,
            'attachment_required' => false,
        ],
        'documents' => [
            'label' => 'Stored documents',
            'required' => false,
            'phase' => 1,
            'includes_files' => true,
            'attachment_required' => true,
        ],
        'inspections' => [
            'label' => 'Inspections',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'inspection_items' => [
            'label' => 'Inspection items',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'inspection_item_measurements' => [
            'label' => 'Inspection measurements',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'inspection_item_photos' => [
            'label' => 'Inspection photos',
            'required' => false,
            'phase' => 1,
            'includes_files' => true,
            'attachment_required' => true,
        ],
        'evidence' => [
            'label' => 'Repair order evidence media (immutable bytes)',
            'required' => false,
            'phase' => 1,
            'includes_files' => true,
            'attachment_required' => true,
        ],
        'evidence_attachments' => [
            'label' => 'Evidence attachment link rows',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'conversations' => [
            'label' => 'Conversation threads (historical transcript parents)',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'conversation_participants' => [
            'label' => 'Conversation participants',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'conversation_messages' => [
            'label' => 'Conversation messages (historical transcript text)',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'conversation_message_attachments' => [
            'label' => 'Conversation message attachments (historical MMS/media bytes)',
            'required' => false,
            'phase' => 1,
            'includes_files' => true,
            'attachment_required' => true,
        ],
        'directory_organizations' => [
            'label' => 'Directory organizations (warranty, supplier, and other contacts)',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'directory_people' => [
            'label' => 'Directory people',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'directory_endpoints' => [
            'label' => 'Directory phone, email, address, and website entries',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'directory_organization_memberships' => [
            'label' => 'Directory organization memberships',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'customer_contact_assignments' => [
            'label' => 'Customer contact role assignments',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'repair_order_participants' => [
            'label' => 'Repair order participants',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'repair_order_contact_overrides' => [
            'label' => 'Repair order recipient overrides',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'directory_merge_events' => [
            'label' => 'Directory merge audit events',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'scoped_notes' => [
            'label' => 'Scoped notes',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'scoped_note_links' => [
            'label' => 'Scoped note links to repair orders',
            'required' => false,
            'phase' => 1,
            'includes_files' => false,
        ],
        'shop_settings' => [
            'label' => 'Shop settings snapshot (non-secret keys only)',
            'required' => false,
            'phase' => 2,
            'includes_files' => false,
        ],
        'staff_users' => [
            'label' => 'Staff directory (passwords excluded; invite reset on import)',
            'required' => false,
            'phase' => 2,
            'includes_files' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Tables never included in a portable archive
    |--------------------------------------------------------------------------
    */
    'excluded_tables' => [
        'sessions',
        'password_reset_tokens',
        'personal_access_tokens',
        'oauth_access_tokens',
        'oauth_refresh_tokens',
        'oauth_clients',
        'oauth_personal_access_clients',
        'failed_jobs',
        'jobs',
        'job_batches',
        'cache',
        'cache_locks',
        'telescope_entries',
        'telescope_entries_tags',
        'telescope_monitoring',
        'horizon_jobs',
        'horizon_job_tags',
        'horizon_supervisors',
        'horizon_metrics',
        'printing_qz_certificates',
        'platform_pairing_tokens',
        'station_tokens',
    ],

    /*
    |--------------------------------------------------------------------------
    | Column exclusion (applied on export and verified on import)
    |--------------------------------------------------------------------------
    */
    'excluded_column_patterns' => [
        '/password/i',
        '/token/i',
        '/secret/i',
        '/remember/i',
        '/two_factor/i',
        '/api_key/i',
        '/card_number/i',
        '/cvv/i',
        '/signature_key/i',
        '/private_key/i',
        '/client_secret/i',
    ],

    'restricted_categories' => [
        'authentication_secrets' => [
            'description' => 'Password hashes, remember tokens, 2FA secrets, API tokens',
            'patterns' => ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'],
        ],
        'payment_credentials' => [
            'description' => 'Card numbers, CVV, processor vault keys',
            'patterns' => ['card_number', 'cvv', 'payment_method_token', 'stripe_secret'],
        ],
        'integration_credentials' => [
            'description' => 'Third-party API keys bundled with the shop (re-enter on destination)',
            'patterns' => ['api_key', 'client_secret', 'access_token', 'refresh_token'],
        ],
        'platform_infrastructure' => [
            'description' => 'SaaS central linkage, billing cursors, Stancl tenancy metadata',
            'tables' => ['domains', 'tenant_user_impersonation_tokens'],
        ],
        'communications_provider_state' => [
            'description' => 'Hosted SMS/voice registration secrets (Shop product)',
            'patterns' => ['twilio_', 'telnyx_', 'bandwidth_'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Destination guards (standalone import)
    |--------------------------------------------------------------------------
    */
    'nonempty_probe_tables' => [
        'customers',
        'repair_orders',
        'vehicles',
    ],

    /*
    |--------------------------------------------------------------------------
    | Catalog / authorization seed tables (non-operational)
    |--------------------------------------------------------------------------
    |
    | After migrate, these may contain rows from Core seeders. Apply still
    | refuses operational probe tables above; imports run only into a clean shop.
    */
    'authorized_seed_tables' => [
        'repair_order_status_definitions',
        'permissions',
        'roles',
        'role_has_permissions',
        'model_has_roles',
        'model_has_permissions',
    ],

    'apply_order' => [
        'staff_users',
        'shop_settings',
        'customers',
        'vehicles',
        'directory_organizations',
        'directory_people',
        'directory_organization_memberships',
        'directory_endpoints',
        'customer_contact_assignments',
        'directory_merge_events',
        'repair_orders',
        'repair_order_participants',
        'repair_order_contact_overrides',
        'repair_order_concerns',
        'repair_order_lines',
        'estimate_documents',
        'repair_order_ledger_entries',
        'appointments',
        'inspections',
        'inspection_items',
        'inspection_item_measurements',
        'inspection_item_photos',
        'documents',
        'evidence',
        'evidence_attachments',
        'conversations',
        'conversation_participants',
        'conversation_messages',
        'conversation_message_attachments',
        'scoped_notes',
        'scoped_note_links',
    ],

    'field_catalog' => 'shop-archive-fields.php',

    /*
    |--------------------------------------------------------------------------
    | Portable Laravel-encrypted fields (portable secret envelopes in JSONL)
    |--------------------------------------------------------------------------
    |
    | Export decrypts with source APP_KEY and writes ark.portable_secret.v1 envelopes.
    | Import unwraps with manifest portable_secrets transport key — never source APP_KEY.
    */
    'portable_encrypted_columns' => [
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachment mapping (import apply)
    |--------------------------------------------------------------------------
    */
    'attachment_storage' => [
        'roots' => [
            'documents' => 'documents',
            'inspection_item_photos' => 'inspections/photos',
            'evidence' => 'evidence',
            'evidence_attachments' => 'evidence',
            'estimate_documents' => 'estimates',
            'conversation_message_attachments' => 'conversations/attachments',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Attachment export (complete portable archive)
    |--------------------------------------------------------------------------
    */
    'attachment_export' => [
        'max_bytes' => 300 * 1024 * 1024,
    ],

    'attachment_path_columns' => [
        'documents' => ['storage_path'],
        'inspection_item_photos' => ['storage_path'],
        'evidence' => ['storage_path'],
        'estimate_documents' => ['pdf_path'],
        'evidence_attachments' => [],
        'conversation_message_attachments' => ['storage_path'],
    ],

    'compatibility' => [
        'minimum_core_format_revision' => 1,
        'documented_at' => '2026-12-01',
    ],
];