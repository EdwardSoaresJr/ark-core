<?php

namespace App\Ark\ShopArchive;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Copies portable archive binaries with enforced disposition reporting (complete archive).
 */
final class ShopArchivePortableAttachmentExporter
{
    /** @var list<array<string, mixed>> */
    private array $dispositions = [];

    /**
     * @param  list<array{path: string, sha256: string, bytes: int, table: string, record_id: int|string|null}>  $fileEntries
     * @param  list<string>  $checksumLines
     */
    public function exportReferencedFile(
        string $work,
        string $table,
        array $row,
        array &$fileEntries,
        array &$checksumLines,
    ): void {
        $reference = $this->resolveStorageReference($table, $row);
        if ($reference === null) {
            return;
        }

        [$diskName, $relativePath] = $reference;
        $recordId = $row['id'] ?? null;
        $required = ShopArchiveCatalog::attachmentRequiredWhenReferenced($table);

        try {
            $configuredDriver = config('filesystems.disks.'.$diskName.'.driver');
            if (is_string($configuredDriver) && $configuredDriver !== 'local') {
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::UNSUPPORTED_STORAGE_BACKEND,
                    'Disk `'.$diskName.'` uses driver `'.$configuredDriver.'`; only local path-backed disks are portable.',
                    $required
                );

                return;
            }

            $disk = Storage::disk($diskName);
            if (! $this->isLocalPathDisk($disk)) {
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::UNSUPPORTED_STORAGE_BACKEND,
                    'Disk `'.$diskName.'` is not a local path-backed filesystem.',
                    $required
                );

                return;
            }

            $local = $disk->path($relativePath);
            if (! is_file($local)) {
                $this->recordFailure(
                    $table,
                    $recordId,
                    $required
                        ? ShopArchiveAttachmentDisposition::REQUIRED_MISSING
                        : ShopArchiveAttachmentDisposition::OPTIONAL_MISSING,
                    $required
                        ? 'Referenced file is missing on disk.'
                        : 'Optional attachment reference missing on disk.',
                    $required
                );

                return;
            }

            $bytes = (int) filesize($local);
            $maxBytes = ShopArchiveCatalog::attachmentMaxBytes();
            if ($bytes <= 0) {
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::REQUIRED_MISSING,
                    'Referenced file is empty.',
                    true
                );

                return;
            }

            if ($bytes > $maxBytes) {
                $mebibytes = (int) round($maxBytes / (1024 * 1024));
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::EXCEEDS_SIZE_LIMIT,
                    'Attachment exceeds the '.$mebibytes.' MiB portable archive limit ('.$bytes.' bytes). Download it from the shop or split storage before export.',
                    true
                );

                return;
            }

            $sourceHash = hash_file('sha256', $local);
            if (! is_string($sourceHash)) {
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::ACCESS_FAILURE,
                    'Could not hash source attachment.',
                    true
                );

                return;
            }

            $archiveRelative = 'files/'.$table.'/'.($recordId ?? 'x').'-'.basename($relativePath);
            $absolute = $work.'/'.$archiveRelative;
            $parent = dirname($absolute);
            if (! is_dir($parent) && ! mkdir($parent, 0700, true) && ! is_dir($parent)) {
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::COPY_HASH_FAILURE,
                    'Could not create files/'.$table.' staging directory.',
                    true
                );

                return;
            }

            if (! copy($local, $absolute)) {
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::COPY_HASH_FAILURE,
                    'Could not copy attachment into archive staging.',
                    true
                );

                return;
            }

            $postSourceHash = hash_file('sha256', $local);
            if (! is_string($postSourceHash) || $postSourceHash !== $sourceHash) {
                @unlink($absolute);
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::MODIFIED_DURING_EXPORT,
                    'Source attachment changed during export; restart export in a quiesced window.',
                    true
                );

                return;
            }

            $destHash = hash_file('sha256', $absolute);
            if (! is_string($destHash) || $destHash !== $sourceHash) {
                @unlink($absolute);
                $this->recordFailure(
                    $table,
                    $recordId,
                    ShopArchiveAttachmentDisposition::COPY_HASH_FAILURE,
                    'Archive copy checksum mismatch.',
                    true
                );

                return;
            }

            $fileEntries[] = [
                'path' => $archiveRelative,
                'sha256' => $destHash,
                'bytes' => $bytes,
                'table' => $table,
                'record_id' => $recordId,
            ];
            $checksumLines[] = $destHash.'  '.$archiveRelative;

            $this->dispositions[] = [
                'table' => $table,
                'record_id' => $recordId,
                'disposition' => ShopArchiveAttachmentDisposition::SUCCESSFULLY_EXPORTED,
                'archive_path' => $archiveRelative,
                'bytes' => $bytes,
                'sha256' => $destHash,
            ];
        } catch (Throwable $e) {
            $this->recordFailure(
                $table,
                $recordId,
                ShopArchiveAttachmentDisposition::ACCESS_FAILURE,
                $e->getMessage(),
                $required
            );
        }
    }

    public function assertExportComplete(): void
    {
        foreach ($this->dispositions as $entry) {
            $disposition = (string) ($entry['disposition'] ?? '');
            if (ShopArchiveAttachmentDisposition::isFailure($disposition)) {
                $table = (string) ($entry['table'] ?? '');
                $recordId = $entry['record_id'] ?? '?';
                $detail = (string) ($entry['detail'] ?? $disposition);
                throw ShopArchiveException::integrityFailure(
                    'Portable archive attachment export failed for '.$table.'#'.$recordId.': '.$detail
                );
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function dispositions(): array
    {
        return $this->dispositions;
    }

    /**
     * @return array{0: string, 1: string}|null
     */
    private function resolveStorageReference(string $table, array $row): ?array
    {
        foreach (ShopArchiveCatalog::attachmentPathColumns($table) as $column) {
            $value = $row[$column] ?? null;
            if (is_string($value) && $value !== '') {
                $disk = is_string($row['disk'] ?? null) && $row['disk'] !== ''
                    ? $row['disk']
                    : (string) config('filesystems.default');

                return [$disk, $value];
            }
        }

        foreach (['path', 'file_path', 'storage_path'] as $fallback) {
            if (! in_array($fallback, ShopArchiveCatalog::attachmentPathColumns($table), true)) {
                $value = $row[$fallback] ?? null;
                if (is_string($value) && $value !== '') {
                    $disk = is_string($row['disk'] ?? null) && $row['disk'] !== ''
                        ? $row['disk']
                        : (string) config('filesystems.default');

                    return [$disk, $value];
                }
            }
        }

        return null;
    }

    private function isLocalPathDisk(Filesystem $disk): bool
    {
        return method_exists($disk, 'path');
    }

    private function recordFailure(
        string $table,
        mixed $recordId,
        string $disposition,
        string $detail,
        bool $required,
    ): void {
        if ($disposition === ShopArchiveAttachmentDisposition::OPTIONAL_MISSING) {
            $this->dispositions[] = [
                'table' => $table,
                'record_id' => $recordId,
                'disposition' => $disposition,
                'detail' => $detail,
            ];

            return;
        }

        if (! $required && $disposition === ShopArchiveAttachmentDisposition::REQUIRED_MISSING) {
            $disposition = ShopArchiveAttachmentDisposition::OPTIONAL_MISSING;
        }

        $this->dispositions[] = [
            'table' => $table,
            'record_id' => $recordId,
            'disposition' => $disposition,
            'detail' => $detail,
        ];
    }
}