<?php

use App\Ark\Operations\WorkTemplates\WorkTemplateCategory;
use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use App\Ark\Runtime\Database\SchemaPresence;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        SchemaPresence::flush();

        if (Schema::hasTable('work_template_categories')) {
            $this->resequencePositions();
            $this->ensureUniquePositionIndex();
            WorkTemplateCategoryCatalog::seedDefaults();
        }

        if (Schema::hasTable('work_templates') && Schema::hasTable('work_template_categories')) {
            if (! Schema::hasColumn('work_templates', 'category_id')) {
                Schema::table('work_templates', function (Blueprint $table): void {
                    $table->unsignedBigInteger('category_id')->nullable();
                });
            }

            $this->ensureCategoryColumnConstraints();
        }

        SchemaPresence::flush();
    }

    public function down(): void
    {
        if (! Schema::hasTable('work_template_categories')) {
            return;
        }

        $indexes = collect(Schema::getIndexes('work_template_categories'))->pluck('name');
        if ($indexes->contains('work_tpl_cat_position_unique')) {
            Schema::table('work_template_categories', function (Blueprint $table): void {
                $table->dropUnique('work_tpl_cat_position_unique');
            });
        }
    }

    private function resequencePositions(): void
    {
        $rows = WorkTemplateCategory::query()
            ->orderBy('position')
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        $offset = ((int) $rows->max('position')) + $rows->count() + 1;
        foreach ($rows as $index => $category) {
            DB::table('work_template_categories')->where('id', $category->id)->update([
                'position' => $offset + $index,
            ]);
        }
        foreach ($rows as $index => $category) {
            DB::table('work_template_categories')->where('id', $category->id)->update([
                'position' => $index + 1,
            ]);
        }
    }

    private function ensureUniquePositionIndex(): void
    {
        $indexes = collect(Schema::getIndexes('work_template_categories'));
        $hasUnique = $indexes->contains(function (array $index): bool {
            return ($index['name'] ?? '') === 'work_tpl_cat_position_unique'
                || (($index['unique'] ?? false) && ($index['columns'] ?? []) === ['position']);
        });

        if ($hasUnique) {
            return;
        }

        Schema::table('work_template_categories', function (Blueprint $table): void {
            $table->unique('position', 'work_tpl_cat_position_unique');
        });
    }

    private function ensureCategoryColumnConstraints(): void
    {
        $indexes = collect(Schema::getIndexes('work_templates'));
        $hasIndex = $indexes->contains(function (array $index): bool {
            return ($index['name'] ?? '') === 'work_tpl_category_idx'
                || in_array('category_id', $index['columns'] ?? [], true);
        });

        if (! $hasIndex) {
            Schema::table('work_templates', function (Blueprint $table): void {
                $table->index('category_id', 'work_tpl_category_idx');
            });
        }

        $foreignKeys = collect(Schema::getForeignKeys('work_templates'));
        $hasForeign = $foreignKeys->contains(function (array $foreign): bool {
            return in_array('category_id', $foreign['columns'] ?? [], true);
        });

        if ($hasForeign) {
            return;
        }

        $orphans = DB::table('work_templates')
            ->whereNotNull('category_id')
            ->whereNotIn('category_id', DB::table('work_template_categories')->select('id'))
            ->exists();

        if ($orphans) {
            throw new RuntimeException(
                'Canned job category recovery stopped: work_templates.category_id has values that do not match work_template_categories. Restore the category table, clear orphan category_id values, then rerun this migration. Reviewed category selections must not be discarded silently.',
            );
        }

        Schema::table('work_templates', function (Blueprint $table): void {
            $table->foreign('category_id', 'work_tpl_category_fk')
                ->references('id')
                ->on('work_template_categories')
                ->restrictOnDelete();
        });
    }
};
