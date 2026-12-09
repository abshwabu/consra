<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schedule_baselines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('captured_at');
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'is_active']);
        });

        Schema::create('schedule_baseline_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('baseline_id')->constrained('schedule_baselines')->cascadeOnDelete();
            $table->foreignId('wbs_item_id')->constrained('wbs_items')->cascadeOnDelete();
            $table->date('planned_start_date')->nullable();
            $table->date('planned_end_date')->nullable();
            $table->unsignedInteger('duration_days')->default(0);
            $table->decimal('budget_amount', 18, 2)->default(0);
            $table->decimal('progress_percent', 5, 2)->default(0);
            $table->timestamps();

            $table->unique(['baseline_id', 'wbs_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schedule_baseline_items');
        Schema::dropIfExists('schedule_baselines');
    }
};
