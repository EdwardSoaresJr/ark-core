<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Communications Release 3B: soft deletion, restore audit, and purge requests.
 * Soft delete ≠ archive ≠ spam. Permanent deletion requires an approved request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversation_messages', function (Blueprint $table): void {
            if (! Schema::hasColumn('conversation_messages', 'deleted_at')) {
                $table->timestamp('deleted_at')->nullable()->index();
                $table->unsignedBigInteger('deleted_by_user_id')->nullable();
                $table->string('deletion_reason', 500)->nullable();
                $table->timestamp('restored_at')->nullable();
                $table->unsignedBigInteger('restored_by_user_id')->nullable();
                $table->timestamp('purged_at')->nullable()->index();
                $table->unsignedBigInteger('purged_by_user_id')->nullable();
            }
        });

        if (! Schema::hasTable('conversation_message_purge_requests')) {
            Schema::create('conversation_message_purge_requests', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('conversation_message_id');
                $table->unsignedBigInteger('conversation_id');
                $table->unsignedBigInteger('requested_by_user_id');
                $table->text('reason');
                $table->string('state', 32); // pending, approved, rejected, executed, cancelled
                $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_reason')->nullable();
                $table->unsignedBigInteger('executed_by_user_id')->nullable();
                $table->timestamp('executed_at')->nullable();
                $table->string('rejection_code', 64)->nullable();
                $table->timestamps();

                $table->foreign('conversation_message_id', 'cmp_req_message_fk')
                    ->references('id')->on('conversation_messages')->cascadeOnDelete();
                $table->foreign('conversation_id', 'cmp_req_conversation_fk')
                    ->references('id')->on('conversations')->cascadeOnDelete();
                $table->index(['state', 'created_at'], 'cmp_req_state_created_idx');
                $table->index(['conversation_message_id', 'state'], 'cmp_req_message_state_idx');
            });
        }

        if (! Schema::hasTable('conversation_message_deletion_events')) {
            Schema::create('conversation_message_deletion_events', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('conversation_message_id');
                $table->unsignedBigInteger('conversation_id');
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->string('action', 32); // soft_deleted, restored, purge_requested, purge_approved, purge_rejected, purge_executed, purge_blocked
                $table->text('detail')->nullable();
                $table->json('context')->nullable();
                $table->timestamp('occurred_at');
                $table->timestamps();

                $table->index(['conversation_message_id', 'occurred_at'], 'cmd_evt_message_occurred_idx');
                $table->index(['conversation_id', 'occurred_at'], 'cmd_evt_conversation_occurred_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_message_deletion_events');
        Schema::dropIfExists('conversation_message_purge_requests');

        Schema::table('conversation_messages', function (Blueprint $table): void {
            foreach ([
                'deleted_at',
                'deleted_by_user_id',
                'deletion_reason',
                'restored_at',
                'restored_by_user_id',
                'purged_at',
                'purged_by_user_id',
            ] as $column) {
                if (Schema::hasColumn('conversation_messages', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
