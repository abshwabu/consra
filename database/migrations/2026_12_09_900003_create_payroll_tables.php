<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_tax_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->decimal('employee_pension_percent', 5, 2)->default(7.00);
            $table->decimal('employer_pension_percent', 5, 2)->default(11.00);
            $table->decimal('overtime_multiplier', 4, 2)->default(1.50);
            $table->json('brackets');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('run_number', 64);
            $table->string('period_name', 64);
            $table->date('period_start');
            $table->date('period_end');
            $table->date('pay_date');
            $table->json('tax_rule_snapshot');
            $table->decimal('total_gross', 18, 2)->default(0);
            $table->decimal('total_income_tax', 18, 2)->default(0);
            $table->decimal('total_employee_pension', 18, 2)->default(0);
            $table->decimal('total_employer_pension', 18, 2)->default(0);
            $table->decimal('total_deductions', 18, 2)->default(0);
            $table->decimal('total_net_pay', 18, 2)->default(0);
            $table->string('status', 24)->default('draft'); // draft, approved, posted
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'run_number']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->decimal('basic_pay', 18, 2)->default(0);
            $table->decimal('overtime_pay', 18, 2)->default(0);
            $table->decimal('allowances', 18, 2)->default(0);
            $table->decimal('gross_pay', 18, 2)->default(0);
            $table->decimal('taxable_income', 18, 2)->default(0);
            $table->decimal('income_tax', 18, 2)->default(0);
            $table->decimal('employee_pension', 18, 2)->default(0);
            $table->decimal('employer_pension', 18, 2)->default(0);
            $table->decimal('loan_deduction', 18, 2)->default(0);
            $table->decimal('other_deductions', 18, 2)->default(0);
            $table->decimal('net_pay', 18, 2)->default(0);
            $table->json('project_cost_breakdown')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('payroll_tax_rules');
    }
};
