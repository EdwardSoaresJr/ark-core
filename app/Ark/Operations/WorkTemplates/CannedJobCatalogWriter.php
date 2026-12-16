<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Identity-safe canned-job writes. Updates reconcile by work_template_lines.id.
 */
final class CannedJobCatalogWriter
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload, User $actor): WorkTemplate
    {
        abort_unless(CannedJobCatalogAccess::canCreate($actor), 403);
        $this->assertCreateMoneyAllowed($payload['lines'], $actor);
        CatalogMoney::assertLines($payload['lines']);

        return WorkTemplateCategoryCatalog::assignmentTransaction(function () use ($payload): WorkTemplate {
            $categoryId = WorkTemplateCategoryCatalog::resolveNewAssignment($payload['category_id'] ?? null);
            $position = ((int) WorkTemplate::query()->max('position')) + 1;
            $attributes = [
                'title' => $payload['title'],
                'description' => $payload['description'] ?? null,
                'internal_note' => $payload['internal_note'] ?? null,
                'recommendation_intent' => $payload['recommendation_intent'],
                'recommendation_priority' => $payload['recommendation_priority'],
                'information_only' => $payload['information_only'],
                'position' => max(1, $position),
            ];
            if (WorkTemplateCategoryCatalog::schemaReady()) {
                $attributes['category_id'] = $categoryId;
            }
            $template = WorkTemplate::query()->create($attributes);

            foreach (array_values($payload['lines']) as $index => $row) {
                $this->insertLine($template, $row, $index + 1);
            }

            return $template->fresh('lines');
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(WorkTemplate $workTemplate, array $payload, User $actor): WorkTemplate
    {
        abort_unless(CannedJobCatalogAccess::canManage($actor), 403);

        CatalogMoney::assertLines($payload['lines']);

        return WorkTemplateCategoryCatalog::assignmentTransaction(function () use ($workTemplate, $payload, $actor): WorkTemplate {
            $preview = WorkTemplate::query()->whereKey($workTemplate->id)->firstOrFail();
            $submittedCategory = array_key_exists('category_id', $payload);
            $submittedCategoryId = $submittedCategory
                ? WorkTemplateCategoryCatalog::nullableId($payload['category_id'] ?? null)
                : null;
            $lockedCategories = WorkTemplateCategoryCatalog::lockCategories([
                $preview->category_id,
                $submittedCategoryId,
            ]);

            $template = WorkTemplate::query()->whereKey($workTemplate->id)->lockForUpdate()->firstOrFail();
            $lines = $template->lines()->lockForUpdate()->get()->keyBy('id');

            WorkTemplateCategoryCatalog::assertLockedCategoryIds($lockedCategories, [
                $template->category_id,
                $submittedCategoryId,
            ]);

            $this->assertFreshToken($template, $payload['updated_at'] ?? null, $payload['lock_version'] ?? null);

            $categoryId = WorkTemplateCategoryCatalog::resolveExistingAssignment(
                $template,
                $payload['category_id'] ?? null,
                $submittedCategory,
            );

            $submittedIds = [];
            foreach ($payload['lines'] as $row) {
                if (! array_key_exists('id', $row) || $row['id'] === null || $row['id'] === '') {
                    continue;
                }

                $id = WorkTemplateCategoryCatalog::positiveInt(
                    $row['id'],
                    'lines',
                    'Each canned job line needs a valid identity.',
                );
                if (in_array($id, $submittedIds, true)) {
                    throw ValidationException::withMessages([
                        'lines' => 'Each canned job line may appear only once.',
                    ]);
                }
                $submittedIds[] = $id;

                if (! $lines->has($id)) {
                    abort(403);
                }
            }

            $attributes = [
                'title' => $payload['title'],
                'description' => $payload['description'] ?? null,
                'internal_note' => $payload['internal_note'] ?? null,
                'recommendation_intent' => $payload['recommendation_intent'],
                'recommendation_priority' => $payload['recommendation_priority'],
                'information_only' => $payload['information_only'],
            ];
            if (WorkTemplateCategoryCatalog::schemaReady()) {
                $attributes['category_id'] = $categoryId;
            }
            $template->update($attributes);

            $keep = [];
            foreach (array_values($payload['lines']) as $index => $row) {
                $position = $index + 1;
                $hasId = array_key_exists('id', $row) && $row['id'] !== null && $row['id'] !== '';

                if (! $hasId) {
                    $this->assertNewLineMoneyAllowed($row, $actor);
                    $created = $this->insertLine($template, $row, $position);
                    $keep[] = $created->id;

                    continue;
                }

                $line = $lines->get(WorkTemplateCategoryCatalog::positiveInt(
                    $row['id'],
                    'lines',
                    'Each canned job line needs a valid identity.',
                ));
                $this->reconcileLine($line, $row, $position, $actor);
                $keep[] = $line->id;
            }

            $template->lines()->whereNotIn('id', $keep === [] ? [0] : $keep)->delete();

            $template->increment('lock_version');

            return $template->fresh('lines');
        });
    }

    public function duplicate(
        WorkTemplate $source,
        User $actor,
        ?int $expectedLockVersion = null,
        ?string $expectedUpdatedAt = null,
        mixed $categoryId = null,
        bool $categorySubmitted = false,
    ): WorkTemplate {
        abort_unless(CannedJobCatalogAccess::canCreate($actor), 403);
        $copyMoney = CannedJobCatalogAccess::canPrice($actor);

        return WorkTemplateCategoryCatalog::assignmentTransaction(function () use ($source, $copyMoney, $expectedLockVersion, $expectedUpdatedAt, $categoryId, $categorySubmitted): WorkTemplate {
            $preview = WorkTemplate::query()->whereKey($source->id)->firstOrFail();
            $sourceCategory = null;
            if (WorkTemplateCategoryCatalog::schemaReady()) {
                $preview->loadMissing('category');
                $sourceCategory = $preview->category;
            }
            $intended = $categorySubmitted
                ? WorkTemplateCategoryCatalog::nullableId($categoryId)
                : WorkTemplateCategoryCatalog::defaultDuplicateCategory($sourceCategory);
            $lockedCategories = WorkTemplateCategoryCatalog::lockCategories([
                WorkTemplateCategoryCatalog::schemaReady() ? $preview->category_id : null,
                $intended,
            ]);

            $locked = WorkTemplate::query()->whereKey($source->id)->lockForUpdate()->firstOrFail();
            $lines = $locked->lines()->orderBy('position')->lockForUpdate()->get();

            WorkTemplateCategoryCatalog::assertLockedCategoryIds($lockedCategories, [
                WorkTemplateCategoryCatalog::schemaReady() ? $locked->category_id : null,
                $intended,
            ]);

            if ($expectedLockVersion !== null) {
                abort_unless((int) $locked->lock_version === $expectedLockVersion, 403);
                abort_unless($locked->updated_at?->toJSON() === $expectedUpdatedAt, 403);
            }

            $lockedCategory = null;
            if (WorkTemplateCategoryCatalog::schemaReady()) {
                $locked->loadMissing('category');
                $lockedCategory = $locked->category;
            }
            $resolvedCategory = $categorySubmitted
                ? WorkTemplateCategoryCatalog::resolveNewAssignment($categoryId)
                : WorkTemplateCategoryCatalog::defaultDuplicateCategory($lockedCategory);

            $attributes = [
                'title' => $locked->title.' (copy)',
                'description' => $locked->description,
                'internal_note' => $locked->internal_note,
                'recommendation_intent' => $locked->recommendationIntent()?->value,
                'recommendation_priority' => $locked->recommendationPriority()?->value,
                'information_only' => $locked->isInformationOnly(),
                'position' => ((int) WorkTemplate::query()->max('position')) + 1,
            ];
            if (WorkTemplateCategoryCatalog::schemaReady()) {
                $attributes['category_id'] = $resolvedCategory;
            }
            $copy = WorkTemplate::query()->create($attributes);

            foreach ($lines as $line) {
                $copy->lines()->create([
                    'type' => $line->type,
                    'description' => $line->description,
                    'quantity' => $line->quantity,
                    'unit_price_cents' => $copyMoney ? $line->unit_price_cents : null,
                    'part_cost_cents' => $copyMoney ? $line->part_cost_cents : null,
                    'position' => $line->position,
                ]);
            }

            return $copy->fresh('lines');
        });
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    public function assertCreateMoneyAllowed(array $lines, User $actor): void
    {
        if (CannedJobCatalogAccess::canPrice($actor)) {
            return;
        }

        foreach ($lines as $row) {
            if ($this->moneyFieldIsNonBlank($row, 'unit_price') || $this->moneyFieldIsNonBlank($row, 'part_cost')) {
                abort(403);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function insertLine(WorkTemplate $template, array $row, int $position): WorkTemplateLine
    {
        $type = RepairOrderLineType::from($row['type']);
        $quantity = isset($row['quantity']) && $row['quantity'] !== ''
            ? (string) $row['quantity']
            : '1.00';

        $unitPriceCents = $this->usesUnitPrice($type)
            ? CatalogMoney::centsOrNull($row['unit_price'] ?? null, 'unit_price')
            : null;
        $partCostCents = $type->isPart()
            ? CatalogMoney::centsOrNull($row['part_cost'] ?? null, 'part_cost')
            : null;

        return $template->lines()->create([
            'type' => $type,
            'description' => trim((string) $row['description']),
            'quantity' => $quantity,
            'unit_price_cents' => $unitPriceCents,
            'part_cost_cents' => $partCostCents,
            'position' => $position,
        ]);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function reconcileLine(WorkTemplateLine $line, array $row, int $position, User $actor): void
    {
        $type = RepairOrderLineType::from($row['type']);
        $quantity = isset($row['quantity']) && $row['quantity'] !== ''
            ? (string) $row['quantity']
            : '1.00';

        $unitPrice = $this->resolvedMoney(
            $line,
            $row,
            'unit_price',
            'unit_price_cents',
            $this->usesUnitPrice($type),
            $actor,
        );
        $partCost = $this->resolvedMoney(
            $line,
            $row,
            'part_cost',
            'part_cost_cents',
            $type->isPart(),
            $actor,
        );

        if ($line->type !== $type && ! CannedJobCatalogAccess::canPrice($actor)) {
            if ($line->part_cost_cents !== null && ! $type->isPart()) {
                abort(403);
            }
            if ($line->unit_price_cents !== null && ! $this->usesUnitPrice($type)) {
                abort(403);
            }
        }

        $line->forceFill([
            'type' => $type,
            'description' => trim((string) $row['description']),
            'quantity' => $quantity,
            'unit_price_cents' => $unitPrice,
            'part_cost_cents' => $partCost,
            'position' => $position,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function resolvedMoney(
        WorkTemplateLine $line,
        array $row,
        string $field,
        string $column,
        bool $applies,
        User $actor,
    ): ?int {
        $stored = $line->{$column};
        $stored = $stored === null ? null : (int) $stored;

        if (! $applies) {
            if ($stored !== null && ! CannedJobCatalogAccess::canPrice($actor)) {
                abort(403);
            }

            return CannedJobCatalogAccess::canPrice($actor) ? null : $stored;
        }

        $present = array_key_exists($field, $row);
        if (! $present) {
            return $stored;
        }

        $raw = $row[$field];
        $blank = CatalogMoney::isBlank($raw);
        $submitted = $blank ? null : CatalogMoney::centsOrNull($raw, $field);

        if (! CannedJobCatalogAccess::canPrice($actor)) {
            if ($blank && $stored !== null) {
                abort(403);
            }
            if ($submitted !== $stored) {
                abort(403);
            }

            return $stored;
        }

        return $submitted;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function assertNewLineMoneyAllowed(array $row, User $actor): void
    {
        if (CannedJobCatalogAccess::canPrice($actor)) {
            return;
        }

        if ($this->moneyFieldIsNonBlank($row, 'unit_price') || $this->moneyFieldIsNonBlank($row, 'part_cost')) {
            abort(403);
        }
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function moneyFieldIsNonBlank(array $row, string $field): bool
    {
        if (! array_key_exists($field, $row)) {
            return false;
        }

        return trim((string) ($row[$field] ?? '')) !== '';
    }

    private function assertFreshToken(WorkTemplate $template, mixed $token, mixed $lockVersion): void
    {
        if (! is_string($token) || trim($token) === '') {
            throw ValidationException::withMessages([
                'updated_at' => 'This canned job is missing a concurrency token.',
            ]);
        }

        $current = $template->updated_at?->toJSON();
        if ($current === null || $token !== $current) {
            abort(409);
        }

        $parsedVersion = is_int($lockVersion)
            ? $lockVersion
            : WorkTemplateCategoryCatalog::lockVersion($lockVersion);
        if ($parsedVersion !== (int) $template->lock_version) {
            abort(409);
        }
    }

    private function usesUnitPrice(RepairOrderLineType $type): bool
    {
        return in_array($type, [
            RepairOrderLineType::Labor,
            RepairOrderLineType::Part,
            RepairOrderLineType::Fee,
        ], true);
    }
}
