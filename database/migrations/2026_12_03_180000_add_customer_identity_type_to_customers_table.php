<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive customer identity: Individual vs Business.
 * Does not convert existing rows. Billing class remains independent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('identity_type', 16)->default('individual')->after('last_name');
            $table->string('business_name')->nullable()->after('identity_type');
            $table->index('business_name', 'customers_business_name_idx');
            $table->index('identity_type', 'customers_identity_type_idx');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex('customers_business_name_idx');
            $table->dropIndex('customers_identity_type_idx');
            $table->dropColumn(['identity_type', 'business_name']);
        });
    }
};
