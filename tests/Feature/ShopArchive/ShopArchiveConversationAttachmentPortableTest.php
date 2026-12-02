<?php

use App\Ark\Operations\Conversations\Conversation;
use App\Ark\Operations\Conversations\ConversationContactSurface;
use App\Ark\Operations\Conversations\ConversationMessage;
use App\Ark\Operations\Conversations\ConversationMessageAttachment;
use App\Ark\Operations\Conversations\ConversationParticipant;
use App\Ark\Operations\Conversations\ConversationParticipantType;
use App\Ark\Operations\Conversations\ConversationStatus;
use App\Ark\Runtime\Authorization\ArkRole;
use App\Ark\ShopArchive\ShopArchiveStagedImporter;
use Database\Seeders\ArkAuthorizationSeeder;
use Database\Seeders\RepairOrderStatusCatalogSeeder;
use Database\Seeders\ShopSettingsSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ShopArchiveFixtures;

test('portable archive import restores conversation attachment bytes for authorized ops retrieval', function (): void {
    $this->seed(ArkAuthorizationSeeder::class);
    $this->seed(RepairOrderStatusCatalogSeeder::class);
    $this->seed(ShopSettingsSeeder::class);
    Storage::fake('local');

    $now = '2026-12-01T18:00:00Z';
    $payloadBytes = 'historical mms bytes';

    $root = ShopArchiveFixtures::writeMinimalApplyDirectory(sys_get_temp_dir().'/psa-comms-att-'.uniqid());

    $tables = [
        'conversations' => [[
            'id' => 1,
            'contact_surface' => ConversationContactSurface::Phone->value,
            'contact_address' => '7195550100',
            'status' => ConversationStatus::Open->value,
            'created_at' => $now,
            'updated_at' => $now,
        ]],
        'conversation_participants' => [[
            'id' => 1,
            'conversation_id' => 1,
            'participant_type' => ConversationParticipantType::Customer->value,
            'customer_id' => 1,
            'user_id' => null,
            'display_name' => 'Archive Comms',
            'created_at' => $now,
            'updated_at' => $now,
        ]],
        'conversation_messages' => [[
            'id' => 1,
            'conversation_id' => 1,
            'conversation_participant_id' => 1,
            'channel' => 'sms',
            'direction' => 'inbound',
            'body' => 'Photo attached',
            'occurred_at' => $now,
            'metadata' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]],
        'conversation_message_attachments' => [[
            'id' => 1,
            'conversation_message_id' => 1,
            'content_type' => 'image/jpeg',
            'storage_path' => 'legacy/mms.jpg',
            'byte_size' => strlen($payloadBytes),
            'created_at' => $now,
            'updated_at' => $now,
        ]],
    ];

    foreach ($tables as $table => $rows) {
        $relative = 'payload/tables/'.$table.'.jsonl';
        $jsonl = implode("\n", array_map(
            static fn (array $row): string => json_encode($row, JSON_THROW_ON_ERROR),
            $rows
        ))."\n";
        file_put_contents($root.'/'.$relative, $jsonl);
        $hash = hash('sha256', $jsonl);
        $manifest = json_decode((string) file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $manifest['tables'][$table] = [
            'path' => $relative,
            'rows' => count($rows),
            'sha256' => $hash,
            'columns' => array_keys($rows[0]),
        ];
        file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        file_put_contents($root.'/checksums.sha256', (string) file_get_contents($root.'/checksums.sha256').$hash.'  '.$relative."\n");
    }

    $archiveFile = 'files/conversation_message_attachments/1-retained.jpg';
    $archiveAbsolute = $root.'/'.$archiveFile;
    if (! is_dir(dirname($archiveAbsolute))) {
        mkdir(dirname($archiveAbsolute), 0700, true);
    }
    file_put_contents($archiveAbsolute, $payloadBytes);
    $fileHash = hash('sha256', $payloadBytes);
    $manifest = json_decode((string) file_get_contents($root.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $manifest['files'] = [[
        'path' => $archiveFile,
        'sha256' => $fileHash,
        'bytes' => strlen($payloadBytes),
        'table' => 'conversation_message_attachments',
        'record_id' => 1,
    ]];
    file_put_contents($root.'/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    file_put_contents($root.'/checksums.sha256', (string) file_get_contents($root.'/checksums.sha256').$fileHash.'  '.$archiveFile."\n");

    $importer = new ShopArchiveStagedImporter;
    $report = $importer->apply($root);
    expect($report['files']['files_restored'])->toBe(1);

    $conversation = Conversation::query()->findOrFail(1);
    $message = ConversationMessage::query()->findOrFail(1);
    $attachment = ConversationMessageAttachment::query()->findOrFail(1);
    expect(Storage::disk('local')->exists($attachment->storage_path))->toBeTrue();
    expect((string) Storage::disk('local')->get($attachment->storage_path))->toBe($payloadBytes);

    $advisor = actingAsLearnCurrentStaff(ArkRole::Advisor);
    $this->actingAs($advisor)
        ->get(route('operations.conversation-attachments.show', [
            'conversation' => $conversation,
            'message' => $message,
            'attachment' => $attachment,
        ]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');
});