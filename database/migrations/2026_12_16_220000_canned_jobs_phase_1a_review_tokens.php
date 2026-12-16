<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ark_canned_job_review_tokens')) {
            return;
        }

        Schema::create('ark_canned_job_review_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('session_id', 191);
            $table->string('action', 32);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedInteger('lock_version')->nullable();
            $table->string('source_updated_at', 64)->nullable();
            $table->string('payload_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ark_canned_job_review_tokens');
    }
};
