<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_sources')) {
            Schema::table('chat_sources', function (Blueprint $table): void {
                if (! Schema::hasColumn('chat_sources', 'origin')) {
                    $table->string('origin', 24)->default('manual');
                }
                if (! Schema::hasColumn('chat_sources', 'origin_id')) {
                    $table->string('origin_id', 64)->nullable();
                }
                if (! Schema::hasColumn('chat_sources', 'locale')) {
                    $table->string('locale', 12)->nullable();
                }
                if (! Schema::hasColumn('chat_sources', 'is_auto')) {
                    $table->boolean('is_auto')->default(false);
                }
                if (! Schema::hasColumn('chat_sources', 'checksum')) {
                    $table->string('checksum', 64)->nullable();
                }
                if (! Schema::hasColumn('chat_sources', 'last_synced_at')) {
                    $table->timestamp('last_synced_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('chat_settings')) {
            Schema::table('chat_settings', function (Blueprint $table): void {
                if (! Schema::hasColumn('chat_settings', 'sync_blog')) {
                    $table->boolean('sync_blog')->default(true);
                }
                if (! Schema::hasColumn('chat_settings', 'sync_courses')) {
                    $table->boolean('sync_courses')->default(true);
                }
                if (! Schema::hasColumn('chat_settings', 'sync_pages')) {
                    $table->boolean('sync_pages')->default(true);
                }
                if (! Schema::hasColumn('chat_settings', 'embedding_base_url')) {
                    $table->string('embedding_base_url', 255)->nullable();
                }
                if (! Schema::hasColumn('chat_settings', 'embedding_api_key')) {
                    $table->text('embedding_api_key')->nullable();
                }
                if (! Schema::hasColumn('chat_settings', 'vector_bridge_url')) {
                    $table->string('vector_bridge_url', 255)->nullable();
                }
                if (! Schema::hasColumn('chat_settings', 'vector_bridge_token')) {
                    $table->text('vector_bridge_token')->nullable();
                }
                if (! Schema::hasColumn('chat_settings', 'last_content_sync_at')) {
                    $table->timestamp('last_content_sync_at')->nullable();
                }
                if (! Schema::hasColumn('chat_settings', 'content_sync_error')) {
                    $table->text('content_sync_error')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        // Columns are kept; an explicit purge drops the tables.
    }
};
