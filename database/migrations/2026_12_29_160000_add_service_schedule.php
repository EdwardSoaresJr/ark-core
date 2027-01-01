<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_settings', function (Blueprint $table) {
            if (! Schema::hasColumn('shop_settings', 'service_operation_mode')) {
                $table->string('service_operation_mode', 32)->default('shop');
            }
            if (! Schema::hasColumn('shop_settings', 'service_travel_buffer_minutes')) {
                $table->unsignedInteger('service_travel_buffer_minutes')->default(0);
            }
        });

        if (! Schema::hasTable('service_trucks')) {
            Schema::create('service_trucks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shop_settings_id')->constrained('shop_settings')->cascadeOnDelete();
                $table->string('name', 120);
                $table->boolean('is_active')->default(true);
                $table->boolean('accepts_scheduled_work')->default(true);
                $table->unsignedInteger('travel_buffer_minutes')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('schedule_blocks')) {
            Schema::create('schedule_blocks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('shop_settings_id')->constrained('shop_settings')->cascadeOnDelete();
                $table->string('resource_type', 16);
                $table->unsignedBigInteger('resource_id');
                $table->timestamp('starts_at');
                $table->timestamp('ends_at');
                $table->string('reason', 255)->nullable();
                $table->timestamps();
                $table->index(['resource_type', 'resource_id', 'starts_at'], 'schedule_blocks_resource_start');
            });
        }

        Schema::table('appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('appointments', 'service_truck_id')) {
                $table->foreignId('service_truck_id')->nullable()->constrained('service_trucks')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            if (Schema::hasColumn('appointments', 'service_truck_id')) {
                $table->dropConstrainedForeignId('service_truck_id');
            }
        });

        Schema::dropIfExists('schedule_blocks');
        Schema::dropIfExists('service_trucks');

        Schema::table('shop_settings', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('shop_settings', 'service_operation_mode') ? 'service_operation_mode' : null,
                Schema::hasColumn('shop_settings', 'service_travel_buffer_minutes') ? 'service_travel_buffer_minutes' : null,
            ]));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
