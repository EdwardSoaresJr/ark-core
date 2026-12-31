<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_gateway_attempts', function (Blueprint $table) {
            $table->timestamp('submitted_at')->nullable();
            $table->string('submission_state', 32)->nullable();
            $table->unsignedBigInteger('recovered_by')->nullable();
            $table->timestamp('recovered_at')->nullable();
            $table->string('recovery_reason', 255)->nullable();
            $table->string('recovery_previous_status', 32)->nullable();
            $table->string('recovery_resulting_status', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payment_gateway_attempts', function (Blueprint $table) {
            $table->dropColumn([
                'submitted_at',
                'submission_state',
                'recovered_by',
                'recovered_at',
                'recovery_reason',
                'recovery_previous_status',
                'recovery_resulting_status',
            ]);
        });
    }
};
