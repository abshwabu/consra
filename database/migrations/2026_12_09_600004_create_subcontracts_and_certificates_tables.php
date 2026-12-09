<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subcontracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('subcontractor_id')->constrained('subcontractors')->restrictOnDelete();
            $table->foreignId('cost_code_id')->constrained('cost_codes')->restrictOnDelete();
            $table->foreignId('wbs_item_id')->nullable()->constrained('wbs_items')->nullOnDelete();
            $table->string('contract_number', 64);
            $table->string('title');
            $table->text('scope')->nullable();
            $table->decimal('contract_value', 18, 2);
            $table->decimal('retention_percent', 5, 2)->default(10.00);
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 24)->default('active'); // draft, active, completed, terminated
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'contract_number']);
        });

        Schema::create('subcontract_variations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subcontract_id')->constrained('subcontracts')->cascadeOnDelete();
            $table->string('variation_number', 64);
            $table->text('description');
            $table->decimal('amount_delta', 18, 2);
            $table->string('status', 24)->default('pending'); // pending, approved, rejected
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subcontractor_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('subcontract_id')->constrained('subcontracts')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('certificate_number', 64);
            $table->date('certificate_date');
            $table->decimal('measured_percent', 5, 2);
            $table->decimal('gross_amount', 18, 2);
            $table->decimal('retention_amount', 18, 2)->default(0);
            $table->decimal('previous_certified_amount', 18, 2)->default(0);
            $table->decimal('net_payable', 18, 2);
            $table->string('status', 24)->default('draft'); // draft, approved, paid
            $table->foreignId('vendor_bill_id')->nullable()->constrained('vendor_bills')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'certificate_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subcontractor_certificates');
        Schema::dropIfExists('subcontract_variations');
        Schema::dropIfExists('subcontracts');
    }
};
