<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_api_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('api_enabled')->default(false);
            $table->unsignedInteger('max_upload_kb')->default(10240);
            $table->unsignedInteger('rate_limit_per_minute')->default(120);
            $table->boolean('audit_enabled')->default(true);
            $table->json('resource_toggles')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('content_api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('token_prefix', 16);
            $table->char('token_hash', 64)->unique();
            $table->json('scopes');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['revoked_at', 'expires_at']);
        });

        Schema::create('content_api_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('token_id')->nullable()->index();
            $table->string('token_name', 120)->nullable();
            $table->string('request_id', 64)->index();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->string('resource_key', 40)->nullable();
            $table->string('action', 40)->nullable();
            $table->unsignedSmallInteger('status_code');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('content_api_media', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->string('resource_key', 40)->index();
            $table->string('resource_id', 64)->index();
            $table->string('media_id', 64)->nullable();
            $table->string('path', 255)->nullable();
            $table->string('disk', 20)->default('public');
            $table->string('mime_type', 100);
            $table->string('original_filename', 255)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->unsignedBigInteger('created_by_token_id')->nullable();
            $table->timestamps();
            $table->index(['resource_key', 'resource_id'], 'content_api_media_resource_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_api_media');
        Schema::dropIfExists('content_api_audit_logs');
        Schema::dropIfExists('content_api_tokens');
        Schema::dropIfExists('content_api_settings');
    }
};
