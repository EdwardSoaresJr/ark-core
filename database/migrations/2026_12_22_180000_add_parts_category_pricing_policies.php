<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('shop_settings', 'parts_category_policies')) {
                $table->json('parts_category_policies')->nullable();
            }

            if (! Schema::hasColumn('shop_settings', 'parts_category_pricing_draft')) {
                $table->json('parts_category_pricing_draft')->nullable();
            }

            if (! Schema::hasColumn('shop_settings', 'parts_category_pricing_revisions')) {
                $table->json('parts_category_pricing_revisions')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('shop_settings', function (Blueprint $table): void {
            $columns = array_values(array_filter([
                Schema::hasColumn('shop_settings', 'parts_category_policies') ? 'parts_category_policies' : null,
                Schema::hasColumn('shop_settings', 'parts_category_pricing_draft') ? 'parts_category_pricing_draft' : null,
                Schema::hasColumn('shop_settings', 'parts_category_pricing_revisions') ? 'parts_category_pricing_revisions' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
