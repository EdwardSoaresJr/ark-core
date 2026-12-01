<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provenance for intentional role permission removals.
 *
 * Additive authorization sync will not re-grant a default capability when a
 * matching deny row exists. Elevated purge review/execute are never auto-granted
 * regardless of this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ark_role_permission_denies')) {
            return;
        }

        Schema::create('ark_role_permission_denies', function (Blueprint $table): void {
            $table->id();
            $table->string('role', 125);
            $table->string('permission', 125);
            $table->string('reason', 500)->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->timestamps();

            $table->unique(['role', 'permission'], 'ark_role_permission_denies_unique');
            $table->index('permission', 'ark_role_permission_denies_permission_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ark_role_permission_denies');
    }
};
