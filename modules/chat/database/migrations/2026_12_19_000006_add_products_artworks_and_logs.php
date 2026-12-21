<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_settings')) {
            Schema::table('chat_settings', function (Blueprint $table): void {
                if (! Schema::hasColumn('chat_settings', 'sync_products')) {
                    $table->boolean('sync_products')->default(true);
                }
                if (! Schema::hasColumn('chat_settings', 'sync_artworks')) {
                    $table->boolean('sync_artworks')->default(true);
                }
            });
        }

        if (! Schema::hasTable('chat_sync_logs')) {
            Schema::create('chat_sync_logs', function (Blueprint $table): void {
                $table->id();
                $table->string('origin', 24);
                $table->string('origin_id', 64);
                $table->string('locale', 12)->nullable();
                $table->string('action', 16);
                $table->unsignedInteger('chunks')->default(0);
                $table->text('message')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index('origin');
                $table->index('created_at');
            });
        }
    }

    public function down(): void
    {
        // Additive migration; the table is dropped by an explicit purge.
    }
};
