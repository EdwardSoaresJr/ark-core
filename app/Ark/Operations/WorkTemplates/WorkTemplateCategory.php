<?php

namespace App\Ark\Operations\WorkTemplates;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkTemplateCategory extends Model
{
    protected $fillable = [
        'key',
        'name',
        'name_normalized',
        'position',
        'archived_at',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'archived_at' => 'datetime',
            'is_system' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WorkTemplateCategory $category): void {
            $category->name = trim((string) $category->name);
            $category->name_normalized = WorkTemplateCategoryCatalog::normalizeName($category->name);

            if ($category->exists && $category->isDirty('key')) {
                $category->key = $category->getOriginal('key');
            }
        });
    }

    public function templates(): HasMany
    {
        return $this->hasMany(WorkTemplate::class, 'category_id');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('name')->orderBy('id');
    }
}
