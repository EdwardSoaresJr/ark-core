<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('shop_settings', 'deposit_parts_percent')) {
                $table->unsignedTinyInteger('deposit_parts_percent')->nullable()->after('deposit_percent');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_labor_percent')) {
                $table->unsignedTinyInteger('deposit_labor_percent')->nullable()->after('deposit_parts_percent');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_include_tax_and_fees')) {
                $table->boolean('deposit_include_tax_and_fees')->default(false)->after('deposit_labor_percent');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_min_approved_parts_cents')) {
                $table->unsignedInteger('deposit_min_approved_parts_cents')->nullable()->after('deposit_include_tax_and_fees');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_min_approved_repair_cents')) {
                $table->unsignedInteger('deposit_min_approved_repair_cents')->nullable()->after('deposit_min_approved_parts_cents');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_min_amount_cents')) {
                $table->unsignedInteger('deposit_min_amount_cents')->nullable()->after('deposit_min_approved_repair_cents');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_max_amount_cents')) {
                $table->unsignedInteger('deposit_max_amount_cents')->nullable()->after('deposit_min_amount_cents');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_excluded_billing_class_keys')) {
                $table->json('deposit_excluded_billing_class_keys')->nullable()->after('deposit_max_amount_cents');
            }
            if (! Schema::hasColumn('shop_settings', 'deposit_voluntary_advances_enabled')) {
                $table->boolean('deposit_voluntary_advances_enabled')->default(true)->after('deposit_excluded_billing_class_keys');
            }
        });

        Schema::table('repair_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('repair_orders', 'deposit_parts_percent')) {
                $table->unsignedTinyInteger('deposit_parts_percent')->nullable()->after('requested_deposit_cents');
            }
            if (! Schema::hasColumn('repair_orders', 'deposit_labor_percent')) {
                $table->unsignedTinyInteger('deposit_labor_percent')->nullable()->after('deposit_parts_percent');
            }
            if (! Schema::hasColumn('repair_orders', 'deposit_amount_kind')) {
                $table->string('deposit_amount_kind', 16)->nullable()->after('deposit_labor_percent');
            }
            if (! Schema::hasColumn('repair_orders', 'deposit_fixed_cents')) {
                $table->unsignedInteger('deposit_fixed_cents')->nullable()->after('deposit_amount_kind');
            }
            if (! Schema::hasColumn('repair_orders', 'required_deposit_snapshot_cents')) {
                $table->unsignedInteger('required_deposit_snapshot_cents')->nullable()->after('deposit_fixed_cents');
            }
            if (! Schema::hasColumn('repair_orders', 'required_deposit_snapshot_approved_cents')) {
                $table->unsignedInteger('required_deposit_snapshot_approved_cents')->nullable()->after('required_deposit_snapshot_cents');
            }
        });

        if (Schema::hasColumn('shop_settings', 'deposit_policy_mode')) {
            foreach (DB::table('shop_settings')->select([
                'id',
                'deposit_policy_mode',
                'deposit_amount_kind',
                'deposit_percent',
            ])->get() as $row) {
                $mode = (string) ($row->deposit_policy_mode ?? '');
                $kind = (string) ($row->deposit_amount_kind ?? 'full');
                $percent = max(0, min(100, (int) ($row->deposit_percent ?? 0)));

                $parts = null;
                $labor = null;
                $includeTaxAndFees = false;

                if ($mode === 'automatic_parts') {
                    $parts = $kind === 'percent' ? $percent : 100;
                    $labor = 0;
                } elseif ($mode === 'automatic_total') {
                    $parts = $kind === 'percent' ? $percent : 100;
                    $labor = $kind === 'percent' ? $percent : 100;
                    $includeTaxAndFees = true;
                }

                if ($parts === null) {
                    continue;
                }

                DB::table('shop_settings')->where('id', $row->id)->update([
                    'deposit_parts_percent' => $parts,
                    'deposit_labor_percent' => $labor,
                    'deposit_include_tax_and_fees' => $includeTaxAndFees,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('repair_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'deposit_parts_percent',
                'deposit_labor_percent',
                'deposit_amount_kind',
                'deposit_fixed_cents',
                'required_deposit_snapshot_cents',
                'required_deposit_snapshot_approved_cents',
            ]);
        });

        Schema::table('shop_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'deposit_parts_percent',
                'deposit_labor_percent',
                'deposit_include_tax_and_fees',
                'deposit_min_approved_parts_cents',
                'deposit_min_approved_repair_cents',
                'deposit_min_amount_cents',
                'deposit_max_amount_cents',
                'deposit_excluded_billing_class_keys',
                'deposit_voluntary_advances_enabled',
            ]);
        });
    }
};
