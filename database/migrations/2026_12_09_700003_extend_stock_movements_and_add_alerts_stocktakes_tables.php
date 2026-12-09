<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')->nullable()->change();
            $table->foreignId('item_id')->nullable()->after('grn_id')->constrained('items')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->after('item_id')->constrained('warehouses')->nullOnDelete();
            $table->foreignId('destination_warehouse_id')->nullable()->after('warehouse_id')->constrained('warehouses')->nullOnDelete();
            $table->foreignId('wbs_item_id')->nullable()->after('project_id')->constrained('wbs_items')->nullOnDelete();
            $table->foreignId('cost_code_id')->nullable()->after('wbs_item_id')->constrained('cost_codes')->nullOnDelete();
            $table->foreignId('boq_item_id')->nullable()->after('cost_code_id')->constrained('boq_items')->nullOnDelete();
            $table->string('reference_number', 64)->nullable()->after('boq_item_id');
            $table->decimal('signed_quantity', 14, 4)->default(0)->after('quantity');
            $table->decimal('total_cost', 18, 2)->default(0)->after('unit_cost');
            $table->text('wastage_reason')->nullable()->after('movement_type');
            $table->text('notes')->nullable()->after('wastage_reason');
            $table->foreignId('created_by')->nullable()->after('notes')->constrained('users')->nullOnDelete();

            $table->index(['warehouse_id', 'item_id']);
        });

        Schema::create('stock_alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->decimal('quantity_on_hand', 14, 4);
            $table->decimal('min_stock_level', 14, 4);
            $table->text('message');
            $table->timestamp('triggered_at')->useCurrent();
            $table->timestamps();
        });

        Schema::create('stock_takes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->string('reference_number', 64);
            $table->date('counted_date');
            $table->string('status', 16)->default('draft'); // draft, completed
            $table->foreignId('conducted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('stock_take_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_take_id')->constrained('stock_takes')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('items')->cascadeOnDelete();
            $table->decimal('system_quantity', 14, 4);
            $table->decimal('counted_quantity', 14, 4);
            $table->decimal('variance_quantity', 14, 4);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_take_items');
        Schema::dropIfExists('stock_takes');
        Schema::dropIfExists('stock_alerts');

        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('boq_item_id');
            $table->dropConstrainedForeignId('cost_code_id');
            $table->dropConstrainedForeignId('wbs_item_id');
            $table->dropConstrainedForeignId('destination_warehouse_id');
            $table->dropConstrainedForeignId('warehouse_id');
            $table->dropConstrainedForeignId('item_id');
            $table->dropColumn(['reference_number', 'signed_quantity', 'total_cost', 'wastage_reason', 'notes']);
        });
    }
};
