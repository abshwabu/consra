<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drawings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('folder_id')->nullable()->constrained('document_folders')->nullOnDelete();
            $table->string('drawing_number', 64);
            $table->string('title');
            $table->string('discipline', 48)->default('architectural');
            $table->string('scale', 32)->nullable();
            $table->string('sheet_size', 16)->nullable();
            $table->unsignedBigInteger('current_revision_id')->nullable();
            $table->string('current_revision_code', 24)->nullable();
            $table->string('status', 32)->default('issued_for_construction');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'project_id', 'drawing_number']);
            $table->index(['project_id', 'discipline', 'status']);
        });

        Schema::create('drawing_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('drawing_id')->constrained('drawings')->cascadeOnDelete();
            $table->string('revision_code', 24);
            $table->unsignedInteger('revision_number')->default(1);
            $table->string('status', 24)->default('current');
            $table->boolean('is_current')->default(true);
            $table->string('disk', 32)->default('public');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 128)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->text('notes')->nullable();
            $table->date('issued_date')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['drawing_id', 'revision_code']);
            $table->index(['drawing_id', 'is_current']);
        });

        Schema::create('transmittals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->string('transmittal_number', 64);
            $table->string('subject');
            $table->string('recipient_name');
            $table->string('recipient_email')->nullable();
            $table->string('recipient_company')->nullable();
            $table->string('purpose', 32)->default('for_construction');
            $table->string('status', 24)->default('sent');
            $table->timestamp('sent_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'transmittal_number']);
        });

        Schema::create('transmittal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('transmittal_id')->constrained('transmittals')->cascadeOnDelete();
            $table->string('itemable_type');
            $table->unsignedBigInteger('itemable_id');
            $table->unsignedInteger('copies')->default(1);
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['itemable_type', 'itemable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transmittal_items');
        Schema::dropIfExists('transmittals');
        Schema::dropIfExists('drawing_revisions');
        Schema::dropIfExists('drawings');
    }
};
