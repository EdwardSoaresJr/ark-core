<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Runtime\Database\SchemaPresence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Shop-local canned-job categories. Organizational only.
 */
final class WorkTemplateCategoryCatalog
{
    public const RESERVED_KEYS = ['all', 'uncategorized'];

    public const KEY_MAX_LENGTH = 64;

    public const LOCK_VERSION_MAX = 4294967295;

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

            $position = $default['position'];
            if (WorkTemplateCategory::query()->where('position', $position)->exists()) {
                $position = ((int) WorkTemplateCategory::query()->max('position')) + 1;
            }

            WorkTemplateCategory::query()->create([
                'key' => $default['key'],
                'name' => self::availableSeedName($default['name'], $default['key']),
                'position' => max(1, $position),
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
     * @return Collection<int, WorkTemplateCategory>
     */
    public static function lockCategories(array $categoryIds): Collection
    {
        $ids = [];
        foreach ($categoryIds as $id) {
            if ($id === null || $id === '') {
                continue;
            }
            $ids[] = self::positiveInt($id, 'category_id', 'Choose an existing category.');
        }
        $ids = array_values(array_unique($ids));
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

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function assignmentTransaction(callable $callback): mixed
    {
        $attempts = 0;

        while (true) {
            $attempts++;

            try {
                return DB::transaction($callback);
            } catch (CategoryAssignmentLockRetry) {
                if ($attempts >= 3) {
                    abort(409, 'This canned job changed while the category assignment was being saved. Try again.');
                }
            }
        }
    }

    /**
     * @param  Collection<int, WorkTemplateCategory>  $locked
     * @param  list<int|string|null>  $requiredIds
     */
    public static function assertLockedCategoryIds(Collection $locked, array $requiredIds): void
    {
        foreach ($requiredIds as $id) {
            if ($id === null || $id === '') {
                continue;
            }

            $parsed = self::positiveInt($id, 'category_id', 'Choose an existing category.');
            if ($locked->has($parsed)) {
                continue;
            }

            if (! WorkTemplateCategory::query()->whereKey($parsed)->exists()) {
                throw ValidationException::withMessages([
                    'category_id' => 'Choose an existing category.',
                ]);
            }

            throw new CategoryAssignmentLockRetry;
        }
    }

    public static function nextKey(string $name, int $attemptLimit = 100000): string
    {
        $base = Str::slug(self::normalizeName($name), '_');
        $base = trim(preg_replace('/_+/', '_', $base) ?? $base, '_');
        if ($base === '' || in_array($base, self::RESERVED_KEYS, true)) {
            $base = 'category';
        }

        $base = rtrim(substr($base, 0, self::KEY_MAX_LENGTH - 11), '_');
        if ($base === '' || in_array($base, self::RESERVED_KEYS, true)) {
            $base = 'category';
        }

        $key = substr($base, 0, self::KEY_MAX_LENGTH);
        $suffix = 2;
        while (
            in_array($key, self::RESERVED_KEYS, true)
            || WorkTemplateCategory::query()->where('key', $key)->exists()
        ) {
            if ($suffix > $attemptLimit) {
                throw ValidationException::withMessages([
                    'name' => 'A category key could not be reserved. Try a different name.',
                ]);
            }

            $suffixText = '_'.$suffix;
            $key = rtrim(substr($base, 0, self::KEY_MAX_LENGTH - strlen($suffixText)), '_').$suffixText;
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

        if (self::isKeyConstraint($exception)) {
            throw ValidationException::withMessages([
                'name' => 'A category key could not be reserved. Try a different name.',
            ]);
        }

        if (self::isNameConstraint($exception)) {
            throw ValidationException::withMessages([
                'name' => 'A category with that name already exists.',
            ]);
        }

        throw $exception;
    }

    public static function isKeyConstraint(QueryException $exception): bool
    {
        if (! self::isUniqueConstraint($exception)) {
            return false;
        }

        $message = strtolower($exception->getMessage());

        return str_contains($message, 'work_tpl_cat_key_unique')
            || str_contains($message, 'work_template_categories.key');
    }

    public static function isNameConstraint(QueryException $exception): bool
    {
        if (! self::isUniqueConstraint($exception) || self::isKeyConstraint($exception)) {
            return false;
        }

        $message = strtolower($exception->getMessage());

        return str_contains($message, 'work_tpl_cat_name_unique')
            || str_contains($message, 'work_template_categories.name_normalized');
    }

    public static function nullableId(mixed $raw): ?int
    {
        if ($raw === null || $raw === '' || $raw === 'uncategorized') {
            return null;
        }

        return self::positiveInt($raw, 'category_id', 'Choose an existing category.');
    }

    public static function positiveInt(mixed $raw, string $field, string $message, int $max = PHP_INT_MAX): int
    {
        if (is_bool($raw) || is_array($raw) || is_object($raw) || is_float($raw) || $raw === null) {
            throw ValidationException::withMessages([$field => $message]);
        }

        if (is_int($raw)) {
            if ($raw < 1 || $raw > $max) {
                throw ValidationException::withMessages([$field => $message]);
            }

            return $raw;
        }

        if (! is_string($raw)) {
            throw ValidationException::withMessages([$field => $message]);
        }

        $value = trim($raw);
        if ($value === '' || preg_match('/^[1-9][0-9]*$/', $value) !== 1) {
            throw ValidationException::withMessages([$field => $message]);
        }

        if (strlen($value) > strlen((string) $max)) {
            throw ValidationException::withMessages([$field => $message]);
        }

        $parsed = (int) $value;
        if ($parsed < 1 || $parsed > $max || (string) $parsed !== $value) {
            throw ValidationException::withMessages([$field => $message]);
        }

        return $parsed;
    }

    public static function lockVersion(mixed $raw): int
    {
        return self::positiveInt(
            $raw,
            'lock_version',
            'Each selected canned job needs a current version.',
            self::LOCK_VERSION_MAX,
        );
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

    /**
     * Lock every category row by ascending id. Category lifecycle writes that can
     * touch more than one category use this order. Assignment locks the involved
     * category ids in the same ascending-id order, then templates, then lines.
     *
     * @return Collection<int, WorkTemplateCategory>
     */
    public static function lockAllCategories(): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        return WorkTemplateCategory::query()
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, WorkTemplateCategory>  $locked
     */
    public static function resequenceLocked(Collection $locked): void
    {
        $ordered = $locked->sortBy([
            ['position', 'asc'],
            ['name', 'asc'],
            ['id', 'asc'],
        ])->values();

        $positions = $ordered->map(fn (WorkTemplateCategory $category): int => (int) $category->position)->all();
        $expected = $ordered->isEmpty() ? [] : range(1, $ordered->count());
        if ($positions === $expected) {
            return;
        }

        $offset = ((int) $ordered->max('position')) + $ordered->count() + 1;
        foreach ($ordered as $index => $category) {
            $category->forceFill(['position' => $offset + $index])->save();
        }
        foreach ($ordered as $index => $category) {
            $category->forceFill(['position' => $index + 1])->save();
        }
    }

    public static function lockTemplates(array $ids): Collection
    {
        $ids = array_values(array_unique(array_map(
            static fn (mixed $id): int => self::positiveInt($id, 'ids', 'One or more selected canned jobs could not be updated.'),
            $ids,
        )));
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

    private static function availableSeedName(string $name, string $key): string
    {
        $candidate = $name;
        $suffix = 2;
        while (WorkTemplateCategory::query()->where('name_normalized', self::normalizeName($candidate))->exists()) {
            $tail = ' ('.$key.($suffix > 2 ? ' '.$suffix : '').')';
            $candidate = rtrim(substr($name, 0, max(1, 80 - strlen($tail)))).$tail;
            $suffix++;
            if ($suffix > 50) {
                throw ValidationException::withMessages([
                    'name' => 'A default category name could not be reserved. Rename the colliding category, then rerun category recovery.',
                ]);
            }
        }

        return $candidate;
    }
}

/**
 * Raised inside an assignment transaction when a locked template's category
 * identity changed after the category lock set was chosen. The transaction
 * rolls back before any write, then the caller retries with a fresh preview.
 */
final class CategoryAssignmentLockRetry extends RuntimeException {}
