<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversation_note_mentions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentioned_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['conversation_message_id', 'mentioned_user_id'], 'conv_note_mentions_message_user');
            $table->index('mentioned_user_id', 'conv_note_mentions_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_note_mentions');
    }
};
