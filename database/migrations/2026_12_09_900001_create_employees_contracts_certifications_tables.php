<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('crew_id')->nullable()->constrained('crews')->nullOnDelete();
            $table->string('employee_number', 32);
            $table->string('full_name');
            $table->string('employment_type', 24)->default('permanent'); // permanent, contract, daily_labor
            $table->string('job_title', 120)->nullable();
            $table->string('department', 120)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('tin_number', 64)->nullable();
            $table->string('pension_number', 64)->nullable();
            $table->decimal('basic_salary', 18, 2)->default(0);
            $table->decimal('daily_rate', 12, 2)->default(0);
            $table->decimal('hourly_rate', 12, 2)->default(0);
            $table->date('hire_date')->nullable();
            $table->string('status', 24)->default('active'); // active, on_leave, terminated
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'employee_number']);
        });

        Schema::create('employee_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('contract_type', 24)->default('permanent');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->decimal('basic_salary', 18, 2)->default(0);
            $table->json('allowances_json')->nullable();
            $table->string('status', 24)->default('active');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('employee_certifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('skill_name');
            $table->string('certificate_number', 64)->nullable();
            $table->date('issued_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->boolean('is_expiring_soon')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_certifications');
        Schema::dropIfExists('employee_contracts');
        Schema::dropIfExists('employees');
    }
};
