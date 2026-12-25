<?php

namespace App\Ark\Operations\WorkTemplates;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lock order matches Phase 1b assignment: category, then template, then lines.
 * Category lifecycle operations lock categories and do not lock templates.
 *
 * Locking reads return the current committed rows. Under MySQL REPEATABLE READ,
 * a later ordinary relationship load can still return the transaction snapshot
 * established before those locks. Fingerprint and apply therefore use the
 * locked collections directly.
 */
final class WorkTemplateApplyLock
{
    public function lock(WorkTemplate $template): WorkTemplate
    {
        $observedCategoryId = WorkTemplateCategoryCatalog::schemaReady() && $template->category_id !== null
            ? (int) $template->category_id
            : null;

        $lockedCategory = null;
        if ($observedCategoryId !== null) {
            $lockedCategory = WorkTemplateCategoryCatalog::lockCategory($observedCategoryId);
        }

        $locked = WorkTemplate::query()->whereKey($template->id)->lockForUpdate()->first();
        if (! $locked instanceof WorkTemplate) {
            throw ValidationException::withMessages([
                'work_template_id' => 'That canned job is no longer available.',
            ]);
        }

        $lines = $locked->lines()
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->sortBy([
                ['position', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $locked->setRelation('lines', $lines);

        $lockedCategoryId = WorkTemplateCategoryCatalog::schemaReady() && $locked->category_id !== null
            ? (int) $locked->category_id
            : null;

        if ($lockedCategoryId !== $observedCategoryId) {
            throw ValidationException::withMessages([
                'preview_fingerprint' => 'This canned job changed since preview. Refresh the preview and try again.',
            ]);
        }

        if ($lockedCategoryId === null) {
            $locked->setRelation('category', null);
        } elseif ($lockedCategory instanceof WorkTemplateCategory && (int) $lockedCategory->id === $lockedCategoryId) {
            $locked->setRelation('category', $lockedCategory);
        } else {
            throw ValidationException::withMessages([
                'work_template_id' => 'That canned job category is not available.',
            ]);
        }

        return $locked;
    }

    public function useCurrentReads(): bool
    {
        if (! $this->resolvedDefaultConnectionIsMysql() || DB::transactionLevel() > 0) {
            return false;
        }

        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');

        return true;
    }

    public function restoreDefaultReads(): void
    {
        if (! $this->resolvedDefaultConnectionIsMysql() || DB::transactionLevel() > 0) {
            return;
        }

        DB::statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    }

    private function resolvedDefaultConnectionIsMysql(): bool
    {
        $manager = DB::getFacadeRoot();
        $connections = $manager->getConnections();
        $default = $manager->getDefaultConnection();

        if (! isset($connections[$default])) {
            return false;
        }

        return $connections[$default]->getDriverName() === 'mysql';
    }
}
