<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Runtime\Database\SchemaPresence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Shop-local canned-job categories. Organizational only.
 */
final class WorkTemplateCategoryCatalog
{
    public const RESERVED_KEYS = ['all', 'uncategorized'];

    /**
     * @return list<array{key: string, name: string, position: int}>
     */
    public static function defaults(): array
    {
        return [
            ['key' => 'diagnostics', 'name' => 'Diagnostics', 'position' => 1],
            ['key' => 'maintenance', 'name' => 'Maintenance', 'position' => 2],
            ['key' => 'brakes', 'name' => 'Brakes', 'position' => 3],
            ['key' => 'steering_suspension', 'name' => 'Steering & Suspension', 'position' => 4],
            ['key' => 'engine_mechanical', 'name' => 'Engine & Mechanical', 'position' => 5],
            ['key' => 'electrical', 'name' => 'Electrical', 'position' => 6],
            ['key' => 'heating_ac', 'name' => 'Heating & A/C', 'position' => 7],
            ['key' => 'cooling_system', 'name' => 'Cooling System', 'position' => 8],
            ['key' => 'transmission_drivetrain', 'name' => 'Transmission & Drivetrain', 'position' => 9],
            ['key' => 'tires_wheels', 'name' => 'Tires & Wheels', 'position' => 10],
            ['key' => 'exhaust_emissions', 'name' => 'Exhaust & Emissions', 'position' => 11],
            ['key' => 'other', 'name' => 'Other', 'position' => 12],
        ];
    }

    public static function schemaReady(): bool
    {
        return SchemaPresence::hasTable('work_template_categories')
            && SchemaPresence::hasColumn('work_templates', 'category_id');
    }

    public static function tableReady(): bool
    {
        return SchemaPresence::hasTable('work_template_categories');
    }

    public static function columnReady(): bool
    {
        return SchemaPresence::hasColumn('work_templates', 'category_id');
    }

    public static function normalizeName(string $name): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($name)) ?? trim($name);

        return mb_strtolower($collapsed);
    }

    public static function seedDefaults(): void
    {
        if (! self::tableReady()) {
            return;
        }

        foreach (self::defaults() as $default) {
            $exists = WorkTemplateCategory::query()->where('key', $default['key'])->exists();
            if ($exists) {
                continue;
            }

            WorkTemplateCategory::query()->create([
                'key' => $default['key'],
                'name' => $default['name'],
                'position' => $default['position'],
                'is_system' => true,
            ]);
        }
    }

    public static function assertSchemaForMutation(?int $categoryId): void
    {
        if (self::schemaReady()) {
            return;
        }

        if ($categoryId !== null) {
            throw ValidationException::withMessages([
                'category_id' => 'Categories are not available on this shop yet. The selected category was not saved.',
            ]);
        }
    }

    public static function lockCategory(?int $categoryId): ?WorkTemplateCategory
    {
        if ($categoryId === null || ! self::schemaReady()) {
            return null;
        }

        return self::lockCategories([$categoryId])->get($categoryId);
    }

    /**
     * @param  list<int|null>  $categoryIds
     * @return \Illuminate\Support\Collection<int, WorkTemplateCategory>
     */
    public static function lockCategories(array $categoryIds): \Illuminate\Support\Collection
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $categoryIds),
            static fn (int $id): bool => $id > 0,
        )));
        sort($ids);

        if ($ids === [] || ! self::schemaReady()) {
            return collect();
        }

        return WorkTemplateCategory::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    public static function resolveNewAssignment(mixed $raw): ?int
    {
        $categoryId = self::nullableId($raw);
        self::assertSchemaForMutation($categoryId);

        if ($categoryId === null) {
            return null;
        }

        $category = self::lockCategory($categoryId);
        if ($category === null) {
            throw ValidationException::withMessages([
                'category_id' => 'Choose an existing category.',
            ]);
        }

        if ($category->isArchived()) {
            throw ValidationException::withMessages([
                'category_id' => 'That category is archived. Choose an active category or leave the job uncategorized.',
            ]);
        }

        return (int) $category->id;
    }

    public static function resolveExistingAssignment(WorkTemplate $template, mixed $raw, bool $submitted): ?int
    {
        if (! $submitted) {
            return self::schemaReady() ? ($template->category_id !== null ? (int) $template->category_id : null) : null;
        }

        $categoryId = self::nullableId($raw);
        self::assertSchemaForMutation($categoryId);

        if ($categoryId === null) {
            return null;
        }

        $category = self::lockCategory($categoryId);
        if ($category === null) {
            throw ValidationException::withMessages([
                'category_id' => 'Choose an existing category.',
            ]);
        }

        $current = $template->category_id !== null ? (int) $template->category_id : null;
        if ($category->isArchived() && $current !== (int) $category->id) {
            throw ValidationException::withMessages([
                'category_id' => 'That category is archived. Keep the current category, choose an active category, or move the job to Uncategorized.',
            ]);
        }

        return (int) $category->id;
    }

    public static function defaultDuplicateCategory(?WorkTemplateCategory $source): ?int
    {
        if (! self::schemaReady() || $source === null || $source->isArchived()) {
            return null;
        }

        return (int) $source->id;
    }

    public static function nextKey(string $name): string
    {
        $base = Str::slug(self::normalizeName($name), '_');
        if ($base === '' || in_array($base, self::RESERVED_KEYS, true)) {
            $base = 'category';
        }

        $key = $base;
        $suffix = 2;
        while (
            in_array($key, self::RESERVED_KEYS, true)
            || WorkTemplateCategory::query()->where('key', $key)->exists()
        ) {
            $key = $base.'_'.$suffix;
            $suffix++;
        }

        return $key;
    }

    public static function assertNameAvailable(string $name, ?int $ignoreId = null): void
    {
        $normalized = self::normalizeName($name);
        if ($normalized === '') {
            throw ValidationException::withMessages([
                'name' => 'Enter a category name.',
            ]);
        }

        $query = WorkTemplateCategory::query()->where('name_normalized', $normalized);
        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => 'A category with that name already exists.',
            ]);
        }
    }

    public static function isUniqueConstraint(QueryException $exception): bool
    {
        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        $driverCode = (int) ($exception->errorInfo[1] ?? 0);

        return $sqlState === '23000' || $driverCode === 1062 || str_contains(strtolower($exception->getMessage()), 'unique');
    }

    public static function rejectDuplicateName(QueryException $exception): never
    {
        if (! self::isUniqueConstraint($exception)) {
            throw $exception;
        }

        throw ValidationException::withMessages([
            'name' => 'A category with that name already exists.',
        ]);
    }

    public static function nullableId(mixed $raw): ?int
    {
        if ($raw === null || $raw === '' || $raw === 'uncategorized') {
            return null;
        }

        if (! is_numeric($raw) || (int) $raw < 1) {
            throw ValidationException::withMessages([
                'category_id' => 'Choose an existing category.',
            ]);
        }

        return (int) $raw;
    }

    /**
     * @return list<WorkTemplateCategory>
     */
    public static function filterOptions(): array
    {
        if (! self::schemaReady()) {
            return [];
        }

        return WorkTemplateCategory::query()->ordered()->get()->all();
    }

    /**
     * @return list<WorkTemplateCategory>
     */
    public static function activeOptions(): array
    {
        if (! self::schemaReady()) {
            return [];
        }

        return WorkTemplateCategory::query()->active()->ordered()->get()->all();
    }

    public static function lockTemplates(array $ids): \Illuminate\Support\Collection
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);

        return WorkTemplate::query()
            ->whereIn('id', $ids === [] ? [0] : $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    public static function touchTemplate(WorkTemplate $template, ?int $categoryId): void
    {
        $template->forceFill([
            'category_id' => $categoryId,
        ])->save();
        $template->increment('lock_version');
    }
}
