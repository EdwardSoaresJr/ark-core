<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RepairOrderLineType;
use App\Ark\Runtime\Authorization\CannedJobCatalogAccess;
use App\Models\User;
use Illuminate\Support\Facades\DB;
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

        return DB::transaction(function () use ($payload): WorkTemplate {
            $position = ((int) WorkTemplate::query()->max('position')) + 1;
            $template = WorkTemplate::query()->create([
                'title' => $payload['title'],
                'description' => $payload['description'] ?? null,
                'internal_note' => $payload['internal_note'] ?? null,
                'recommendation_intent' => $payload['recommendation_intent'],
                'recommendation_priority' => $payload['recommendation_priority'],
                'information_only' => $payload['information_only'],
                'position' => max(1, $position),
            ]);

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

        return DB::transaction(function () use ($workTemplate, $payload, $actor): WorkTemplate {
            $template = WorkTemplate::query()->whereKey($workTemplate->id)->lockForUpdate()->firstOrFail();
            $lines = $template->lines()->lockForUpdate()->get()->keyBy('id');

            $this->assertFreshToken($template, $payload['updated_at'] ?? null, $payload['lock_version'] ?? null);

            $submittedIds = [];
            foreach ($payload['lines'] as $row) {
                if (! array_key_exists('id', $row) || $row['id'] === null || $row['id'] === '') {
                    continue;
                }

                $id = (int) $row['id'];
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

            $template->update([
                'title' => $payload['title'],
                'description' => $payload['description'] ?? null,
                'internal_note' => $payload['internal_note'] ?? null,
                'recommendation_intent' => $payload['recommendation_intent'],
                'recommendation_priority' => $payload['recommendation_priority'],
                'information_only' => $payload['information_only'],
            ]);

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

                $line = $lines->get((int) $row['id']);
                $this->reconcileLine($line, $row, $position, $actor);
                $keep[] = $line->id;
            }

            $template->lines()->whereNotIn('id', $keep === [] ? [0] : $keep)->delete();

            $template->increment('lock_version');

            return $template->fresh('lines');
        });
    }

    public function duplicate(WorkTemplate $source, User $actor): WorkTemplate
    {
        abort_unless(CannedJobCatalogAccess::canCreate($actor), 403);
        $source->loadMissing('lines');
        $copyMoney = CannedJobCatalogAccess::canPrice($actor);

        return DB::transaction(function () use ($source, $copyMoney): WorkTemplate {
            $copy = WorkTemplate::query()->create([
                'title' => $source->title.' (copy)',
                'description' => $source->description,
                'internal_note' => $source->internal_note,
                'recommendation_intent' => $source->recommendationIntent()?->value,
                'recommendation_priority' => $source->recommendationPriority()?->value,
                'information_only' => $source->isInformationOnly(),
                'position' => ((int) WorkTemplate::query()->max('position')) + 1,
            ]);

            foreach ($source->lines as $line) {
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
            ? $this->dollarsToCents($row['unit_price'] ?? null)
            : null;
        $partCostCents = $type->isPart()
            ? $this->dollarsToCents($row['part_cost'] ?? null)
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
        $blank = $raw === null || trim((string) $raw) === '';
        $submitted = $blank ? null : $this->dollarsToCents($raw);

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

        if ((int) $lockVersion !== (int) $template->lock_version) {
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

    private function dollarsToCents(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }

        $normalized = preg_replace('/[^0-9.]/', '', str_replace(',', '', trim((string) $raw))) ?? '';

        if ($normalized === '' || ! is_numeric($normalized)) {
            return null;
        }

        return (int) round(((float) $normalized) * 100);
    }
}
