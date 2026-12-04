<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional Google Business Profile listing references for maps and directions.
 * No paid Places API dependency — shops store a Place ID and/or a public Maps URL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('shop_settings')) {
            return;
        }

        Schema::table('shop_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('shop_settings', 'google_place_id')) {
                $table->string('google_place_id', 255)->nullable()->after('google_reviews_url');
            }
            if (! Schema::hasColumn('shop_settings', 'google_maps_url')) {
                $table->string('google_maps_url', 2048)->nullable()->after('google_place_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('shop_settings')) {
            return;
        }

        Schema::table('shop_settings', function (Blueprint $table): void {
            if (Schema::hasColumn('shop_settings', 'google_maps_url')) {
                $table->dropColumn('google_maps_url');
            }
            if (Schema::hasColumn('shop_settings', 'google_place_id')) {
                $table->dropColumn('google_place_id');
            }
        });
    }
};
