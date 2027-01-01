<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }
        if (! Schema::hasTable('conversation_sms_intelligence_slices') || ! Schema::hasColumn('conversation_sms_intelligence_slices', 'analysis_json')) {
            return;
        }

        $type = DB::selectOne(
            "select data_type from information_schema.columns where table_schema = current_schema() and table_name = 'conversation_sms_intelligence_slices' and column_name = 'analysis_json'"
        );
        if (($type->data_type ?? '') === 'jsonb' || ($type->data_type ?? '') === 'json') {
            return;
        }

        DB::statement('alter table conversation_sms_intelligence_slices alter column analysis_json type jsonb using nullif(analysis_json, \'\')::jsonb');
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }
        if (! Schema::hasColumn('conversation_sms_intelligence_slices', 'analysis_json')) {
            return;
        }

        DB::statement('alter table conversation_sms_intelligence_slices alter column analysis_json type text using analysis_json::text');
    }
};
