# PostgreSQL Core migration audit

This audit covers all 394 files in `database/migrations` (393 top-level migrations and `deferred/2026_09_05_140000_drop_website_growth_schema_from_core.php`) and all 21 files in `database/seeders` (20 seeders and one shared trait). All files were scanned for driver-specific branches, raw SQL, data backfills, boolean and JSON handling, generated columns, and identifier lengths. Driver-specific and non-declarative operations were reviewed individually. The resulting PostgreSQL 17 and MySQL 8.4 schemas were compared.

Every change is conditional on PostgreSQL. MySQL and SQLite keep their existing code paths. The changes add no commercial functionality to public Core.

## Changes

| File | Change |
| --- | --- |
| `database/migrations/2026_06_11_100000_add_conversation_message_attachments_and_reads.php` | PostgreSQL uses `conv_msg_attach_msg_fk`; the default foreign-key name is 64 characters. |
| `database/migrations/2026_06_22_100000_hash_estimate_access_tokens.php` | PostgreSQL converts `estimate_access_tokens.token_hash` to `CHAR(64)` and restores `token` as `CHAR(64)` on rollback, matching MySQL. |
| `database/migrations/2026_06_25_100000_add_rte_lab_vehicle_segment_index.php` | PostgreSQL creates `rte_lab.vehicle_segment` as a stored generated column, matching MySQL. Previously PostgreSQL used a one-time backfill that did not update when `lab_id` changed. SQLite retains its previous behavior. |
| `database/migrations/2026_06_25_110000_create_scope_entry_concept_authority.php` | PostgreSQL uses `scope_concept_obs_concern_fk`; the default foreign-key name is 64 characters. |
| `database/migrations/2026_07_27_220000_create_technician_time_sessions_tables.php` | PostgreSQL uses `tech_time_session_corr_user_fk`; the default foreign-key name is 64 characters. |
| `database/migrations/2026_07_27_230000_inspection_templates_v1_slots_and_assignment.php` | PostgreSQL checks for the existing `inspection_templates.slug` unique index before creating it. Other index errors now fail instead of being swallowed inside a PostgreSQL transaction. |
| `database/migrations/2026_09_18_140000_add_default_note_audience_to_shop_settings.php` | PostgreSQL backfills `shop_settings.default_notes_visible_to_customer` with a boolean expression. The original expression compared and assigned integers, which PostgreSQL rejects for boolean columns. |
| `database/migrations/2026_11_10_180000_labor_matrix_profile_v2_and_programming_split.php` | PostgreSQL uses case-insensitive `ILIKE` for the billing-minimum backfill, matching the default MySQL collation. |
| `database/migrations/2026_11_15_100000_add_billing_inheritance_and_customer_class_key.php` | PostgreSQL runs the optional legacy billing-class linking inside a nested transaction, so a caught database error rolls back to a savepoint and the migration can continue. |
| `database/seeders/CloudScreenshotStageSeeder.php` | PostgreSQL uses case-insensitive matching for demo participant display names. |
| `database/seeders/LivingDemoSeeder.php` | PostgreSQL uses case-insensitive matching when removing previous living-demo appointments. |

## Existing driver-specific behavior

The following migrations contain driver-specific handling or raw SQL and were checked for silent PostgreSQL omissions:

- `2026_06_04_120000_rename_repair_order_shop_number_column.php`
- `2026_06_04_120001_allow_null_repair_order_shop_number_until_assigned.php`
- `2026_06_04_220000_default_repair_order_concern_disposition_to_draft.php`
- `2026_06_06_120000_default_accent_theme_to_ark2.php`
- `2026_06_09_120000_add_posted_at_to_repair_orders.php`
- `2026_06_11_100000_add_conversation_message_attachments_and_reads.php`
- `2026_06_22_100000_hash_estimate_access_tokens.php`
- `2026_06_25_100000_add_rte_lab_vehicle_segment_index.php`
- `2026_06_25_110000_create_scope_entry_concept_authority.php`
- `2026_06_25_120000_add_audience_to_scope_entry_concept_observations.php`
- `2026_06_26_100001_add_sms_slices_to_communication_reviews.php`
- `2026_07_16_180000_add_messenger_page_routing_columns.php`
- `2026_07_27_220000_create_technician_time_sessions_tables.php`
- `2026_07_27_230000_inspection_templates_v1_slots_and_assignment.php`
- `2026_08_30_064351_default_users_display_theme_to_light.php`
- `2026_09_05_200000_make_appointments_customer_optional_with_contact_snapshots.php`
- `2026_09_18_140000_add_default_note_audience_to_shop_settings.php`
- `2026_09_18_210000_enforce_website_publication_integrity.php`
- `2026_11_04_150000_create_online_booking_tables.php`
- `2026_11_10_180000_labor_matrix_profile_v2_and_programming_split.php`
- `2026_11_15_100000_add_billing_inheritance_and_customer_class_key.php`

The other branches provide PostgreSQL equivalents for column renames, nullability, defaults, posted-at backfills, index inspection, and the unique current-publication index. The messenger page backfill uses a portable PHP implementation outside MySQL. The deferred migration removes the website growth schema on fresh installs; it is omitted when `ARK_PRESERVE_WEBSITE_GROWTH_SCHEMA=true`.

## Verification

The following commands were run from Core after loading `C:\Projects\ark-postgresql\env.ps1`:

```powershell
Set-ArkDb pgsql ark_core_work_pg
php -d memory_limit=1G artisan migrate --force --no-interaction --no-ansi
php -d memory_limit=1G artisan migrate --force --no-interaction --no-ansi

Set-ArkDb mysql ark_core_work_mysql
php -d memory_limit=1G artisan migrate --force --no-interaction --no-ansi
php -d memory_limit=1G artisan migrate --force --no-interaction --no-ansi
```

Both engines applied all 394 migrations. The second run on each engine reported `Nothing to migrate.` PostgreSQL was rebuilt with `php -d memory_limit=1G artisan migrate:fresh --force --no-interaction --no-ansi --quiet` after the final token-column change, and the repeated migration was again a no-op.

With `ARK_PRESERVE_WEBSITE_GROWTH_SCHEMA=true`, separate databases `ark_core_work_preserve_pg` and `ark_core_work_preserve_mysql` each ran 393 migrations successfully, and repeated migrations were no-ops. Both produced 192 tables, 2,513 columns, and 352 foreign keys. The differences were the same kinds as in the default installation: 186 MySQL foreign-key supporting indexes and the different representation of the current-publication unique index.

A fresh SQLite database also applied the migrations, and a repeated SQLite migration reported `Nothing to migrate.`

### Schema comparison

The default fresh installation produces the same 176 tables on both engines, with 2,301 columns and 335 foreign keys. Column names, nullability, defaults, auto-increment behavior, and foreign-key targets and actions match after normalizing engine-specific representations. All 106 JSON columns are JSON on both engines. Both engines have the stored generated `rte_lab.vehicle_segment` column. Neither engine has user triggers or explicit check constraints in the resulting schema. PostgreSQL has 161 sequences, one for each auto-increment column. All PostgreSQL table, column, index, and foreign-key identifiers are within 63 bytes.

Remaining schema differences:

- MySQL automatically creates indexes for foreign keys. PostgreSQL does not. Of the index differences, 176 are MySQL indexes supporting foreign keys. The foreign-key constraints themselves exist and are enforced on both engines. These missing PostgreSQL indexes can affect lookup and parent-deletion performance.
- `website_pub_one_current` is a MySQL functional unique index and a PostgreSQL partial unique index. Both enforce one current publication per website.
- PostgreSQL represents MySQL unsigned integers as signed integers, and represents long text and UUID values with its native types.

### Rollback and populated backfills

On a separate PostgreSQL database, all migrations were executed in order. Immediately after each of the nine changed migrations and seven additional driver-specific migrations, the migration was rolled back and reapplied. All 16 down/up cycles succeeded. Synthetic data verified token hashing, generated vehicle segments on insert and update, boolean note-audience backfills, and case-insensitive billing-minimum backfills.

On MySQL, five changed migrations were also rolled back and reapplied successfully on the final schema: estimate token hashing, generated vehicle segments, default note audience, labor matrix profile, and billing inheritance.

The estimate access token rollback cannot recover plaintext tokens from hashes; that rollback was tested after removing the synthetic token row. The deferred growth-schema removal migration has an intentionally empty rollback.

### Seeders

`php -d memory_limit=1G artisan db:seed --force --no-interaction --no-ansi` succeeded on PostgreSQL. The seven additional seeders (`ClusterSeeder`, `DemoEncounterSeeder`, `DemoWorkTemplatesSeeder`, `DemoHistoricalWorkRecallSeeder`, `LivingDemoSeeder`, `TestCustomerSeeder`, and `CloudScreenshotStageSeeder`) also succeeded individually through Artisan. After seeding, all 161 PostgreSQL sequences were ahead of the maximum stored ID. Eight basic seeders succeeded on MySQL.

The local PDF runtime was unavailable, so demo seeders logged PDF generation errors and retained their document snapshots.

## Limitations

- MySQL's default collation is case-insensitive, while PostgreSQL string equality and unique indexes are case-sensitive. The explicit `LIKE` backfill and demo-seeder queries were adjusted; general application-level collation behavior is outside this migration audit.
- The changes modify historical migrations for fresh installations. A PostgreSQL database that already recorded these migrations will not reapply them automatically.
- A full rollback of every Core migration was not run. Rollback testing covered the 16 migrations described above on PostgreSQL.
- Fresh migrations do not exercise every historical data backfill. Only selected backfills were tested with synthetic data.

## Coverage inventory

### `database/migrations/`

- `0001_01_01_000000_create_users_table.php` — no change
- `0001_01_01_000001_create_cache_table.php` — no change
- `0001_01_01_000002_create_jobs_table.php` — no change
- `2026_05_31_210800_create_customers_table.php` — no change
- `2026_05_31_210810_create_vehicles_table.php` — no change
- `2026_05_31_210820_create_repair_orders_table.php` — no change
- `2026_05_31_211500_create_repair_order_concerns_table.php` — no change
- `2026_05_31_211510_create_repair_order_lines_table.php` — no change
- `2026_06_01_033404_create_permission_tables.php` — no change
- `2026_06_01_073000_create_shop_settings_table.php` — no change
- `2026_06_01_073800_prefill_shop_settings_disclaimers.php` — no change
- `2026_06_01_180000_create_estimate_documents_table.php` — no change
- `2026_06_01_210100_add_canonical_vehicle_identity_to_vehicles_table.php` — no change
- `2026_06_01_211400_add_tax_label_to_shop_settings_table.php` — no change
- `2026_06_02_040000_create_operational_events_table.php` — no change
- `2026_06_02_110000_add_logo_path_to_shop_settings_table.php` — no change
- `2026_06_02_120000_make_estimate_documents_living_per_repair_order.php` — no change
- `2026_06_02_140000_add_procurement_state_to_repair_order_lines_table.php` — no change
- `2026_06_02_160000_create_encounters_table.php` — no change
- `2026_06_02_170000_add_encounter_id_to_repair_orders_table.php` — no change
- `2026_06_02_171000_create_approval_events_table.php` — no change
- `2026_06_03_034600_add_payment_posture_to_repair_orders_table.php` — no change
- `2026_06_03_040000_add_sourcing_notes_to_repair_order_lines_table.php` — no change
- `2026_06_03_041500_add_technician_assignment_to_repair_orders_table.php` — no change
- `2026_06_03_043000_create_operational_communications_table.php` — no change
- `2026_06_03_120000_add_created_at_index_to_repair_orders_table.php` — no change
- `2026_06_03_120000_create_communication_events_table.php` — no change
- `2026_06_03_120000_sync_ark_operational_authorization.php` — no change
- `2026_06_03_130000_add_staff_manage_capability.php` — no change
- `2026_06_03_140000_add_communications_channels_to_shop_settings.php` — no change
- `2026_06_03_140000_add_is_active_to_users_table.php` — no change
- `2026_06_03_150000_add_account_setup_columns_to_users_table.php` — no change
- `2026_06_03_150000_add_legacy_arksms_import_columns.php` — no change
- `2026_06_03_150000_add_messenger_operational_fields.php` — no change
- `2026_06_03_150000_invalidate_estimate_pdfs_after_totals_label_removal.php` — no change
- `2026_06_03_160000_add_accent_theme_to_users_table.php` — no change
- `2026_06_03_160000_add_operational_dates_to_repair_orders_table.php` — no change
- `2026_06_03_170000_add_mileage_to_repair_orders_table.php` — no change
- `2026_06_03_170000_add_taxable_shop_fees_to_shop_settings_table.php` — no change
- `2026_06_03_180000_add_accent_color_to_users_table.php` — no change
- `2026_06_03_180000_add_printing_to_shop_settings_table.php` — no change
- `2026_06_03_200000_remove_yelp_integration.php` — no change
- `2026_06_04_120000_financial_core_authority.php` — no change
- `2026_06_04_120000_rename_repair_order_shop_number_column.php` — no change
- `2026_06_04_120001_allow_null_repair_order_shop_number_until_assigned.php` — no change
- `2026_06_04_150000_add_document_disclaimer_settings.php` — no change
- `2026_06_04_180000_encounter_advisor_intake_fields.php` — no change
- `2026_06_04_220000_default_repair_order_concern_disposition_to_draft.php` — no change
- `2026_06_05_010000_add_customer_address_and_referral_fields.php` — no change
- `2026_06_05_120000_add_private_notes_support.php` — no change
- `2026_06_05_140000_add_labor_authority_support.php` — no change
- `2026_06_05_160000_add_labor_override_reason_to_repair_order_lines.php` — no change
- `2026_06_05_200000_add_estimate_collaboration_support.php` — no change
- `2026_06_05_220000_add_concern_shop_fee_policy.php` — no change
- `2026_06_05_220000_add_technician_labor_cost_to_users.php` — no change
- `2026_06_05_230000_add_workday_hours_to_users.php` — no change
- `2026_06_05_230000_rename_concern_shop_fee_policy_to_billing_posture.php` — no change
- `2026_06_05_240000_add_is_master_admin_to_users.php` — no change
- `2026_06_05_240000_add_standing_discount_cents_to_repair_order_lines.php` — no change
- `2026_06_06_100000_add_default_visit_mode_to_shop_settings.php` — no change
- `2026_06_06_120000_default_accent_theme_to_ark2.php` — no change
- `2026_06_06_120000_retire_declined_disposition.php` — no change
- `2026_06_07_100000_migrate_repairpal_billing_class_to_warranty.php` — no change
- `2026_06_07_120000_add_customer_description_to_repair_order_lines_table.php` — no change
- `2026_06_07_120000_add_repair_order_work_groups.php` — no change
- `2026_06_07_120000_create_square_payment_gateway_tables.php` — no change
- `2026_06_07_120000_repair_invoice_pdf_paths_and_statuses.php` — no change
- `2026_06_07_140000_refresh_document_pdfs_for_identity_parity.php` — no change
- `2026_06_07_150000_refresh_pdfs_for_intent_group_bars.php` — no change
- `2026_06_08_100000_create_conversations_tables.php` — no change
- `2026_06_08_100000_split_warranty_billing_postures.php` — no change
- `2026_06_08_110000_widen_concern_billing_posture_column.php` — no change
- `2026_06_08_120000_add_labor_pay_basis_to_users.php` — no change
- `2026_06_08_120000_create_repair_order_status_catalog.php` — no change
- `2026_06_08_120000_replace_concern_priority_with_recommendation_intent.php` — no change
- `2026_06_09_100000_restore_billing_classes_and_decouple_referral.php` — no change
- `2026_06_09_120000_add_part_pull_flags_to_repair_order_lines_table.php` — no change
- `2026_06_09_120000_add_posted_at_to_repair_orders.php` — no change
- `2026_06_09_120000_add_ro_status_transition_active.php` — no change
- `2026_06_09_160000_add_portal_remote_sell_support.php` — no change
- `2026_06_10_100000_add_labor_category_allows_modifiers.php` — no change
- `2026_06_10_100000_create_call_sessions_table.php` — no change
- `2026_06_10_120000_add_lost_reason_to_repair_orders.php` — no change
- `2026_06_10_120000_add_telephony_shop_settings.php` — no change
- `2026_06_10_150000_create_customer_decision_schedules_table.php` — no change
- `2026_06_10_160000_create_appointments_table.php` — no change
- `2026_06_11_100000_add_conversation_message_attachments_and_reads.php` — changed for PostgreSQL
- `2026_06_11_100000_add_worked_at_to_call_sessions_table.php` — no change
- `2026_06_11_120000_create_approval_revocation_events_table.php` — no change
- `2026_06_11_120000_create_portal_short_links_table.php` — no change
- `2026_06_11_130000_add_shop_timezone_to_shop_settings_table.php` — no change
- `2026_06_12_100000_add_ownership_to_call_sessions_table.php` — no change
- `2026_06_12_100000_create_estimate_access_tokens_table.php` — no change
- `2026_06_12_120000_add_customer_sms_consent_and_delivery_fields.php` — no change
- `2026_06_12_120000_add_shop_overhead_state_to_shop_settings.php` — no change
- `2026_06_12_130000_add_shop_excellence_targets_to_shop_settings.php` — no change
- `2026_06_12_140000_create_portal_access_challenges.php` — no change
- `2026_06_12_200000_add_call_session_ai_analysis.php` — no change
- `2026_06_12_210000_add_openai_call_intelligence_settings.php` — no change
- `2026_06_13_100000_add_estimate_access_token_to_payment_gateway_attempts.php` — no change
- `2026_06_13_100000_create_telephony_endpoints_table.php` — no change
- `2026_06_13_120000_add_visit_posture_to_repair_orders_table.php` — no change
- `2026_06_14_100000_create_arkademy_content_registry_table.php` — no change
- `2026_06_14_100000_migrate_telephony_forward_to_ring_endpoints.php` — no change
- `2026_06_14_180000_add_bookstack_url_to_arkademy_content_registry_table.php` — no change
- `2026_06_14_200000_create_oidc_spike_tables.php` — no change
- `2026_06_15_100000_create_inspection_authority_tables.php` — no change
- `2026_06_15_100000_widen_call_session_phone_columns.php` — no change
- `2026_06_15_220000_widen_repair_order_line_description_for_notes.php` — no change
- `2026_06_16_100000_add_telephony_call_flow_to_shop_settings.php` — no change
- `2026_06_16_100001_add_ring_schedule_to_telephony_endpoints.php` — no change
- `2026_06_16_100002_add_call_media_fields_to_call_sessions.php` — no change
- `2026_06_16_100003_add_last_seen_at_to_users.php` — no change
- `2026_06_16_110000_add_phone_to_users_table.php` — no change
- `2026_06_17_100000_add_ring_delay_seconds_to_telephony_endpoints.php` — no change
- `2026_06_17_100001_add_shop_integration_credentials.php` — no change
- `2026_06_17_120000_add_partstech_postmark_integration_credentials.php` — no change
- `2026_06_17_120000_rename_ark_v2_product_slug_to_ark_sms.php` — no change
- `2026_06_17_140000_create_leads_table.php` — no change
- `2026_06_18_100000_add_coaching_follow_up_to_call_sessions.php` — no change
- `2026_06_18_100000_add_presence_timeout_minutes_to_telephony_endpoints.php` — no change
- `2026_06_18_100000_create_learn_progress_tables.php` — no change
- `2026_06_18_100000_create_public_surface_events_table.php` — no change
- `2026_06_18_110000_create_learn_training_snoozes_table.php` — no change
- `2026_06_18_110000_create_staff_coaching_logs_table.php` — no change
- `2026_06_18_120000_add_conversation_posture_columns.php` — no change
- `2026_06_18_120000_add_partstech_credentials_to_users_table.php` — no change
- `2026_06_18_120000_extend_learn_video_progress.php` — no change
- `2026_06_18_130000_add_article_version_to_learn_completions.php` — no change
- `2026_06_18_140000_add_learn_training_gate_enabled_to_shop_settings.php` — no change
- `2026_06_18_150000_add_yelp_zapier_webhook_secret_to_shop_settings.php` — no change
- `2026_06_18_210000_allow_advisor_ready_pickup_to_in_progress.php` — no change
- `2026_06_18_220000_promote_quality_check_default_status.php` — no change
- `2026_06_19_100000_add_public_surface_settings_to_shop_settings_table.php` — no change
- `2026_06_19_100000_consolidate_waiting_approval_and_custom_status_lanes.php` — no change
- `2026_06_19_100000_create_communication_reviews_table.php` — no change
- `2026_06_19_100000_migrate_legacy_yelp_referral_sources.php` — no change
- `2026_06_19_110000_add_context_to_public_surface_events.php` — no change
- `2026_06_19_120000_create_mobile_devices_table.php` — no change
- `2026_06_20_100000_add_display_theme_to_users_table.php` — no change
- `2026_06_20_100000_add_retreat_status_transitions.php` — no change
- `2026_06_20_100000_create_advisor_work_items_tables.php` — no change
- `2026_06_20_120000_add_lead_ingress_observation_fields.php` — no change
- `2026_06_20_120000_create_advisor_nudge_responses_table.php` — no change
- `2026_06_20_120000_create_today_recommendation_snoozes_table.php` — no change
- `2026_06_21_100000_add_appointments_enabled_to_shop_settings.php` — no change
- `2026_06_22_100000_create_learn_article_media_table.php` — no change
- `2026_06_22_100000_hash_estimate_access_tokens.php` — changed for PostgreSQL
- `2026_06_22_120000_add_default_deposit_settings_to_shop_settings.php` — no change
- `2026_06_24_100000_add_contact_preference_to_leads_table.php` — no change
- `2026_06_24_100000_add_production_status_to_repair_order_concerns.php` — no change
- `2026_06_24_100000_create_rte_labor_guide_tables.php` — no change
- `2026_06_24_110000_add_contact_preference_to_customers_table.php` — no change
- `2026_06_24_120000_refresh_recommendation_intent_vocabulary.php` — no change
- `2026_06_24_171054_create_personal_access_tokens_table.php` — no change
- `2026_06_24_180000_add_part_line_metadata_to_repair_order_lines.php` — no change
- `2026_06_25_100000_add_rte_lab_vehicle_segment_index.php` — changed for PostgreSQL
- `2026_06_25_100000_add_scope_entry_kind_to_repair_order_concerns.php` — no change
- `2026_06_25_100000_create_inspection_template_tables.php` — no change
- `2026_06_25_100002_ensure_inspection_template_schema.php` — no change
- `2026_06_25_110000_create_scope_entry_concept_authority.php` — changed for PostgreSQL
- `2026_06_25_120000_add_audience_to_scope_entry_concept_observations.php` — no change
- `2026_06_25_120000_add_fcm_token_to_mobile_devices_table.php` — no change
- `2026_06_26_100000_create_conversation_sms_intelligence_slices_table.php` — no change
- `2026_06_26_100000_ensure_full_status_transition_matrix.php` — no change
- `2026_06_26_100001_add_sms_slices_to_communication_reviews.php` — no change
- `2026_06_26_120000_rename_draft_status_label.php` — no change
- `2026_06_26_140000_create_workstations_table.php` — no change
- `2026_06_26_140002_add_operator_pin_hash_to_users.php` — no change
- `2026_06_26_140003_create_workstation_browser_bindings_table.php` — no change
- `2026_06_27_100000_create_operational_commitments_table.php` — no change
- `2026_06_27_100000_create_telephony_extensions_table.php` — no change
- `2026_06_27_110000_add_asterisk_voice_to_shop_settings.php` — no change
- `2026_06_27_120000_add_mobile_push_to_shop_settings.php` — no change
- `2026_06_27_120000_add_telephony_provider_to_shop_settings.php` — no change
- `2026_06_27_120000_add_workstation_idle_lock_minutes_to_shop_settings.php` — no change
- `2026_06_27_120000_create_growth_foundation_tables.php` — no change
- `2026_06_27_130000_set_workstation_idle_lock_default_five_minutes.php` — no change
- `2026_06_27_140000_growth_session_attribution.php` — no change
- `2026_06_27_150000_add_known_operator_user_ids_to_workstation_browser_bindings.php` — no change
- `2026_06_27_180000_create_operational_observation_stream_table.php` — no change
- `2026_06_27_180000_create_recommendation_resolutions_table.php` — no change
- `2026_06_28_100000_add_identity_confidence_to_growth_sessions.php` — no change
- `2026_06_28_100000_add_mobile_voice_telephony_settings.php` — no change
- `2026_06_28_100000_create_internal_channels_tables.php` — no change
- `2026_06_28_120000_add_mobile_device_id_to_telephony_extensions.php` — no change
- `2026_06_28_120000_create_inspection_access_tokens_table.php` — no change
- `2026_06_29_100000_create_session_events_table.php` — no change
- `2026_06_29_120000_add_growth_content_to_sessions.php` — no change
- `2026_06_29_180000_add_call_session_media_capture_to_call_sessions.php` — no change
- `2026_06_30_100000_create_communication_devices_table.php` — no change
- `2026_06_30_100000_growth_opportunity_queue_and_search_snapshots.php` — no change
- `2026_06_30_105000_add_workstation_fields_to_communication_devices.php` — no change
- `2026_06_30_110000_add_communication_device_runtime_columns.php` — no change
- `2026_06_30_120000_growth_opportunity_acceptance_and_content_draft.php` — no change
- `2026_07_01_100000_create_communication_device_models_table.php` — no change
- `2026_07_01_100000_growth_maintenance_sync_tasks.php` — no change
- `2026_07_01_100001_create_endpoint_configuration_projections_table.php` — no change
- `2026_07_01_100002_add_endpoint_identity_fields_to_communication_devices.php` — no change
- `2026_07_01_100003_add_workstation_fields_to_telephony_extensions.php` — no change
- `2026_07_04_100000_create_events_tables.php` — no change
- `2026_07_04_120000_enhance_events_kiosk_phase2.php` — no change
- `2026_07_04_140000_add_kiosk_access_token_to_events.php` — no change
- `2026_07_04_160000_add_kiosk_last_heartbeat_at_to_events.php` — no change
- `2026_07_04_170000_add_live_mode_to_events.php` — no change
- `2026_07_05_100000_migrate_telephony_to_twilio_native.php` — no change
- `2026_07_06_010000_rename_front_desk_telephony_endpoints.php` — no change
- `2026_07_06_020000_sync_front_desk_phone_display_labels.php` — no change
- `2026_07_06_030000_reconcile_lnp_front_desk_phone_inventory.php` — no change
- `2026_07_06_100000_growth_location_metrics.php` — no change
- `2026_07_06_120000_add_growth_integrations_to_shop_settings.php` — no change
- `2026_07_06_120000_create_growth_generated_common_problems_table.php` — no change
- `2026_07_07_100000_add_review_request_to_repair_orders.php` — no change
- `2026_07_13_100000_add_scheduling_workspace_foundations.php` — no change
- `2026_07_13_110000_add_operational_profile_to_shop_settings.php` — no change
- `2026_07_13_180000_create_dealer_quotes_tables.php` — no change
- `2026_07_13_183000_create_phone_sms_capabilities_table.php` — no change
- `2026_07_13_223000_add_appointment_slot_minutes_to_shop_settings.php` — no change
- `2026_07_13_231500_add_appointment_sms_fields_to_appointments.php` — no change
- `2026_07_15_190000_add_message_actions_to_shop_settings.php` — no change
- `2026_07_15_220000_add_collection_disposition_to_repair_orders.php` — no change
- `2026_07_16_180000_add_messenger_page_routing_columns.php` — no change
- `2026_07_17_212000_deactivate_non_canonical_ro_status_transitions.php` — no change
- `2026_07_19_140000_create_platform_cluster_authority_tables.php` — no change
- `2026_07_19_141000_add_cluster_assignment_authority.php` — no change
- `2026_07_19_142000_create_platform_provisioning_requests_table.php` — no change
- `2026_07_19_143000_add_completed_steps_to_platform_provisioning_requests.php` — no change
- `2026_07_20_020000_add_cloud_funnel_draft_to_users_table.php` — no change
- `2026_07_20_030000_add_owner_identity_to_platform_shops_table.php` — no change
- `2026_07_20_191200_create_estimate_pricing_labor_policy_tables.php` — no change
- `2026_07_20_194500_add_change_reason_to_labor_policies.php` — no change
- `2026_07_20_195500_add_labor_rate_override_audit_to_repair_order_lines.php` — no change
- `2026_07_20_202000_create_operations_catalog.php` — no change
- `2026_07_20_204500_remove_pricing_metadata_from_operations.php` — no change
- `2026_07_20_220000_add_visit_reason_to_repair_orders.php` — no change
- `2026_07_21_000100_create_scheduled_outbound_messages_table.php` — no change
- `2026_07_21_202340_add_amount_cents_to_customer_document_access_tokens.php` — no change
- `2026_07_22_200000_add_soft_capacity_scheduling_settings.php` — no change
- `2026_07_23_200000_add_shop_memory_to_shop_settings.php` — no change
- `2026_07_23_200100_create_shop_memory_suggestion_events_table.php` — no change
- `2026_07_23_220000_migrate_concern_advisor_notes_to_private_note_lines.php` — no change
- `2026_07_24_173500_add_appointment_request_availability.php` — no change
- `2026_07_24_180000_lowercase_customer_emails.php` — no change
- `2026_07_25_100000_clear_legacy_scheduling_hours_to_inherit_business_hours.php` — no change
- `2026_07_27_120000_add_technician_compensation_rates_to_users.php` — no change
- `2026_07_27_140000_create_technician_flag_recognitions_tables.php` — no change
- `2026_07_27_141000_create_technician_compensation_agreements_table.php` — no change
- `2026_07_27_160000_create_technician_compensable_time_entries_table.php` — no change
- `2026_07_27_220000_create_technician_time_sessions_tables.php` — changed for PostgreSQL
- `2026_07_27_220100_add_source_to_technician_compensable_time_entries.php` — no change
- `2026_07_27_230000_inspection_templates_v1_slots_and_assignment.php` — changed for PostgreSQL
- `2026_07_28_170000_create_community_giveaways_tables.php` — no change
- `2026_07_28_180000_add_time_clock_lunch_and_auto_day.php` — no change
- `2026_07_28_233500_relocate_community_giveaway_assets_off_route_path.php` — no change
- `2026_07_29_042122_add_arrived_at_to_appointments_table.php` — no change
- `2026_07_31_180000_corner_inspection_v1_builder_meta.php` — no change
- `2026_07_31_210000_inspection_item_walk_section_snapshot.php` — no change
- `2026_07_31_220000_standard_tire_brake_disallow_na.php` — no change
- `2026_08_01_120000_create_maintenance_service_authority_tables.php` — no change
- `2026_08_01_180000_create_evidence_authority_tables.php` — no change
- `2026_08_01_190000_create_repair_order_portal_accesses_table.php` — no change
- `2026_08_01_200000_widen_repair_order_concern_summary.php` — no change
- `2026_08_02_183000_inspection_template_correction_preserves_history.php` — no change
- `2026_08_02_210000_create_phone_verifications_table.php` — no change
- `2026_08_02_220000_create_email_verifications_table.php` — no change
- `2026_08_03_160000_add_invoice_presentation_and_revisions_to_estimate_documents.php` — no change
- `2026_08_03_210000_add_repair_action_ownership.php` — no change
- `2026_08_03_220000_fix_repair_action_ownership_event_constraints.php` — no change
- `2026_08_04_010000_add_repair_action_status_and_latest_update.php` — no change
- `2026_08_05_190000_create_work_authorizations_table.php` — no change
- `2026_08_07_200000_set_google_business_profile_review_url.php` — no change
- `2026_08_08_100000_add_note_audience_flags_to_repair_order_lines.php` — no change
- `2026_08_08_110000_create_documents_authority_tables.php` — no change
- `2026_08_15_200000_add_customer_to_scheduled_outbound_messages.php` — no change
- `2026_08_16_100000_add_voice_ready_at_to_mobile_devices.php` — no change
- `2026_08_20_200000_create_work_templates_tables.php` — no change
- `2026_08_22_040000_add_schedule_board_view_to_users_table.php` — no change
- `2026_08_22_180000_create_station_device_tokens_table.php` — no change
- `2026_08_23_010000_add_recommendation_intent_to_work_templates.php` — no change
- `2026_08_23_040000_drop_open_house_events_tables.php` — no change
- `2026_08_23_110000_drop_community_giveaways_tables.php` — no change
- `2026_08_23_150000_add_appointment_kind_and_no_show_at.php` — no change
- `2026_08_24_180000_station_glass_tasks_and_config.php` — no change
- `2026_08_25_190000_create_estimate_companion_patterns_table.php` — no change
- `2026_08_30_064351_default_users_display_theme_to_light.php` — no change
- `2026_08_30_160000_add_ark_mail_settings.php` — no change
- `2026_08_30_170000_drop_byo_postmark_credentials.php` — no change
- `2026_08_30_200000_add_ark_cloud_connection_to_shop_settings.php` — no change
- `2026_08_30_230000_restore_byo_postmark_and_email_provider.php` — no change
- `2026_08_30_235000_remove_byo_postmark_product_surface.php` — no change
- `2026_08_31_000000_drop_messenger_page_access_token_from_shop_settings.php` — no change
- `2026_08_31_120000_remove_twilio_turnkey_credentials_from_shop_settings.php` — no change
- `2026_08_31_130000_remove_openai_turnkey_credentials_from_shop_settings.php` — no change
- `2026_08_31_140000_remove_partstech_turnkey_credentials.php` — no change
- `2026_09_03_120000_create_staff_recovery_challenges_table.php` — no change
- `2026_09_03_160000_create_offline_recovery_challenges_table.php` — no change
- `2026_09_04_120000_add_public_id_to_repair_orders.php` — no change
- `2026_09_04_180000_add_google_reviews_url_to_shop_settings.php` — no change
- `2026_09_05_120000_add_platform_connection_columns_to_shop_settings.php` — no change
- `2026_09_05_130000_add_customer_description_source_to_repair_order_lines.php` — no change
- `2026_09_05_160000_add_customer_part_presentation_policy_to_shop_settings.php` — no change
- `2026_09_05_200000_make_appointments_customer_optional_with_contact_snapshots.php` — no change
- `2026_09_05_220000_create_payment_capture_attempts_table.php` — no change
- `2026_09_10_120000_add_public_id_to_payment_gateway_attempts.php` — no change
- `2026_09_10_140000_create_recommendation_tables.php` — no change
- `2026_09_11_100000_create_job_board_lanes_table.php` — no change
- `2026_09_17_100000_add_estimate_toolbar_defaults_to_users_table.php` — no change
- `2026_09_17_110000_add_repairlink_to_shop_settings.php` — no change
- `2026_09_17_120000_add_parts_catalog_links.php` — no change
- `2026_09_17_130000_add_parts_catalog_button_colors.php` — no change
- `2026_09_17_140000_add_repair_order_purpose_to_portal_short_links.php` — no change
- `2026_09_18_040000_add_conversation_follow_up_due_at.php` — no change
- `2026_09_18_120000_add_quick_reply_templates_to_shop_settings.php` — no change
- `2026_09_18_130000_add_key_tag_mileage_requirement_to_shop_settings.php` — no change
- `2026_09_18_130000_seed_quick_reply_templates.php` — no change
- `2026_09_18_140000_add_default_note_audience_to_shop_settings.php` — changed for PostgreSQL
- `2026_09_18_150000_create_platform_website_draft_tables.php` — no change
- `2026_09_18_210000_enforce_website_publication_integrity.php` — no change
- `2026_09_22_161800_create_authorization_integrity_tables.php` — no change
- `2026_09_22_173500_restrict_authorization_record_deletion.php` — no change
- `2026_09_22_210000_drop_estimate_companion_patterns_table.php` — no change
- `2026_09_24_120000_create_financial_submission_intents_table.php` — no change
- `2026_09_24_180000_add_operating_scoreboard_capabilities.php` — no change
- `2026_09_26_130000_add_manual_payment_methods_to_shop_settings.php` — no change
- `2026_09_26_140000_add_paid_on_to_payment_capture_attempts.php` — no change
- `2026_09_28_150000_add_hosted_call_outcome_to_call_sessions.php` — no change
- `2026_10_19_231500_split_recommendation_priority_from_work_type.php` — no change
- `2026_10_22_100000_add_payment_reader_names_to_shop_settings.php` — no change
- `2026_10_31_120000_add_approved_lines_to_approved_work_scopes.php` — no change
- `2026_10_31_200000_add_legacy_approved_amounts_to_repair_order_lines.php` — no change
- `2026_11_04_120000_index_conversation_messages_by_direction_channel_time.php` — no change
- `2026_11_04_150000_create_online_booking_tables.php` — no change
- `2026_11_05_090000_add_selections_to_appointment_requests.php` — no change
- `2026_11_05_100000_add_parts_cart_source_to_repair_order_lines.php` — no change
- `2026_11_07_100000_add_default_billing_posture_to_repair_orders.php` — no change
- `2026_11_07_110000_add_shop_fee_rules_to_repair_orders.php` — no change
- `2026_11_10_010000_mark_standard_labor_policies.php` — no change
- `2026_11_10_120000_add_labor_pricing_profile_and_billing_minimums.php` — no change
- `2026_11_10_180000_labor_matrix_profile_v2_and_programming_split.php` — changed for PostgreSQL
- `2026_11_10_210000_shop_fee_flat_mode_and_profile.php` — no change
- `2026_11_10_220000_commercial_pricing_profile_on_repair_orders.php` — no change
- `2026_11_10_230000_tax_profile_on_repair_orders.php` — no change
- `2026_11_12_160000_tax_profiles_catalog_on_shop_settings.php` — no change
- `2026_11_12_200000_shop_fee_applies_to_on_shop_settings.php` — no change
- `2026_11_13_010000_add_estimate_waiting_approval_to_in_progress_transitions.php` — no change
- `2026_11_13_040000_labor_rounding_matrix_and_explicit_rates.php` — no change
- `2026_11_14_120000_add_on_site_visit_posture_to_repair_orders.php` — no change
- `2026_11_15_100000_add_billing_inheritance_and_customer_class_key.php` — changed for PostgreSQL
- `2026_11_19_100000_add_billing_class_warranty_and_defaults.php` — no change
- `2026_11_20_040000_add_accounts_receivable_fields_to_estimate_documents.php` — no change
- `2026_11_20_050000_create_customer_payment_receipts_table.php` — no change
- `2026_11_20_060000_add_ar_allocation_plan_to_payment_capture_attempts.php` — no change
- `2026_11_20_070000_add_ar_capture_reconciliation_fields.php` — no change
- `2026_11_20_080000_add_refund_pending_cents_to_customer_payment_receipts.php` — no change
- `2026_11_20_090000_add_refund_confirmation_audit_to_customer_payment_receipts.php` — no change
- `2026_11_20_100000_add_document_typography_to_shop_settings.php` — no change
- `2026_11_24_230000_inspection_lifecycle_policy.php` — no change
- `2026_11_25_060000_add_business_hours_to_shop_settings.php` — no change
- `2026_11_25_160000_add_job_board_view_to_users_table.php` — no change
- `2026_11_26_180000_assign_building_estimate_light_status_color.php` — no change
- `2026_11_27_120000_add_installation_mail_to_shop_settings.php` — no change
- `2026_11_27_120100_create_installation_mail_audit_events_table.php` — no change
- `2026_11_27_130000_add_installation_mail_mode_to_shop_settings.php` — no change
- `2026_11_29_100000_extend_advisor_follow_ups_for_conversation_collaboration.php` — no change
- `2026_11_29_100100_create_conversation_collaboration_events_table.php` — no change
- `2026_11_29_100150_backfill_advisor_follow_up_status.php` — no change
- `2026_11_29_100200_create_conversation_note_mentions_table.php` — no change
- `2026_11_29_100300_create_staff_notifications_table.php` — no change
- `2026_11_29_100400_create_conversation_collaborators_table.php` — no change
- `2026_11_30_010000_add_conversation_inbox_organization.php` — no change
- `2026_11_30_140000_add_conversation_message_deletion.php` — no change
- `2026_12_01_020000_create_ark_role_permission_denies_table.php` — no change
- `2026_12_02_100000_add_customer_id_to_conversations.php` — no change
- `2026_12_02_140000_create_directory_and_workspace_tables.php` — no change
- `2026_12_02_150000_create_repair_order_contact_overrides_table.php` — no change
- `2026_12_03_180000_add_customer_identity_type_to_customers_table.php` — no change
- `2026_12_04_120000_add_google_listing_fields_to_shop_settings.php` — no change
- `2026_12_08_100000_add_conversation_canonical_authority.php` — no change
- `2026_12_08_110000_add_conversation_binding_active_slot.php` — no change
- `2026_12_09_180000_add_call_session_activity_lookup_indexes.php` — no change
- `2026_12_10_120000_add_messenger_page_id_to_customers.php` — no change
- `2026_12_12_120000_add_payment_billing_country_to_shop_settings.php` — no change
- `2026_12_13_100000_tax_jurisdictions_and_financial_treatment.php` — no change
- `2026_12_14_120000_create_vendors_and_line_vendor_id.php` — no change
- `2026_12_15_000100_add_line_pricing_readiness_to_repair_order_lines.php` — no change
- `2026_12_16_210000_canned_jobs_phase_1a_authorization.php` — no change
- `2026_12_16_220000_canned_jobs_phase_1a_review_tokens.php` — no change
- `2026_12_16_230000_canned_jobs_phase_1b_categories.php` — no change
- `2026_12_16_240000_create_estimate_presentation_revisions.php` — no change
- `2026_12_17_010000_canned_jobs_phase_1b_category_recovery.php` — no change
- `2026_12_19_200000_add_installation_imap_to_shop_settings.php` — no change
- `2026_12_21_020000_add_parts_pricing_draft_and_line_provenance.php` — no change
- `2026_12_22_180000_add_parts_category_pricing_policies.php` — no change
- `deferred/2026_09_05_140000_drop_website_growth_schema_from_core.php` — no change

### `database/seeders/`

- `AdminUserSeeder.php` — no change
- `ArkAuthorizationSeeder.php` — no change
- `BulkOperationalDemoSeeder.php` — no change
- `CloudScreenshotStageSeeder.php` — changed for PostgreSQL
- `ClusterSeeder.php` — no change
- `CommunicationDeviceModelSeeder.php` — no change
- `Concerns/AssignsRepairOrderShopNumber.php` — no change
- `DatabaseSeeder.php` — no change
- `DemoCommunicationsSeeder.php` — no change
- `DemoEncounterSeeder.php` — no change
- `DemoHistoricalWorkRecallSeeder.php` — no change
- `DemoReportingSeeder.php` — no change
- `DemoScheduleSeeder.php` — no change
- `DemoWorkTemplatesSeeder.php` — no change
- `DemoWorkflowSeeder.php` — no change
- `InternalChannelSeeder.php` — no change
- `LivingDemoSeeder.php` — changed for PostgreSQL
- `RepairOrderStatusCatalogSeeder.php` — no change
- `ShopSettingsSeeder.php` — no change
- `TelephonyEndpointSeeder.php` — no change
- `TestCustomerSeeder.php` — no change

