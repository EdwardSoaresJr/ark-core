<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inbox organization: Archive/Spam timestamps + personal/shop pins.
 * status already accepts 'archived'; spam uses status='spam'. Pins are preferences, not status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table): void {
            if (! Schema::hasColumn('conversations', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('resolved_at');
            }
            if (! Schema::hasColumn('conversations', 'spam_at')) {
                $table->timestamp('spam_at')->nullable()->after('archived_at');
            }
        });

        if (! Schema::hasTable('conversation_pins')) {
            Schema::create('conversation_pins', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('conversation_id');
                // personal = real user_id; shop = user_id 0 (MySQL unique treats NULL as non-unique)
                $table->string('scope', 16);
                $table->unsignedBigInteger('user_id')->default(0);
                $table->unsignedBigInteger('pinned_by_user_id')->nullable();
                $table->timestamp('pinned_at');
                $table->timestamps();

                $table->foreign('conversation_id')->references('id')->on('conversations')->cascadeOnDelete();
                $table->index(['scope', 'user_id']);
                $table->index(['conversation_id', 'scope']);
                $table->unique(['conversation_id', 'scope', 'user_id'], 'conversation_pins_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_pins');

        Schema::table('conversations', function (Blueprint $table): void {
            if (Schema::hasColumn('conversations', 'spam_at')) {
                $table->dropColumn('spam_at');
            }
            if (Schema::hasColumn('conversations', 'archived_at')) {
                $table->dropColumn('archived_at');
            }
        });
    }
};
