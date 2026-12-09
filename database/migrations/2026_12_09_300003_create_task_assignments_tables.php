<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('wbs_item_id')->constrained('wbs_items')->cascadeOnDelete();
            $table->string('assignee_type');
            $table->unsignedBigInteger('assignee_id');
            $table->string('raci_role', 1); // R, A, C, I
            $table->decimal('allocated_hours', 8, 2)->default(0);
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('unassigned_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['wbs_item_id', 'raci_role', 'is_active']);
            $table->index(['assignee_type', 'assignee_id', 'is_active']);
        });

        Schema::create('task_assignment_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('wbs_item_id')->constrained('wbs_items')->cascadeOnDelete();
            $table->string('raci_role', 1);
            $table->string('from_assignee_type')->nullable();
            $table->unsignedBigInteger('from_assignee_id')->nullable();
            $table->string('to_assignee_type')->nullable();
            $table->unsignedBigInteger('to_assignee_id')->nullable();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('changed_at')->useCurrent();
            $table->timestamps();

            $table->index(['wbs_item_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_assignment_histories');
        Schema::dropIfExists('task_assignments');
    }
};
