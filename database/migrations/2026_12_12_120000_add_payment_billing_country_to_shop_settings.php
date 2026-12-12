<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shop_settings') || Schema::hasColumn('shop_settings', 'payment_billing_country')) {
            return;
        }

        Schema::table('shop_settings', function (Blueprint $table) {
            $table->string('payment_billing_country', 2)->default('US');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('shop_settings') || ! Schema::hasColumn('shop_settings', 'payment_billing_country')) {
            return;
        }

        Schema::table('shop_settings', function (Blueprint $table) {
            $table->dropColumn('payment_billing_country');
        });
    }
};
