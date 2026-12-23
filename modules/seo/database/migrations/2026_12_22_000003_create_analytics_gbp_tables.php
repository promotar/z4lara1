<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_gbp_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->boolean('auto_publish_articles')->default(true);
            $table->string('client_id', 255)->nullable();
            $table->text('client_secret')->nullable();
            $table->text('access_token')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->string('account_name', 191)->nullable();
            $table->string('location_name', 191)->nullable();
            $table->string('location_title', 255)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('analytics_gbp_publications', function (Blueprint $table): void {
            $table->id();
            $table->string('content_type', 20)->default('post');
            $table->unsignedBigInteger('content_id');
            $table->string('title', 255)->nullable();
            $table->string('url', 2048)->nullable();
            $table->text('image_url')->nullable();
            $table->text('summary')->nullable();
            $table->string('google_post_name', 255)->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('error')->nullable();
            $table->string('trigger_type', 20)->default('manual');
            $table->timestamp('published_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['content_type', 'content_id', 'status'], 'analytics_gbp_content_status_idx');
            $table->index('created_at', 'analytics_gbp_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_gbp_publications');
        Schema::dropIfExists('analytics_gbp_settings');
    }
};
