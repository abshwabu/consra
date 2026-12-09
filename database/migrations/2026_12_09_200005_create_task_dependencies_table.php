<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('predecessor_id')->constrained('wbs_items')->cascadeOnDelete();
            $table->foreignId('successor_id')->constrained('wbs_items')->cascadeOnDelete();
            $table->string('type', 2)->default('FS'); // FS, SS, FF, SF
            $table->integer('lag_days')->default(0);
            $table->timestamps();

            $table->unique(['predecessor_id', 'successor_id', 'type']);
            $table->index(['project_id', 'predecessor_id']);
            $table->index(['project_id', 'successor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_dependencies');
    }
};
