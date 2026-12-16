<?php

use App\Ark\Operations\WorkTemplates\WorkTemplateCategoryCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('work_template_categories')) {
            Schema::create('work_template_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('key', 64);
                $table->string('name', 80);
                $table->string('name_normalized', 80);
                $table->unsignedInteger('position')->default(0);
                $table->timestamp('archived_at')->nullable();
                $table->boolean('is_system')->default(false);
                $table->timestamps();

                $table->unique('key', 'work_tpl_cat_key_unique');
                $table->unique('name_normalized', 'work_tpl_cat_name_unique');
                $table->index(['archived_at', 'position'], 'work_tpl_cat_active_pos_idx');
            });
        }

        if (Schema::hasTable('work_templates') && ! Schema::hasColumn('work_templates', 'category_id')) {
            Schema::table('work_templates', function (Blueprint $table): void {
                $table->unsignedBigInteger('category_id')->nullable()->after('position');
                $table->index('category_id', 'work_tpl_category_idx');
                $table->foreign('category_id', 'work_tpl_category_fk')
                    ->references('id')
                    ->on('work_template_categories')
                    ->restrictOnDelete();
            });
        }

        if (Schema::hasTable('work_template_categories')) {
            WorkTemplateCategoryCatalog::seedDefaults();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('work_templates') && Schema::hasColumn('work_templates', 'category_id')) {
            Schema::table('work_templates', function (Blueprint $table): void {
                $table->dropForeign('work_tpl_category_fk');
                $table->dropIndex('work_tpl_category_idx');
                $table->dropColumn('category_id');
            });
        }

        Schema::dropIfExists('work_template_categories');
    }
};
