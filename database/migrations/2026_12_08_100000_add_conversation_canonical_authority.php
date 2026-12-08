<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alternative A Stage 1 schema pack A+B+C (development / non-production).
 * A: call_sessions.conversation_id
 * B: conversation_channel_bindings
 * C: conversations.last_communication_at + canonical redirect
 *
 * Not authorized for production apply until a separate deploy authorization.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            // Unsigned id without DB FK: self-referential constrained() is brittle on SQLite refresh.
            if (! Schema::hasColumn('conversations', 'canonical_conversation_id')) {
                $table->unsignedBigInteger('canonical_conversation_id')->nullable()->index('conv_canonical_idx');
            }
            if (! Schema::hasColumn('conversations', 'last_communication_at')) {
                $table->timestamp('last_communication_at')->nullable()->index('conv_last_comm_at_idx');
            }
        });

        if (! Schema::hasTable('conversation_channel_bindings')) {
            Schema::create('conversation_channel_bindings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('conversation_id')->index('conv_bind_conversation_idx');
                $table->string('channel_surface', 24);
                $table->string('normalized_address', 191);
                $table->timestamp('valid_from');
                $table->timestamp('valid_to')->nullable();
                // 1 while active (valid_to null); null when ended — unique allows one active owner
                // (MySQL/SQLite both allow multiple NULLs in a unique index).
                $table->unsignedTinyInteger('active_slot')->nullable();
                $table->string('source', 32)->default('resolver');
                $table->timestamps();

                $table->unique(
                    ['channel_surface', 'normalized_address', 'active_slot'],
                    'conv_bind_one_active_addr',
                );
                $table->index(
                    ['channel_surface', 'normalized_address', 'valid_to'],
                    'conv_bind_addr_active_idx',
                );
            });
        }

        if (Schema::hasTable('call_sessions') && ! Schema::hasColumn('call_sessions', 'conversation_id')) {
            Schema::table('call_sessions', function (Blueprint $table): void {
                $table->unsignedBigInteger('conversation_id')->nullable()->index('call_sess_conversation_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('call_sessions') && Schema::hasColumn('call_sessions', 'conversation_id')) {
            Schema::table('call_sessions', function (Blueprint $table): void {
                $table->dropIndex('call_sess_conversation_idx');
                $table->dropColumn('conversation_id');
            });
        }

        Schema::dropIfExists('conversation_channel_bindings');

        Schema::table('conversations', function (Blueprint $table): void {
            if (Schema::hasColumn('conversations', 'canonical_conversation_id')) {
                $table->dropIndex('conv_canonical_idx');
                $table->dropColumn('canonical_conversation_id');
            }
            if (Schema::hasColumn('conversations', 'last_communication_at')) {
                $table->dropIndex('conv_last_comm_at_idx');
                $table->dropColumn('last_communication_at');
            }
        });
    }
};
