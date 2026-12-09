<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_sync_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('client_action_id', 80);
            $table->string('action_type', 64);
            $table->string('entity_type', 64)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->timestamp('client_timestamp');
            $table->string('status', 24)->default('applied');
            $table->json('payload')->nullable();
            $table->json('result')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'user_id', 'client_action_id']);
            $table->index(['company_id', 'user_id', 'processed_at']);
        });

        Schema::create('resumable_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('upload_uuid', 64)->unique();
            $table->string('attachable_type')->nullable();
            $table->unsignedBigInteger('attachable_id')->nullable();
            $table->string('original_name');
            $table->string('mime_type', 128)->default('application/octet-stream');
            $table->unsignedBigInteger('total_size');
            $table->unsignedInteger('chunk_size')->default(262144);
            $table->unsignedInteger('total_chunks')->default(1);
            $table->json('received_chunks')->nullable();
            $table->string('status', 24)->default('initiated');
            $table->string('storage_path')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'user_id', 'status']);
        });

        Schema::create('device_push_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('device_id', 128);
            $table->string('platform', 24)->default('android');
            $table->string('fcm_token', 512);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'device_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_push_tokens');
        Schema::dropIfExists('resumable_uploads');
        Schema::dropIfExists('mobile_sync_actions');
    }
};
