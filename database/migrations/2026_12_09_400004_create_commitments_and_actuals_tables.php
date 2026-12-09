<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cost_commitments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('budget_line_id')->nullable()->constrained('budget_lines')->nullOnDelete();
            $table->foreignId('wbs_item_id')->nullable()->constrained('wbs_items')->nullOnDelete();
            $table->foreignId('cost_code_id')->nullable()->constrained('cost_codes')->nullOnDelete();
            $table->string('type', 24)->default('po'); // po, subcontract, other
            $table->string('reference_number', 64);
            $table->string('vendor_name')->nullable();
            $table->text('description')->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('ETB');
            $table->date('committed_date');
            $table->string('status', 24)->default('committed'); // draft, committed, closed, cancelled
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'status']);
        });

        Schema::create('cost_actuals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('budget_line_id')->nullable()->constrained('budget_lines')->nullOnDelete();
            $table->foreignId('wbs_item_id')->nullable()->constrained('wbs_items')->nullOnDelete();
            $table->foreignId('cost_code_id')->nullable()->constrained('cost_codes')->nullOnDelete();
            $table->foreignId('commitment_id')->nullable()->constrained('cost_commitments')->nullOnDelete();
            $table->string('source_type', 24)->default('expense'); // expense, invoice, payroll, material_issue, other
            $table->string('reference_number', 64);
            $table->text('description')->nullable();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('ETB');
            $table->date('incurred_date');
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'source_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_actuals');
        Schema::dropIfExists('cost_commitments');
    }
};
