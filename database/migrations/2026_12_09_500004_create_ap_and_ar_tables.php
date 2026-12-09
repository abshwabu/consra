<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('cost_code_id')->constrained('cost_codes')->restrictOnDelete();
            $table->foreignId('subcontractor_id')->nullable()->constrained('subcontractors')->nullOnDelete();
            $table->string('vendor_name');
            $table->string('bill_number', 64);
            $table->date('bill_date');
            $table->date('due_date');
            $table->string('currency', 3)->default('ETB');
            $table->decimal('exchange_rate', 18, 6)->default(1.000000);
            $table->decimal('subtotal', 18, 2);
            $table->decimal('vat_rate', 6, 2)->default(15.00);
            $table->decimal('vat_amount', 18, 2)->default(0);
            $table->decimal('withholding_rate', 6, 2)->default(2.00);
            $table->decimal('withholding_amount', 18, 2)->default(0);
            $table->decimal('total_amount', 18, 2);
            $table->decimal('net_payable', 18, 2);
            $table->decimal('paid_amount', 18, 2)->default(0);
            $table->string('status', 24)->default('draft'); // draft, posted, partially_paid, paid, cancelled
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'bill_number']);
        });

        Schema::create('vendor_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('vendor_bill_id')->constrained('vendor_bills')->cascadeOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->string('payment_number', 64);
            $table->date('payment_date');
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('ETB');
            $table->decimal('exchange_rate', 18, 6)->default(1.000000);
            $table->decimal('fx_gain_loss', 18, 2)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('client_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete();
            $table->string('invoice_number', 64);
            $table->date('invoice_date');
            $table->date('due_date');
            $table->boolean('is_ipc')->default(false);
            $table->unsignedInteger('ipc_number')->nullable();
            $table->decimal('measured_percent', 5, 2)->nullable();
            $table->decimal('gross_amount', 18, 2);
            $table->decimal('retention_percent', 5, 2)->default(0);
            $table->decimal('retention_amount', 18, 2)->default(0);
            $table->decimal('advance_recovery_amount', 18, 2)->default(0);
            $table->decimal('vat_rate', 6, 2)->default(15.00);
            $table->decimal('vat_amount', 18, 2)->default(0);
            $table->decimal('net_receivable', 18, 2);
            $table->decimal('received_amount', 18, 2)->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->decimal('exchange_rate', 18, 6)->default(1.000000);
            $table->string('status', 24)->default('draft'); // draft, posted, partially_paid, paid
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'invoice_number']);
        });

        Schema::create('client_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('client_invoice_id')->constrained('client_invoices')->cascadeOnDelete();
            $table->foreignId('bank_account_id')->constrained('bank_accounts')->restrictOnDelete();
            $table->string('receipt_number', 64);
            $table->date('receipt_date');
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('ETB');
            $table->decimal('exchange_rate', 18, 6)->default(1.000000);
            $table->decimal('fx_gain_loss', 18, 2)->default(0);
            $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_receipts');
        Schema::dropIfExists('client_invoices');
        Schema::dropIfExists('vendor_payments');
        Schema::dropIfExists('vendor_bills');
    }
};
