<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_maintenance_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->string('title');
            $table->string('schedule_type', 16)->default('both'); // time, hours, both
            $table->unsignedInteger('interval_days')->nullable();
            $table->decimal('interval_hours', 10, 2)->nullable();
            $table->date('last_performed_at')->nullable();
            $table->decimal('last_performed_hours', 12, 2)->default(0);
            $table->date('next_due_date')->nullable();
            $table->decimal('next_due_hours', 12, 2)->nullable();
            $table->boolean('is_overdue')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('equipment_breakdowns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at')->useCurrent();
            $table->timestamp('resolved_at')->nullable();
            $table->decimal('downtime_hours', 8, 2)->default(0);
            $table->text('description');
            $table->decimal('repair_cost', 18, 2)->default(0);
            $table->string('status', 24)->default('open'); // open, in_repair, resolved
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('equipment_rentals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('cost_code_id')->nullable()->constrained('cost_codes')->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->string('vendor_name');
            $table->string('agreement_number', 64);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('rate_type', 16)->default('daily'); // daily, hourly, monthly
            $table->decimal('rate_amount', 12, 2);
            $table->decimal('total_billed', 18, 2)->default(0);
            $table->string('status', 24)->default('active'); // active, completed, cancelled
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_rentals');
        Schema::dropIfExists('equipment_breakdowns');
        Schema::dropIfExists('equipment_maintenance_schedules');
    }
};
