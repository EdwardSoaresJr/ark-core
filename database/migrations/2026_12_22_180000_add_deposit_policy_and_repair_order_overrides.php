<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('shop_settings', 'deposit_policy_mode')) {
                $table->string('deposit_policy_mode', 32)->nullable()->after('default_deposit_diagnostic_labor_category_keys');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_amount_kind')) {
                $table->string('deposit_amount_kind', 16)->nullable()->after('deposit_policy_mode');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_percent')) {
                $table->unsignedTinyInteger('deposit_percent')->nullable()->after('deposit_amount_kind');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_fixed_cents')) {
                $table->unsignedInteger('deposit_fixed_cents')->nullable()->after('deposit_percent');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_required_before_scheduling')) {
                $table->boolean('deposit_required_before_scheduling')->default(false)->after('deposit_fixed_cents');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_required_before_ordering_parts')) {
                $table->boolean('deposit_required_before_ordering_parts')->default(false)->after('deposit_required_before_scheduling');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_required_before_starting_repairs')) {
                $table->boolean('deposit_required_before_starting_repairs')->default(false)->after('deposit_required_before_ordering_parts');
            }
        });

        Schema::table('repair_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('repair_orders', 'deposit_policy_override')) {
                $table->string('deposit_policy_override', 32)->nullable()->after('collection_disposition_reason');
            }
            if (! Schema::hasColumn('repair_orders', 'requested_deposit_cents')) {
                $table->unsignedInteger('requested_deposit_cents')->nullable()->after('deposit_policy_override');
            }
            if (! Schema::hasColumn('repair_orders', 'deposit_required_before_scheduling')) {
                $table->boolean('deposit_required_before_scheduling')->nullable()->after('requested_deposit_cents');
            }
            if (! Schema::hasColumn('repair_orders', 'deposit_required_before_ordering_parts')) {
                $table->boolean('deposit_required_before_ordering_parts')->nullable()->after('deposit_required_before_scheduling');
            }
            if (! Schema::hasColumn('repair_orders', 'deposit_required_before_starting_repairs')) {
                $table->boolean('deposit_required_before_starting_repairs')->nullable()->after('deposit_required_before_ordering_parts');
            }
        });
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'deposit_policy_override',
                'requested_deposit_cents',
                'deposit_required_before_scheduling',
                'deposit_required_before_ordering_parts',
                'deposit_required_before_starting_repairs',
            ]);
        });

        Schema::table('shop_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'deposit_policy_mode',
                'deposit_amount_kind',
                'deposit_percent',
                'deposit_fixed_cents',
                'deposit_required_before_scheduling',
                'deposit_required_before_ordering_parts',
                'deposit_required_before_starting_repairs',
            ]);
        });
    }
};
