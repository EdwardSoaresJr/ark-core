<?php

namespace App\Ark\Operations\WorkTemplates;

use App\Ark\Operations\RepairOrders\RecommendationIntent;
use App\Ark\Operations\RepairOrders\RecommendationIntentCast;
use App\Ark\Operations\RepairOrders\RecommendationPresentation;
use App\Ark\Operations\RepairOrders\RecommendationPriority;
use App\Support\Database\DatabaseDialect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Shop canned-work definition. Authors Repair Actions + lines on apply, then owns nothing.
 */
class WorkTemplate extends Model
{
    protected $fillable = [
        'title',
        'description',
        'internal_note',
        'recommendation_intent',
        'recommendation_priority',
        'information_only',
        'position',
        'category_id',
        'retired_at',
        'lock_version',
    ];

    protected $attributes = [
        'recommendation_intent' => 'maintenance',
        'information_only' => false,
    ];

    protected function casts(): array
    {
        return [
            'retired_at' => 'datetime',
            'position' => 'integer',
            'category_id' => 'integer',
            'lock_version' => 'integer',
            'recommendation_intent' => RecommendationIntentCast::class,
            'recommendation_priority' => RecommendationPriority::class,
            'information_only' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WorkTemplate $template): void {
            if ($template->isInformationOnly()) {
                $template->recommendation_priority = null;
            }
        });
    }

    public function recommendationIntent(): ?RecommendationIntent
    {
        $intent = $this->recommendation_intent;

        return $intent instanceof RecommendationIntent
            ? $intent
            : RecommendationIntent::trySemantic(is_string($intent) ? $intent : null);
    }

    public function recommendationPriority(): ?RecommendationPriority
    {
        $priority = $this->recommendation_priority;

        return $priority instanceof RecommendationPriority
            ? $priority
            : RecommendationPriority::tryFromStored(is_string($priority) ? $priority : null);
    }

    public function isInformationOnly(): bool
    {
        return (bool) $this->information_only;
    }

    public function presentation(): RecommendationPresentation
    {
        if ($this->isInformationOnly()) {
            return RecommendationPresentation::informationOnly();
        }

        $priority = $this->recommendationPriority();

        return $priority instanceof RecommendationPriority
            ? RecommendationPresentation::priority($priority)
            : RecommendationPresentation::unset();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(WorkTemplateLine::class)
            ->orderBy('position')
            ->orderBy('id');
    }

    public function category(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(WorkTemplateCategory::class, 'category_id');
    }

    public function categoryLabel(): string
    {
        if (! WorkTemplateCategoryCatalog::schemaReady() || $this->category_id === null) {
            return 'Uncategorized';
        }

        $category = $this->relationLoaded('category') ? $this->category : $this->category()->first();
        if (! $category instanceof WorkTemplateCategory) {
            return 'Uncategorized';
        }

        return $category->isArchived()
            ? $category->name.' (Archived)'
            : $category->name;
    }

    public function isRetired(): bool
    {
        return $this->retired_at !== null;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('retired_at');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $inner) use ($like): void {
            $inner->whereLike('title', $like)
                ->orWhereLike('description', $like);
        });
    }

    public function scopeLibrarySearch(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return $query->where(function (Builder $inner) use ($like): void {
            $operator = DatabaseDialect::likeOperator($inner);

            $inner->whereRaw("title {$operator} ? ESCAPE '!'", [$like])
                ->orWhereRaw("description {$operator} ? ESCAPE '!'", [$like])
                ->orWhereRaw("internal_note {$operator} ? ESCAPE '!'", [$like])
                ->orWhereHas('lines', function (Builder $lines) use ($like): void {
                    $operator = DatabaseDialect::likeOperator($lines);
                    $lines->whereRaw("description {$operator} ? ESCAPE '!'", [$like]);
                });
        });
    }

    public function retire(): void
    {
        if ($this->retired_at !== null) {
            return;
        }

        $this->forceFill(['retired_at' => now()])->save();
    }

    public function restoreFromRetirement(): void
    {
        $this->forceFill(['retired_at' => null])->save();
    }

    /**
     * @return array{title: string, description: ?string, lines: list<array<string, mixed>>, internal_note: ?string}
     */
    public function previewPayload(): array
    {
        $this->loadMissing('lines');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'internal_note' => $this->internal_note,
            'recommendation_intent' => $this->recommendationIntent()?->value,
            'recommendation_intent_label' => $this->recommendationIntent()?->staffLabel(),
            'recommendation_priority' => $this->recommendationPriority()?->value,
            'information_only' => $this->isInformationOnly(),
            'recommendation_posture' => $this->isInformationOnly()
                ? 'information_only'
                : $this->recommendationPriority()?->value,
            'lines' => $this->lines->map(fn (WorkTemplateLine $line): array => [
                'type' => $line->type->value,
                'type_label' => $line->type->documentLabel(),
                'description' => $line->description,
                'quantity' => (string) $line->quantity,
                'hours' => $line->type->isLabor() ? (string) $line->quantity : null,
            ])->values()->all(),
        ];
    }
}
