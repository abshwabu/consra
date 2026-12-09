<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('name');
            $table->string('status', 24)->default('draft'); // draft, approved, superseded
            $table->boolean('is_current')->default(false);
            $table->decimal('total_budget', 18, 2)->default(0);
            $table->decimal('contingency_amount', 18, 2)->default(0);
            $table->decimal('reserve_amount', 18, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['project_id', 'version']);
            $table->index(['project_id', 'is_current']);
        });

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_budget_id')->constrained('project_budgets')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('wbs_item_id')->nullable()->constrained('wbs_items')->nullOnDelete();
            $table->foreignId('cost_code_id')->nullable()->constrained('cost_codes')->nullOnDelete();
            $table->string('line_type', 24)->default('standard'); // standard, contingency, reserve
            $table->string('description')->nullable();
            $table->decimal('budget_amount', 18, 2)->default(0);
            $table->decimal('committed_amount', 18, 2)->default(0);
            $table->decimal('actual_amount', 18, 2)->default(0);
            $table->decimal('forecast_to_complete', 18, 2)->default(0);
            $table->decimal('alert_threshold_warning', 5, 2)->default(80.00);
            $table->decimal('alert_threshold_critical', 5, 2)->default(100.00);
            $table->string('last_alert_level', 16)->nullable(); // warning, critical
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_budget_id', 'cost_code_id']);
            $table->index(['project_id', 'wbs_item_id', 'cost_code_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('project_budgets');
    }
};
