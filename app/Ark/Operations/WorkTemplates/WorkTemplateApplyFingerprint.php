<?php

namespace App\Ark\Operations\WorkTemplates;

/**
 * Server fingerprint of the template content previewed and applied.
 * lock_version is included and is not sufficient on its own.
 */
final class WorkTemplateApplyFingerprint
{
    public static function for(WorkTemplate $template): string
    {
        return hash('sha256', self::canonical($template));
    }

    public static function matches(WorkTemplate $template, mixed $fingerprint): bool
    {
        if (! is_string($fingerprint) || preg_match('/^[a-f0-9]{64}$/', $fingerprint) !== 1) {
            return false;
        }

        return hash_equals(self::for($template), $fingerprint);
    }

    public static function canonical(WorkTemplate $template): string
    {
        $template->loadMissing(['lines', 'category']);

        $category = null;
        if (WorkTemplateCategoryCatalog::schemaReady() && $template->category_id !== null) {
            $row = $template->category;
            $category = [
                'id' => (int) $template->category_id,
                'name' => $row instanceof WorkTemplateCategory ? (string) $row->name : null,
                'archived' => $row instanceof WorkTemplateCategory ? $row->isArchived() : null,
                'missing' => ! $row instanceof WorkTemplateCategory,
            ];
        }

        $lines = $template->lines
            ->sortBy([
                ['position', 'asc'],
                ['id', 'asc'],
            ])
            ->values()
            ->map(fn (WorkTemplateLine $line): array => [
                'id' => (int) $line->id,
                'position' => (int) $line->position,
                'type' => $line->type->value,
                'description' => (string) $line->description,
                'quantity' => number_format((float) $line->quantity, 2, '.', ''),
                'unit_price_cents' => $line->unit_price_cents === null ? null : (int) $line->unit_price_cents,
                'part_cost_cents' => $line->part_cost_cents === null ? null : (int) $line->part_cost_cents,
            ])
            ->all();

        return json_encode([
            'id' => (int) $template->id,
            'lock_version' => (int) ($template->lock_version ?? 0),
            'retired_at' => $template->retired_at?->toJSON(),
            'title' => (string) $template->title,
            'description' => $template->description,
            'internal_note' => $template->internal_note,
            'recommendation_intent' => $template->recommendationIntent()?->value,
            'recommendation_priority' => $template->recommendationPriority()?->value,
            'information_only' => $template->isInformationOnly(),
            'category_id' => $template->category_id !== null ? (int) $template->category_id : null,
            'category' => $category,
            'lines' => $lines,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
