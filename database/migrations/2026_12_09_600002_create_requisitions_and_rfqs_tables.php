<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requisitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('cost_code_id')->constrained('cost_codes')->restrictOnDelete();
            $table->foreignId('wbs_item_id')->nullable()->constrained('wbs_items')->nullOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('pr_number', 64);
            $table->string('title');
            $table->date('needed_by_date')->nullable();
            $table->decimal('estimated_total', 18, 2)->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->string('approval_status', 32)->default('draft');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'pr_number']);
        });

        Schema::create('purchase_requisition_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_requisition_id')->constrained('purchase_requisitions')->cascadeOnDelete();
            $table->string('description');
            $table->string('unit', 32)->default('pcs');
            $table->decimal('quantity', 14, 4);
            $table->decimal('estimated_unit_price', 18, 4)->default(0);
            $table->decimal('estimated_total', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('rfqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('purchase_requisition_id')->nullable()->constrained('purchase_requisitions')->nullOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('rfq_number', 64);
            $table->string('title');
            $table->date('closing_date')->nullable();
            $table->string('status', 24)->default('draft'); // draft, sent, evaluated, awarded
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'rfq_number']);
        });

        Schema::create('vendor_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('quotation_number', 64);
            $table->decimal('quoted_total', 18, 2)->default(0);
            $table->unsignedInteger('delivery_days')->default(7);
            $table->text('notes')->nullable();
            $table->boolean('is_selected')->default(false);
            $table->timestamps();
        });

        Schema::create('vendor_quotation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_quotation_id')->constrained('vendor_quotations')->cascadeOnDelete();
            $table->string('description');
            $table->string('unit', 32)->default('pcs');
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('total_price', 18, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_quotation_items');
        Schema::dropIfExists('vendor_quotations');
        Schema::dropIfExists('rfqs');
        Schema::dropIfExists('purchase_requisition_items');
        Schema::dropIfExists('purchase_requisitions');
    }
};
