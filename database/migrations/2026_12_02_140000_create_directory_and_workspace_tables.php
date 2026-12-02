<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unified contacts/organizations, RO participants, customer contact roles,
 * and scoped notes for the repair-order workspace (Core #337).
 *
 * Additive only. Customers remain the billing/portal identity; directory
 * people and organizations may optionally link to a customer without replacing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('directory_organizations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('kind', 40)->default('general');
            $table->string('website', 255)->nullable();
            $table->string('account_reference', 120)->nullable();
            $table->json('tags')->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('linked_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('merged_into_id')->nullable()->constrained('directory_organizations')->nullOnDelete();
            $table->timestamps();

            $table->index(['name'], 'dir_org_name_idx');
            $table->index(['kind', 'archived_at'], 'dir_org_kind_archived_idx');
            $table->index(['linked_customer_id'], 'dir_org_linked_customer_idx');
        });

        Schema::create('directory_people', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->default('');
            $table->string('display_name')->nullable();
            $table->json('tags')->nullable();
            $table->text('internal_notes')->nullable();
            $table->foreignId('linked_customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('merged_into_id')->nullable()->constrained('directory_people')->nullOnDelete();
            $table->timestamps();

            $table->index(['last_name', 'first_name'], 'dir_people_name_idx');
            $table->index(['display_name'], 'dir_people_display_idx');
            $table->index(['linked_customer_id'], 'dir_people_linked_customer_idx');
            $table->index(['archived_at'], 'dir_people_archived_idx');
        });

        Schema::create('directory_endpoints', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 40);
            $table->unsignedBigInteger('owner_id');
            $table->string('channel', 20);
            $table->string('label', 40)->nullable();
            $table->string('value', 255);
            $table->string('normalized_value', 255)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['owner_type', 'owner_id'], 'dir_endpoint_owner_idx');
            $table->index(['channel', 'normalized_value'], 'dir_endpoint_channel_norm_idx');
            $table->index(['normalized_value'], 'dir_endpoint_norm_idx');
        });

        Schema::create('directory_organization_memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('directory_organizations')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('directory_people')->cascadeOnDelete();
            $table->string('title', 120)->nullable();
            $table->boolean('is_primary_representative')->default(false);
            $table->timestamps();

            $table->unique(['organization_id', 'person_id'], 'dir_org_member_unique');
        });

        Schema::create('customer_contact_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->cascadeOnDelete();
            $table->foreignId('person_id')->constrained('directory_people')->cascadeOnDelete();
            $table->string('role', 40);
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['customer_id', 'person_id', 'role', 'vehicle_id'], 'cust_contact_role_unique');
            $table->index(['customer_id', 'role'], 'cust_contact_customer_role_idx');
            $table->index(['vehicle_id', 'role'], 'cust_contact_vehicle_role_idx');
        });

        Schema::create('repair_order_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
            $table->string('role', 40);
            $table->foreignId('organization_id')->nullable()->constrained('directory_organizations')->nullOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('directory_people')->nullOnDelete();
            $table->string('claim_reference', 120)->nullable();
            $table->string('authorization_reference', 120)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['repair_order_id', 'role'], 'ro_participant_role_idx');
            $table->index(['organization_id'], 'ro_participant_org_idx');
            $table->index(['person_id'], 'ro_participant_person_idx');
        });

        Schema::create('scoped_notes', function (Blueprint $table) {
            $table->id();
            $table->string('scope_type', 40);
            $table->unsignedBigInteger('scope_id');
            $table->text('body');
            $table->string('visibility', 40)->default('internal');
            $table->boolean('pinned')->default(false);
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['scope_type', 'scope_id', 'archived_at'], 'scoped_notes_scope_idx');
            $table->index(['scope_type', 'scope_id', 'pinned'], 'scoped_notes_pinned_idx');
        });

        Schema::create('scoped_note_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scoped_note_id')->constrained('scoped_notes')->cascadeOnDelete();
            $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
            $table->text('snapshot_body')->nullable();
            $table->foreignId('linked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['scoped_note_id', 'repair_order_id'], 'scoped_note_ro_unique');
        });

        Schema::create('directory_merge_events', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->unsignedBigInteger('target_id');
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['subject_type', 'source_id'], 'dir_merge_source_idx');
            $table->index(['subject_type', 'target_id'], 'dir_merge_target_idx');
        });

        if (Schema::hasTable('repair_orders') && ! Schema::hasColumn('repair_orders', 'warranty_organization_id')) {
            Schema::table('repair_orders', function (Blueprint $table) {
                $table->foreignId('warranty_organization_id')->nullable()->after('warranty')->constrained('directory_organizations')->nullOnDelete();
                $table->string('warranty_claim_reference', 120)->nullable()->after('warranty_organization_id');
                $table->foreignId('warranty_adjuster_person_id')->nullable()->after('warranty_claim_reference')->constrained('directory_people')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('repair_orders') && Schema::hasColumn('repair_orders', 'warranty_organization_id')) {
            Schema::table('repair_orders', function (Blueprint $table) {
                $table->dropConstrainedForeignId('warranty_organization_id');
                $table->dropColumn('warranty_claim_reference');
                $table->dropConstrainedForeignId('warranty_adjuster_person_id');
            });
        }

        Schema::dropIfExists('directory_merge_events');
        Schema::dropIfExists('scoped_note_links');
        Schema::dropIfExists('scoped_notes');
        Schema::dropIfExists('repair_order_participants');
        Schema::dropIfExists('customer_contact_assignments');
        Schema::dropIfExists('directory_organization_memberships');
        Schema::dropIfExists('directory_endpoints');
        Schema::dropIfExists('directory_people');
        Schema::dropIfExists('directory_organizations');
    }
};
