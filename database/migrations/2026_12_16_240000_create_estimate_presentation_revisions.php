<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('estimate_presentation_revisions')) {
            Schema::create('estimate_presentation_revisions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('repair_order_id')->constrained('repair_orders')->cascadeOnDelete();
                $table->unsignedInteger('revision_number');
                $table->string('fingerprint', 64);
                $table->json('snapshot_json');
                $table->json('presented_concern_ids');
                $table->json('presented_line_ids');
                $table->timestamp('presented_at');
                $table->foreignId('presented_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('superseded_at')->nullable();
                $table->foreignId('superseded_by_id')->nullable()->constrained('estimate_presentation_revisions')->nullOnDelete();
                $table->string('pdf_path')->nullable();
                $table->timestamps();

                $table->unique(['repair_order_id', 'revision_number'], 'estimate_presentation_revision_number');
                $table->index(['repair_order_id', 'superseded_at'], 'estimate_presentation_current');
                $table->index(['repair_order_id', 'fingerprint'], 'estimate_presentation_fingerprint');
            });
        }

        Schema::table('repair_orders', function (Blueprint $table): void {
            if (! Schema::hasColumn('repair_orders', 'current_presentation_revision_id')) {
                $table->unsignedBigInteger('current_presentation_revision_id')->nullable()->index();
            }
            if (! Schema::hasColumn('repair_orders', 'presentation_review_required')) {
                $table->boolean('presentation_review_required')->default(false);
            }
            if (! Schema::hasColumn('repair_orders', 'presentation_review_reason')) {
                $table->string('presentation_review_reason', 64)->nullable();
            }
        });

        Schema::table('approval_events', function (Blueprint $table): void {
            if (! Schema::hasColumn('approval_events', 'presentation_revision_id')) {
                $table->unsignedBigInteger('presentation_revision_id')->nullable()->index();
            }
            if (! Schema::hasColumn('approval_events', 'presentation_fingerprint')) {
                $table->string('presentation_fingerprint', 64)->nullable();
            }
            if (! Schema::hasColumn('approval_events', 'authorized_snapshot_json')) {
                $table->json('authorized_snapshot_json')->nullable();
            }
        });

        $this->classifyOpenRepairOrders();
    }

    /**
     * First rollback must keep presentation and revocation evidence.
     * Dropping these tables would let previous Core restore the living snapshot leak.
     */
    public function down(): void
    {
        // Intentionally retained.
    }

    private function classifyOpenRepairOrders(): void
    {
        if (! Schema::hasTable('repair_orders') || ! Schema::hasTable('repair_order_concerns')) {
            return;
        }

        $openIds = DB::table('repair_orders')
            ->whereNull('closed_at')
            ->pluck('id');

        if ($openIds->isEmpty()) {
            return;
        }

        $ambiguousIds = DB::table('repair_order_concerns')
            ->whereIn('repair_order_id', $openIds)
            ->where('disposition', 'recommended')
            ->distinct()
            ->pluck('repair_order_id');

        if ($ambiguousIds->isEmpty()) {
            return;
        }

        DB::table('repair_orders')
            ->whereIn('id', $ambiguousIds)
            ->update([
                'presentation_review_required' => true,
                'presentation_review_reason' => 'ambiguous_historical_recommended',
            ]);
    }
};
