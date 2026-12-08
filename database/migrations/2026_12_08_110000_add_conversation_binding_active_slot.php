<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill active_slot + unique active address owner for shops that already ran Stage 1 A+B+C.
 * Development / non-production only until separately authorized for production.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('conversation_channel_bindings')) {
            return;
        }

        if (! Schema::hasColumn('conversation_channel_bindings', 'active_slot')) {
            Schema::table('conversation_channel_bindings', function (Blueprint $table): void {
                $table->unsignedTinyInteger('active_slot')->nullable()->after('valid_to');
            });
        }

        DB::table('conversation_channel_bindings')
            ->whereNull('valid_to')
            ->whereNull('active_slot')
            ->update(['active_slot' => 1]);

        DB::table('conversation_channel_bindings')
            ->whereNotNull('valid_to')
            ->update(['active_slot' => null]);

        $indexes = Schema::getIndexes('conversation_channel_bindings');
        $hasUnique = collect($indexes)->contains(
            fn (array $index): bool => ($index['name'] ?? '') === 'conv_bind_one_active_addr'
        );

        if (! $hasUnique) {
            Schema::table('conversation_channel_bindings', function (Blueprint $table): void {
                $table->unique(
                    ['channel_surface', 'normalized_address', 'active_slot'],
                    'conv_bind_one_active_addr',
                );
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('conversation_channel_bindings')) {
            return;
        }

        $indexes = Schema::getIndexes('conversation_channel_bindings');
        $hasUnique = collect($indexes)->contains(
            fn (array $index): bool => ($index['name'] ?? '') === 'conv_bind_one_active_addr'
        );

        if ($hasUnique) {
            Schema::table('conversation_channel_bindings', function (Blueprint $table): void {
                $table->dropUnique('conv_bind_one_active_addr');
            });
        }

        if (Schema::hasColumn('conversation_channel_bindings', 'active_slot')) {
            Schema::table('conversation_channel_bindings', function (Blueprint $table): void {
                $table->dropColumn('active_slot');
            });
        }
    }
};
