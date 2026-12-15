<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * I0 financial integrity — machine-checkable readiness on ordinary RO lines.
 * Legacy null bases remain grandfathered (not reclassified as intentional zero).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('repair_order_lines')) {
            return;
        }

        Schema::table('repair_order_lines', function (Blueprint $table): void {
            if (! Schema::hasColumn('repair_order_lines', 'acquisition_cost_basis')) {
                $table->string('acquisition_cost_basis', 32)->nullable()->after('part_cost_cents');
            }
            if (! Schema::hasColumn('repair_order_lines', 'selling_price_basis')) {
                $table->string('selling_price_basis', 32)->nullable()->after('unit_price_cents');
            }
            if (! Schema::hasColumn('repair_order_lines', 'fitment_status')) {
                $table->string('fitment_status', 32)->nullable()->after('part_number');
            }
            if (! Schema::hasColumn('repair_order_lines', 'unknown_cost_acknowledged_at')) {
                $table->timestamp('unknown_cost_acknowledged_at')->nullable()->after('acquisition_cost_basis');
            }
            if (! Schema::hasColumn('repair_order_lines', 'unknown_cost_acknowledged_by_user_id')) {
                $table->foreignId('unknown_cost_acknowledged_by_user_id')
                    ->nullable()
                    ->after('unknown_cost_acknowledged_at')
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('repair_order_lines')) {
            return;
        }

        Schema::table('repair_order_lines', function (Blueprint $table): void {
            if (Schema::hasColumn('repair_order_lines', 'unknown_cost_acknowledged_by_user_id')) {
                $table->dropConstrainedForeignId('unknown_cost_acknowledged_by_user_id');
            }
            foreach (['unknown_cost_acknowledged_at', 'fitment_status', 'selling_price_basis', 'acquisition_cost_basis'] as $column) {
                if (Schema::hasColumn('repair_order_lines', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
