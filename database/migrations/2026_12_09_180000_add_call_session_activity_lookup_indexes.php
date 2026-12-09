<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Covering indexes for Inbox activity aggregates and latest-call-by-phone lookups.
 *
 * Evidence (local LugsNPlugs 10× history restore, EXPLAIN):
 * - Phone-leg MAX(started_at) GROUP BY switched from ALL/filesort to range + Using index
 *   on call_sess_from_started_idx / call_sess_to_started_idx.
 * - Customer-hub MAX(started_at) GROUP BY uses call_sess_customer_started_idx
 *   (Using index for group-by) instead of a wide customer_id scan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('call_sessions')) {
            return;
        }

        Schema::table('call_sessions', function (Blueprint $table): void {
            $sm = Schema::getConnection()->getSchemaBuilder();
            $indexes = $sm->getIndexes('call_sessions');
            $names = array_map(
                static fn (array $index): string => (string) ($index['name'] ?? ''),
                $indexes,
            );

            if (! in_array('call_sess_from_started_idx', $names, true)) {
                $table->index(['normalized_from', 'started_at'], 'call_sess_from_started_idx');
            }
            if (! in_array('call_sess_to_started_idx', $names, true)) {
                $table->index(['normalized_to', 'started_at'], 'call_sess_to_started_idx');
            }
            if (! in_array('call_sess_customer_started_idx', $names, true)) {
                $table->index(['customer_id', 'started_at'], 'call_sess_customer_started_idx');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('call_sessions')) {
            return;
        }

        Schema::table('call_sessions', function (Blueprint $table): void {
            $sm = Schema::getConnection()->getSchemaBuilder();
            $indexes = $sm->getIndexes('call_sessions');
            $names = array_map(
                static fn (array $index): string => (string) ($index['name'] ?? ''),
                $indexes,
            );

            if (in_array('call_sess_from_started_idx', $names, true)) {
                $table->dropIndex('call_sess_from_started_idx');
            }
            if (in_array('call_sess_to_started_idx', $names, true)) {
                $table->dropIndex('call_sess_to_started_idx');
            }
            if (in_array('call_sess_customer_started_idx', $names, true)) {
                $table->dropIndex('call_sess_customer_started_idx');
            }
        });
    }
};
