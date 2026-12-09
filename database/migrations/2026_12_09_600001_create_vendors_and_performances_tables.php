<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->string('category', 64)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('tin_number', 64)->nullable();
            $table->string('license_number', 64)->nullable();
            $table->date('license_expiry')->nullable();
            $table->decimal('rating', 3, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
        });

        Schema::table('subcontractors', function (Blueprint $table) {
            $table->string('license_number', 64)->nullable()->after('tin_number');
            $table->date('license_expiry')->nullable()->after('license_number');
            $table->decimal('rating', 3, 2)->default(0)->after('license_expiry');
        });

        Schema::create('vendor_performances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('vendor_type');
            $table->unsignedBigInteger('vendor_id');
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->unsignedTinyInteger('delivery_score');
            $table->unsignedTinyInteger('quality_score');
            $table->unsignedTinyInteger('price_score');
            $table->decimal('overall_score', 3, 2);
            $table->text('notes')->nullable();
            $table->foreignId('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('evaluated_at')->useCurrent();
            $table->timestamps();

            $table->index(['vendor_type', 'vendor_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_performances');
        Schema::table('subcontractors', function (Blueprint $table) {
            $table->dropColumn(['license_number', 'license_expiry', 'rating']);
        });
        Schema::dropIfExists('vendors');
    }
};
