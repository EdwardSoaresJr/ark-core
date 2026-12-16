<?php

namespace App\Ark\Operations\WorkTemplates;

use Illuminate\Validation\ValidationException;

/**
 * Lock order matches Phase 1b assignment: category, then template, then lines.
 * Category lifecycle operations lock categories and do not lock templates.
 */
final class WorkTemplateApplyLock
{
    public function lock(WorkTemplate $template): WorkTemplate
    {
        $observedCategoryId = WorkTemplateCategoryCatalog::schemaReady() && $template->category_id !== null
            ? (int) $template->category_id
            : null;

        if ($observedCategoryId !== null) {
            WorkTemplateCategoryCatalog::lockCategory($observedCategoryId);
        }

        $locked = WorkTemplate::query()->whereKey($template->id)->lockForUpdate()->first();
        if (! $locked instanceof WorkTemplate) {
            throw ValidationException::withMessages([
                'work_template_id' => 'That canned job is no longer available.',
            ]);
        }

        $locked->lines()->orderBy('id')->lockForUpdate()->get();
        $locked->unsetRelation('lines');
        $locked->load(['lines', 'category']);

        $lockedCategoryId = WorkTemplateCategoryCatalog::schemaReady() && $locked->category_id !== null
            ? (int) $locked->category_id
            : null;

        if ($lockedCategoryId !== $observedCategoryId) {
            throw ValidationException::withMessages([
                'preview_fingerprint' => 'This canned job changed since preview. Refresh the preview and try again.',
            ]);
        }

        if ($lockedCategoryId !== null && ! $locked->category instanceof WorkTemplateCategory) {
            throw ValidationException::withMessages([
                'work_template_id' => 'That canned job category is not available.',
            ]);
        }

        return $locked;
    }
}
