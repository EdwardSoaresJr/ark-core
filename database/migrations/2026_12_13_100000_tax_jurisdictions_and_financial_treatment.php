<?php

use App\Ark\Operations\EstimatePricing\ShopTaxCatalog;
use App\Ark\Operations\Settings\ShopSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shop_settings') && ! Schema::hasColumn('shop_settings', 'tax_jurisdictions')) {
            Schema::table('shop_settings', function (Blueprint $table): void {
                $table->json('tax_jurisdictions')->nullable()->after('tax_profiles');
            });
        }

        if (Schema::hasTable('repair_order_concerns') && ! Schema::hasColumn('repair_order_concerns', 'financial_treatment')) {
            Schema::table('repair_order_concerns', function (Blueprint $table): void {
                $table->json('financial_treatment')->nullable()->after('billing_posture');
            });
        }

        if (Schema::hasTable('repair_order_lines') && ! Schema::hasColumn('repair_order_lines', 'financial_treatment')) {
            Schema::table('repair_order_lines', function (Blueprint $table): void {
                $table->json('financial_treatment')->nullable()->after('standing_discount_cents');
            });
        }

        if (! Schema::hasTable('shop_settings') || ! Schema::hasColumn('shop_settings', 'tax_profiles')) {
            return;
        }

        ShopSettings::query()->orderBy('id')->each(function (ShopSettings $settings): void {
            $profiles = ShopTaxCatalog::profilesFromShopSettings($settings);
            $jurisdictions = ShopTaxCatalog::jurisdictionsHarvestedFromProfiles($profiles);

            $rewritten = [];
            foreach ($profiles as $profile) {
                $components = [];
                foreach ($profile['components'] ?? [] as $index => $component) {
                    if (! is_array($component)) {
                        continue;
                    }
                    $id = (string) ($component['id'] ?? '');
                    $components[] = [
                        ...$component,
                        'jurisdiction_id' => $id !== '' ? $id : null,
                        'sort_order' => (int) ($component['sort_order'] ?? $index + 1),
                    ];
                }
                $profile['components'] = $components;
                $rewritten[] = $profile;
            }

            $settings->forceFill([
                'tax_jurisdictions' => $jurisdictions === [] ? null : $jurisdictions,
                'tax_profiles' => $rewritten === [] ? $settings->tax_profiles : $rewritten,
            ])->saveQuietly();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('repair_order_lines') && Schema::hasColumn('repair_order_lines', 'financial_treatment')) {
            Schema::table('repair_order_lines', function (Blueprint $table): void {
                $table->dropColumn('financial_treatment');
            });
        }

        if (Schema::hasTable('repair_order_concerns') && Schema::hasColumn('repair_order_concerns', 'financial_treatment')) {
            Schema::table('repair_order_concerns', function (Blueprint $table): void {
                $table->dropColumn('financial_treatment');
            });
        }

        if (Schema::hasTable('shop_settings') && Schema::hasColumn('shop_settings', 'tax_jurisdictions')) {
            Schema::table('shop_settings', function (Blueprint $table): void {
                $table->dropColumn('tax_jurisdictions');
            });
        }
    }
};
