<?php

use App\Ark\Operations\Communications\OperationalCommunicationChannel;
use App\Ark\Operations\Communications\OperationalCommunicationDirection;
use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationMessageDeletion;
use App\Ark\Operations\Conversations\ConversationMessagePurgeRequest;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Runtime\Authorization\ArkCapability;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Models\User;
use App\Ark\Runtime\Database\SchemaPresence;
use Database\Seeders\ArkAuthorizationSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
});

function deletionFixtureMessage(string $body = 'Secret customer text'): ConversationMessage
{
    $conversation = Conversation::query()->create([
        'contact_surface' => ConversationContactSurface::Phone,
        'contact_address' => '7195550142',
        'status' => ConversationStatus::Open,
    ]);

    $participant = ConversationParticipant::query()->create([
        'conversation_id' => $conversation->id,
        'participant_type' => ConversationParticipantType::Customer,
        'display_name' => 'Customer',
    ]);

    return ConversationMessage::query()->create([
        'conversation_id' => $conversation->id,
        'conversation_participant_id' => $participant->id,
        'channel' => OperationalCommunicationChannel::Sms,
        'direction' => OperationalCommunicationDirection::Inbound,
        'body' => $body,
        'occurred_at' => now(),
    ]);
}

test('soft delete hides message from default queries and records audit', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $message = deletionFixtureMessage();

    app(ConversationMessageDeletion::class)->softDelete($message, $admin, 'Wrong thread');

    expect(ConversationMessage::query()->find($message->id))->toBeNull()
        ->and(ConversationMessage::query()->withDeleted()->find($message->id)?->isSoftDeleted())->toBeTrue()
        ->and(ConversationMessage::query()->withDeleted()->find($message->id)?->body)->toBe('Secret customer text')
        ->and(ConversationMessage::query()->withDeleted()->find($message->id)?->deletionEvents()->count())->toBe(1);
});

test('restore returns content and clears soft-delete without changing occurred_at', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $message = deletionFixtureMessage();
    $occurred = $message->occurred_at->copy();

    $deletion = app(ConversationMessageDeletion::class);
    $deletion->softDelete($message, $admin);
    $restored = $deletion->restore($message, $admin);

    expect($restored->deleted_at)->toBeNull()
        ->and($restored->body)->toBe('Secret customer text')
        ->and($restored->occurred_at->equalTo($occurred))->toBeTrue()
        ->and(ConversationMessage::query()->find($message->id))->not->toBeNull();
});

test('technician cannot soft delete by default', function (): void {
    $tech = User::factory()->create()->assignRole(ArkRole::Technician->value);
    $message = deletionFixtureMessage();

    expect(fn () => app(ConversationMessageDeletion::class)->softDelete($message, $tech))
        ->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

test('advisor can request purge but cannot approve own request', function (): void {
    $advisor = User::factory()->create()->assignRole(ArkRole::Advisor->value);
    $advisor->givePermissionTo([
        ArkCapability::CommunicationsSoftDelete->value,
        ArkCapability::CommunicationsReviewPurge->value,
    ]);
    $message = deletionFixtureMessage();
    $deletion = app(ConversationMessageDeletion::class);

    $deletion->softDelete($message, $advisor);
    $request = $deletion->requestPurge($message, $advisor, 'Duplicate spam copy');

    expect($request->state)->toBe(ConversationMessagePurgeRequest::STATE_PENDING);

    expect(fn () => $deletion->approvePurge($request, $advisor))
        ->toThrow(ValidationException::class);
});

test('protected metadata blocks permanent deletion', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $reviewer = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $reviewer->givePermissionTo([
        ArkCapability::CommunicationsReviewPurge->value,
        ArkCapability::CommunicationsExecutePurge->value,
    ]);

    $message = deletionFixtureMessage();
    // Authoritative protection metadata must be present at create time (messages are append-only).
    \Illuminate\Support\Facades\DB::table('conversation_messages')
        ->where('id', $message->id)
        ->update(['metadata' => json_encode(['authorization_id' => 99])]);
    $message = ConversationMessage::query()->findOrFail($message->id);

    $deletion = app(ConversationMessageDeletion::class);
    $deletion->softDelete($message, $admin);

    expect(fn () => $deletion->requestPurge($message, $admin, 'Cleanup'))
        ->toThrow(ValidationException::class);
});

test('approved purge scrubs body and is idempotent', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $reviewer = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $reviewer->givePermissionTo([
        ArkCapability::CommunicationsReviewPurge->value,
        ArkCapability::CommunicationsExecutePurge->value,
    ]);

    $message = deletionFixtureMessage('Purge me');
    $deletion = app(ConversationMessageDeletion::class);
    $deletion->softDelete($message, $admin);
    $request = $deletion->requestPurge($message, $admin, 'Not needed');
    $approved = $deletion->approvePurge($request, $reviewer, 'OK');
    $approved = ConversationMessagePurgeRequest::query()->findOrFail($approved->id);

    expect($approved->state)->toBe(ConversationMessagePurgeRequest::STATE_APPROVED)
        ->and($approved->isApproved())->toBeTrue();

    $purged = $deletion->executePurge($approved, $reviewer);
    $again = $deletion->executePurge(ConversationMessagePurgeRequest::query()->findOrFail($approved->id), $reviewer);

    expect($purged->body)->toBe('')
        ->and($purged->isPurged())->toBeTrue()
        ->and($again->id)->toBe($purged->id)
        ->and(ConversationMessagePurgeRequest::query()->find($request->id)?->state)
        ->toBe(ConversationMessagePurgeRequest::STATE_EXECUTED);
});

test('http soft delete requires capability and redirects', function (): void {
    $admin = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $message = deletionFixtureMessage();

    $this->actingAs($admin)
        ->post(route('operations.conversations.messages.delete', [
            'conversation' => $message->conversation_id,
            'message' => $message->id,
        ]), ['reason' => 'Noise'])
        ->assertRedirect();

    expect(ConversationMessage::query()->withDeleted()->find($message->id)?->isSoftDeleted())->toBeTrue();
});

test('message queries remain available before the deleted_at migration exists', function (): void {
    $message = deletionFixtureMessage('Pre-migration readable');

    try {
        Schema::table('conversation_messages', function (Blueprint $table): void {
            $table->dropIndex(['deleted_at']);
            $table->dropColumn('deleted_at');
        });
        SchemaPresence::flush();

        expect(Schema::hasColumn('conversation_messages', 'deleted_at'))->toBeFalse();

        $found = ConversationMessage::query()->whereKey($message->id)->first();

        expect($found)->not->toBeNull()
            ->and($found->body)->toBe('Pre-migration readable')
            ->and(ConversationMessage::query()->toSql())->not->toContain('deleted_at');
    } finally {
        if (! Schema::hasColumn('conversation_messages', 'deleted_at')) {
            Schema::table('conversation_messages', function (Blueprint $table): void {
                $table->timestamp('deleted_at')->nullable()->index();
            });
        }
        SchemaPresence::flush();
    }
});

test('soft-delete filtering resumes after deleted_at returns and SchemaPresence is flushed', function (): void {
    $message = deletionFixtureMessage('Visible until soft-deleted');

    try {
        Schema::table('conversation_messages', function (Blueprint $table): void {
            $table->dropIndex(['deleted_at']);
            $table->dropColumn('deleted_at');
        });
        SchemaPresence::flush();

        expect(ConversationMessage::query()->whereKey($message->id)->exists())->toBeTrue();

        Schema::table('conversation_messages', function (Blueprint $table): void {
            $table->timestamp('deleted_at')->nullable()->index();
        });
        SchemaPresence::flush();

        DB::table('conversation_messages')->where('id', $message->id)->update([
            'deleted_at' => now(),
            'deleted_by_user_id' => User::factory()->create()->id,
            'deletion_reason' => 'cutover-safe restore path',
        ]);

        expect(ConversationMessage::query()->whereKey($message->id)->exists())->toBeFalse()
            ->and(ConversationMessage::query()->withDeleted()->whereKey($message->id)->exists())->toBeTrue();
    } finally {
        if (! Schema::hasColumn('conversation_messages', 'deleted_at')) {
            Schema::table('conversation_messages', function (Blueprint $table): void {
                $table->timestamp('deleted_at')->nullable()->index();
            });
        }
        SchemaPresence::flush();
    }
});

test('SchemaPresence caches only positive deleted_at answers so a later migration is visible', function (): void {
    try {
        SchemaPresence::flush();
        expect(SchemaPresence::hasColumn('conversation_messages', 'deleted_at'))->toBeTrue();

        Schema::table('conversation_messages', function (Blueprint $table): void {
            $table->dropIndex(['deleted_at']);
            $table->dropColumn('deleted_at');
        });
        SchemaPresence::flush();

        DB::flushQueryLog();
        DB::enableQueryLog();
        expect(SchemaPresence::hasColumn('conversation_messages', 'deleted_at'))->toBeFalse();
        expect(SchemaPresence::hasColumn('conversation_messages', 'deleted_at'))->toBeFalse();
        $negativeChecks = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($negativeChecks)->toBeGreaterThan(1);

        Schema::table('conversation_messages', function (Blueprint $table): void {
            $table->timestamp('deleted_at')->nullable()->index();
        });

        DB::flushQueryLog();
        DB::enableQueryLog();
        expect(SchemaPresence::hasColumn('conversation_messages', 'deleted_at'))->toBeTrue();
        $afterFirstPositive = count(DB::getQueryLog());
        expect(SchemaPresence::hasColumn('conversation_messages', 'deleted_at'))->toBeTrue();
        $afterSecondPositive = count(DB::getQueryLog());
        DB::disableQueryLog();

        expect($afterFirstPositive)->toBeGreaterThan(0)
            ->and($afterSecondPositive)->toBe($afterFirstPositive);
    } finally {
        if (! Schema::hasColumn('conversation_messages', 'deleted_at')) {
            Schema::table('conversation_messages', function (Blueprint $table): void {
                $table->timestamp('deleted_at')->nullable()->index();
            });
        }
        SchemaPresence::flush();
    }
});

test('purge request review shows its guidance in the page body', function () {
    $reviewer = User::factory()->create()->assignRole(ArkRole::Admin->value);
    $reviewer->givePermissionTo(ArkCapability::CommunicationsReviewPurge->value);

    $this->actingAs($reviewer)
        ->get(route('operations.communications.purge-requests.index'))
        ->assertOk()
        ->assertSee('data-purge-requests-guidance', false)
        ->assertSee('Review soft-deleted messages before ARK permanently removes their content. External provider copies may still exist.');
});
