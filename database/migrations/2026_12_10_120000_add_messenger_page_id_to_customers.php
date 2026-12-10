<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messenger identity is Page ID + PSID. Keep messenger_psid for the PSID half and
 * store the Page on the customer so reconnect/different-page cannot inherit identities.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customers') || Schema::hasColumn('customers', 'messenger_page_id')) {
            return;
        }

        Schema::table('customers', function (Blueprint $table): void {
            $table->string('messenger_page_id', 64)->nullable()->after('messenger_psid');
            $table->index(['messenger_page_id', 'messenger_psid'], 'customers_messenger_page_psid_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('customers') || ! Schema::hasColumn('customers', 'messenger_page_id')) {
            return;
        }

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropIndex('customers_messenger_page_psid_idx');
            $table->dropColumn('messenger_page_id');
        });
    }
};
