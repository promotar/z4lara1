<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('tracking_enabled')->default(true);
            $table->boolean('track_authenticated')->default(true);
            $table->boolean('exclude_bots')->default(true);
            $table->boolean('respect_dnt')->default(false);
            $table->boolean('geo_enabled')->default(true);
            $table->boolean('edge_headers_enabled')->default(true);
            $table->string('geo_endpoint', 500)->nullable();
            $table->unsignedInteger('geo_timeout_ms')->default(1200);
            $table->string('geo_mmdb_path', 500)->nullable();
            $table->unsignedInteger('retention_days')->default(0);
            $table->unsignedInteger('dashboard_days')->default(30);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('analytics_pageviews', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique();
            $table->timestamp('visited_at')->index();
            $table->date('date')->index();
            $table->text('path');
            $table->char('path_hash', 64)->index();
            $table->string('route_name', 191)->nullable()->index();
            $table->string('page_type', 40)->nullable()->index();
            $table->string('subject_id', 100)->nullable();
            $table->string('title', 255)->nullable();
            $table->string('host', 191)->nullable();
            $table->text('referrer_url')->nullable();
            $table->string('referrer_host', 191)->nullable()->index();
            $table->string('referrer_type', 20)->default('direct')->index();
            $table->string('channel', 20)->default('direct')->index();
            $table->string('search_engine', 64)->nullable();
            $table->string('search_query', 255)->nullable();
            $table->string('utm_source', 191)->nullable();
            $table->string('utm_medium', 191)->nullable();
            $table->string('utm_campaign', 191)->nullable();
            $table->char('visitor_hash', 64)->index();
            $table->char('session_hash', 64)->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->string('country_name', 120)->nullable();
            $table->string('region', 150)->nullable();
            $table->string('city', 150)->nullable();
            $table->string('geo_source', 20)->nullable();
            $table->string('device_type', 20)->nullable();
            $table->string('browser', 60)->nullable();
            $table->string('os', 60)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->unsignedSmallInteger('status_code')->default(200);
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['date', 'channel'], 'analytics_date_channel_idx');
            $table->index(['date', 'page_type'], 'analytics_date_type_idx');
            $table->index(['date', 'country_code'], 'analytics_date_country_idx');
            $table->index(['date', 'visitor_hash'], 'analytics_date_visitor_idx');
            $table->index(['date', 'session_hash'], 'analytics_date_session_idx');
        });

        Schema::create('analytics_geo_cache', function (Blueprint $table): void {
            $table->id();
            $table->char('ip_hash', 64)->unique();
            $table->char('country_code', 2)->nullable();
            $table->string('country_name', 120)->nullable();
            $table->string('region', 150)->nullable();
            $table->string('city', 150)->nullable();
            $table->string('source', 20)->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_geo_cache');
        Schema::dropIfExists('analytics_pageviews');
        Schema::dropIfExists('analytics_settings');
    }
};
