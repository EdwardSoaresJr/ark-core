<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The status column defaults to pending; rows completed before it existed must read as completed.
        DB::table('advisor_follow_ups')
            ->whereNotNull('completed_at')
            ->where('status', 'pending')
            ->update(['status' => 'completed']);
    }

    public function down(): void
    {
        // Data backfill only; nothing to reverse.
    }
};
