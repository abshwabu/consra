<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('cost_code_id')->constrained('cost_codes')->restrictOnDelete();
            $table->foreignId('wbs_item_id')->nullable()->constrained('wbs_items')->nullOnDelete();
            $table->foreignId('vendor_id')->constrained('vendors')->restrictOnDelete();
            $table->foreignId('purchase_requisition_id')->nullable()->constrained('purchase_requisitions')->nullOnDelete();
            $table->foreignId('vendor_quotation_id')->nullable()->constrained('vendor_quotations')->nullOnDelete();
            $table->string('po_number', 64);
            $table->date('order_date');
            $table->date('expected_delivery_date')->nullable();
            $table->decimal('total_amount', 18, 2)->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->boolean('exceeds_budget')->default(false);
            $table->decimal('budget_overrun_amount', 18, 2)->default(0);
            $table->string('approval_status', 32)->default('draft');
            $table->string('status', 24)->default('draft'); // draft, approved, partially_received, received, cancelled
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'po_number']);
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->string('item_code', 32)->nullable();
            $table->string('description');
            $table->string('unit', 32)->default('pcs');
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('total_price', 18, 2);
            $table->decimal('received_quantity', 14, 4)->default(0);
            $table->timestamps();
        });

        Schema::create('goods_receipt_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->string('grn_number', 64);
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('received_date');
            $table->text('notes')->nullable();
            $table->string('status', 24)->default('received');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'grn_number']);
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_note_id')->constrained('goods_receipt_notes')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->cascadeOnDelete();
            $table->string('description');
            $table->string('unit', 32)->default('pcs');
            $table->decimal('quantity_received', 14, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('grn_id')->nullable()->constrained('goods_receipt_notes')->nullOnDelete();
            $table->string('item_code', 32)->nullable();
            $table->string('description');
            $table->string('unit', 32)->default('pcs');
            $table->decimal('quantity', 14, 4);
            $table->decimal('unit_cost', 18, 4);
            $table->string('movement_type', 16)->default('receipt'); // receipt, issue
            $table->timestamp('moved_at')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('goods_receipt_items');
        Schema::dropIfExists('goods_receipt_notes');
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
