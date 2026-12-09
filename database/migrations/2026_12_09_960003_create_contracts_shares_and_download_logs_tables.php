<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contract_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('title');
            $table->string('reference_number', 64);
            $table->string('doc_type', 48)->default('contract');
            $table->string('issuer')->nullable();
            $table->date('issue_date')->nullable();
            $table->date('effective_date')->nullable();
            $table->date('expiry_date');
            $table->unsignedInteger('reminder_days_before')->default(30);
            $table->timestamp('last_reminded_at')->nullable();
            $table->string('status', 24)->default('active');
            $table->decimal('value', 18, 2)->nullable();
            $table->string('currency', 8)->default('ETB');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'reference_number']);
            $table->index(['project_id', 'doc_type', 'expiry_date']);
        });

        Schema::create('share_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('shareable_type');
            $table->unsignedBigInteger('shareable_id');
            $table->string('token', 80)->unique();
            $table->string('recipient_name')->nullable();
            $table->string('recipient_email')->nullable();
            $table->boolean('can_download')->default(true);
            $table->timestamp('expires_at');
            $table->unsignedInteger('max_downloads')->nullable();
            $table->unsignedInteger('download_count')->default(0);
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['shareable_type', 'shareable_id']);
        });

        Schema::create('document_download_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('downloadable_type');
            $table->unsignedBigInteger('downloadable_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('share_link_id')->nullable()->constrained('share_links')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('downloaded_at');
            $table->timestamps();

            $table->index(['downloadable_type', 'downloadable_id']);
            $table->index(['company_id', 'downloaded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_download_logs');
        Schema::dropIfExists('share_links');
        Schema::dropIfExists('contract_documents');
    }
};
