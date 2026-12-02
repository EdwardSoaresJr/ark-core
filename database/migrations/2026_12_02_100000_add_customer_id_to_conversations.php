<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer-centric conversation identity (owner-authorized 2026-12-01).
 * Nullable customer_id stamps the owning customer when known; unresolved
 * inbound contact-keyed rows remain null until identity is established.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->index('customer_id', 'conv_customer_id_idx');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropIndex('conv_customer_id_idx');
            $table->dropConstrainedForeignId('customer_id');
        });
    }
};
