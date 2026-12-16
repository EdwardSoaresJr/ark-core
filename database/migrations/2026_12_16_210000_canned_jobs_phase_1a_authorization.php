<?php

use App\Ark\Runtime\Authorization\CannedJobsAuthorizationBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ark_authorization_backfills')) {
            Schema::create('ark_authorization_backfills', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 125)->unique();
                $table->timestamp('completed_at');
                $table->timestamps();
            });
        }

        if (Schema::hasTable('work_templates') && ! Schema::hasColumn('work_templates', 'lock_version')) {
            Schema::table('work_templates', function (Blueprint $table): void {
                $table->unsignedInteger('lock_version')->default(1);
            });
        }

        app(CannedJobsAuthorizationBackfill::class)->run();
    }

    public function down(): void
    {
        if (Schema::hasTable('work_templates') && Schema::hasColumn('work_templates', 'lock_version')) {
            Schema::table('work_templates', function (Blueprint $table): void {
                $table->dropColumn('lock_version');
            });
        }

        Schema::dropIfExists('ark_authorization_backfills');
    }
};
