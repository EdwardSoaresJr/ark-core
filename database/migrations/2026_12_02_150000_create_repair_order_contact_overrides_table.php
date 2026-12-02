<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-repair-order recipient overrides (Core #337).
 *
 * Routing only: names who a message of one purpose should be addressed to on ONE repair order. It never changes
 * the customer or vehicle defaults, never grants portal access, never records approval authority, and never
 * moves financial liability. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repair_order_contact_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
            $table->string('purpose', 40);
            $table->foreignId('person_id')->nullable()->constrained('directory_people')->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('directory_organizations')->nullOnDelete();
            $table->foreignId('endpoint_id')->nullable()->constrained('directory_endpoints')->nullOnDelete();
            $table->foreignId('set_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['repair_order_id', 'purpose'], 'ro_contact_override_purpose_unique');
            $table->index(['person_id'], 'ro_contact_override_person_idx');
            $table->index(['organization_id'], 'ro_contact_override_org_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repair_order_contact_overrides');
    }
};
