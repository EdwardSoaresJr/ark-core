<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('advisor_tasks', function (Blueprint $table): void {
            $table->timestamp('snoozed_until')->nullable()->after('due_at');
            $table->index(['completed_at', 'snoozed_until'], 'adv_task_done_snooze');
        });

        Schema::table('advisor_follow_ups', function (Blueprint $table): void {
            $table->timestamp('snoozed_until')->nullable()->after('due_at');
            $table->index(['completed_at', 'snoozed_until'], 'adv_fu_done_snooze');
        });
    }

    public function down(): void
    {
        Schema::table('advisor_tasks', function (Blueprint $table): void {
            $table->dropIndex('adv_task_done_snooze');
            $table->dropColumn('snoozed_until');
        });

        Schema::table('advisor_follow_ups', function (Blueprint $table): void {
            $table->dropIndex('adv_fu_done_snooze');
            $table->dropColumn('snoozed_until');
        });
    }
};
