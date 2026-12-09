<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wbs_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('wbs_items')->cascadeOnDelete();
            $table->string('node_type', 24)->default('task'); // phase, work_package, task, milestone
            $table->string('code', 32)->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('planned_start_date')->nullable();
            $table->date('planned_end_date')->nullable();
            $table->unsignedInteger('duration_days')->default(1);
            $table->boolean('is_milestone')->default(false);
            $table->decimal('budget_amount', 18, 2)->default(0);
            $table->decimal('effort_hours', 10, 2)->default(0);
            $table->decimal('progress_percent', 5, 2)->default(0);
            $table->string('status', 24)->default('not_started');
            $table->unsignedInteger('early_start')->nullable();
            $table->unsignedInteger('early_finish')->nullable();
            $table->unsignedInteger('late_start')->nullable();
            $table->unsignedInteger('late_finish')->nullable();
            $table->integer('total_float_days')->default(0);
            $table->boolean('is_critical')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'parent_id', 'sort_order']);
            $table->index(['project_id', 'is_critical']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wbs_items');
    }
};
