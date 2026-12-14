<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vendors')) {
            Schema::create('vendors', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('name_normalized', 255);
                $table->string('category', 64)->nullable();
                $table->string('account_number')->nullable();
                $table->string('contact_name')->nullable();
                $table->string('phone', 64)->nullable();
                $table->string('email')->nullable();
                $table->string('website')->nullable();
                $table->string('ordering_portal_url')->nullable();
                $table->text('address')->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('deactivated_at')->nullable();
                $table->timestamps();

                $table->unique('name_normalized');
                $table->index('deactivated_at');
                $table->index('category');
            });
        }

        if (Schema::hasTable('repair_order_lines') && ! Schema::hasColumn('repair_order_lines', 'vendor_id')) {
            Schema::table('repair_order_lines', function (Blueprint $table): void {
                $table->foreignId('vendor_id')
                    ->nullable()
                    ->after('vendor_name')
                    ->constrained('vendors')
                    ->nullOnDelete();
            });
        }

        $this->harvestLegacyVendorNames();
    }

    public function down(): void
    {
        if (Schema::hasTable('repair_order_lines') && Schema::hasColumn('repair_order_lines', 'vendor_id')) {
            Schema::table('repair_order_lines', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('vendor_id');
            });
        }

        Schema::dropIfExists('vendors');
    }

    /**
     * Non-destructive: create vendors from distinct normalized free-text names and link exact matches.
     * Preserves vendor_name text. Idempotent on re-run (unique name_normalized + null vendor_id filter).
     */
    private function harvestLegacyVendorNames(): void
    {
        if (! Schema::hasTable('repair_order_lines') || ! Schema::hasColumn('repair_order_lines', 'vendor_name')) {
            return;
        }

        $normalize = static function (?string $name): string {
            $trimmed = trim((string) $name);
            if ($trimmed === '') {
                return '';
            }
            $collapsed = preg_replace('/\s+/u', ' ', $trimmed) ?? $trimmed;

            return mb_strtolower($collapsed);
        };

        $now = now();
        $byNormalized = [];

        $distinct = DB::table('repair_order_lines')
            ->select('vendor_name')
            ->whereNotNull('vendor_name')
            ->where('vendor_name', '!=', '')
            ->distinct()
            ->orderBy('vendor_name')
            ->pluck('vendor_name');

        foreach ($distinct as $rawName) {
            $normalized = $normalize((string) $rawName);
            if ($normalized === '' || isset($byNormalized[$normalized])) {
                continue;
            }

            $collapsed = preg_replace('/\s+/u', ' ', trim((string) $rawName)) ?? trim((string) $rawName);
            $id = DB::table('vendors')->where('name_normalized', $normalized)->value('id');
            if ($id === null) {
                $id = DB::table('vendors')->insertGetId([
                    'name' => $collapsed,
                    'name_normalized' => $normalized,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $byNormalized[$normalized] = (int) $id;
        }

        if ($byNormalized === []) {
            return;
        }

        DB::table('repair_order_lines')
            ->select(['id', 'vendor_name'])
            ->whereNull('vendor_id')
            ->whereNotNull('vendor_name')
            ->where('vendor_name', '!=', '')
            ->orderBy('id')
            ->chunkById(500, function ($lines) use ($normalize, $byNormalized): void {
                foreach ($lines as $line) {
                    $key = $normalize((string) $line->vendor_name);
                    if ($key === '' || ! isset($byNormalized[$key])) {
                        continue;
                    }
                    DB::table('repair_order_lines')
                        ->where('id', $line->id)
                        ->whereNull('vendor_id')
                        ->update(['vendor_id' => $byNormalized[$key]]);
                }
            });
    }
};
