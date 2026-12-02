<?php

use App\Ark\ShopArchive\ShopArchiveAttachmentDisposition;
use App\Ark\ShopArchive\ShopArchiveCatalog;
use App\Ark\ShopArchive\ShopArchiveException;
use App\Ark\ShopArchive\ShopArchivePortableAttachmentExporter;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
});

test('attachment exporter records successful export with checksum', function (): void {
    Storage::disk('local')->put('docs/sample.txt', 'hello portable');

    $work = sys_get_temp_dir().'/psa-att-'.uniqid();
    mkdir($work, 0700, true);
    $entries = [];
    $checksums = [];
    $exporter = new ShopArchivePortableAttachmentExporter;
    $exporter->exportReferencedFile($work, 'documents', [
        'id' => 7,
        'storage_path' => 'docs/sample.txt',
    ], $entries, $checksums);
    $exporter->assertExportComplete();

    expect($entries)->toHaveCount(1)
        ->and($entries[0]['table'])->toBe('documents')
        ->and($exporter->dispositions()[0]['disposition'])
        ->toBe(ShopArchiveAttachmentDisposition::SUCCESSFULLY_EXPORTED);
});

test('required missing attachment fails complete export', function (): void {
    $work = sys_get_temp_dir().'/psa-miss-'.uniqid();
    mkdir($work, 0700, true);
    $entries = [];
    $checksums = [];
    $exporter = new ShopArchivePortableAttachmentExporter;
    $exporter->exportReferencedFile($work, 'documents', [
        'id' => 1,
        'storage_path' => 'missing/file.pdf',
    ], $entries, $checksums);

    expect(fn () => $exporter->assertExportComplete())
        ->toThrow(ShopArchiveException::class, 'missing on disk');
});

test('oversized attachment fails with customer facing size message', function (): void {
    Storage::disk('local')->put('big.bin', str_repeat('x', ShopArchiveCatalog::attachmentMaxBytes() + 1));
    $work = sys_get_temp_dir().'/psa-big-'.uniqid();
    mkdir($work, 0700, true);
    $entries = [];
    $checksums = [];
    $exporter = new ShopArchivePortableAttachmentExporter;
    $exporter->exportReferencedFile($work, 'documents', [
        'id' => 2,
        'storage_path' => 'big.bin',
    ], $entries, $checksums);

    expect(fn () => $exporter->assertExportComplete())
        ->toThrow(ShopArchiveException::class, 'MiB portable archive limit');
});

test('unsupported storage backend fails complete export', function (): void {
    config(['filesystems.disks.s3' => [
        'driver' => 's3',
        'key' => 'k',
        'secret' => 's',
        'region' => 'us-east-1',
        'bucket' => 'b',
    ]]);

    $work = sys_get_temp_dir().'/psa-s3-'.uniqid();
    mkdir($work, 0700, true);
    $entries = [];
    $checksums = [];
    $exporter = new ShopArchivePortableAttachmentExporter;
    $exporter->exportReferencedFile($work, 'documents', [
        'id' => 5,
        'disk' => 's3',
        'storage_path' => 'remote/file.pdf',
    ], $entries, $checksums);

    expect(fn () => $exporter->assertExportComplete())
        ->toThrow(ShopArchiveException::class, 'only local path-backed');
});

test('evidence and estimate pdf paths export as file bundles', function (): void {
    Storage::disk('local')->put('evidence/shot.jpg', 'jpeg bytes');
    Storage::disk('local')->put('estimates/inv.pdf', '%PDF sample');

    $work = sys_get_temp_dir().'/psa-ev-'.uniqid();
    mkdir($work, 0700, true);
    $entries = [];
    $checksums = [];
    $exporter = new ShopArchivePortableAttachmentExporter;
    $exporter->exportReferencedFile($work, 'evidence', [
        'id' => 3,
        'storage_path' => 'evidence/shot.jpg',
    ], $entries, $checksums);
    $exporter->exportReferencedFile($work, 'estimate_documents', [
        'id' => 11,
        'pdf_path' => 'estimates/inv.pdf',
    ], $entries, $checksums);
    $exporter->assertExportComplete();

    expect($entries)->toHaveCount(2)
        ->and($entries[0]['table'])->toBe('evidence')
        ->and($entries[1]['table'])->toBe('estimate_documents');
});

test('conversation message attachment missing bytes fails complete export', function (): void {
    $work = sys_get_temp_dir().'/psa-comms-att-'.uniqid();
    mkdir($work, 0700, true);
    $entries = [];
    $checksums = [];
    $exporter = new ShopArchivePortableAttachmentExporter;
    $exporter->exportReferencedFile($work, 'conversation_message_attachments', [
        'id' => 4,
        'storage_path' => 'mms-outbound/missing.jpg',
    ], $entries, $checksums);

    expect(fn () => $exporter->assertExportComplete())
        ->toThrow(ShopArchiveException::class, 'missing on disk');
});

test('optional missing is recorded without failing completion', function (): void {
    $work = sys_get_temp_dir().'/psa-opt-'.uniqid();
    mkdir($work, 0700, true);
    $entries = [];
    $checksums = [];
    $exporter = new ShopArchivePortableAttachmentExporter;
    $exporter->exportReferencedFile($work, 'estimate_documents', [
        'id' => 9,
        'pdf_path' => 'nope.bin',
    ], $entries, $checksums);
    $exporter->assertExportComplete();

    expect($exporter->dispositions()[0]['disposition'])
        ->toBe(ShopArchiveAttachmentDisposition::OPTIONAL_MISSING);
});