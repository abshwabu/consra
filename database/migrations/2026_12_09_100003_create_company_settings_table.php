<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $table->string('default_currency', 3)->default('ETB');
            $table->json('supported_currencies')->nullable();
            $table->unsignedTinyInteger('fiscal_year_start_month')->default(7);
            $table->unsignedTinyInteger('fiscal_year_start_day')->default(8);
            $table->string('calendar_display', 16)->default('both');
            $table->string('date_format', 32)->default('Y-m-d');
            $table->string('timezone', 64)->default('Africa/Addis_Ababa');
            $table->boolean('approval_require_notes_on_reject')->default(true);
            $table->json('extra')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_settings');
    }
};
