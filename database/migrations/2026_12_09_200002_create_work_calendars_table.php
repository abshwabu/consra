<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_calendars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('name');
            $table->json('working_days'); // ISO-8601 day numbers, e.g. [1,2,3,4,5,6]
            $table->decimal('hours_per_day', 4, 2)->default(8.00);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('work_calendar_holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_calendar_id')->constrained('work_calendars')->cascadeOnDelete();
            $table->date('date');
            $table->string('name');
            $table->boolean('is_recurring')->default(false);
            $table->timestamps();

            $table->unique(['work_calendar_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_calendar_holidays');
        Schema::dropIfExists('work_calendars');
    }
};
