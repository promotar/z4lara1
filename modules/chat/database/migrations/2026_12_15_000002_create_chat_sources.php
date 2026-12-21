<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_sources')) {
            Schema::create('chat_sources', function (Blueprint $table): void {
                $table->id();
                $table->string('type', 8)->default('text');
                $table->string('title', 255);
                $table->longText('content')->nullable();
                $table->text('url')->nullable();
                $table->boolean('enabled')->default(true);
                $table->string('status', 16)->default('ready');
                $table->text('error')->nullable();
                $table->timestamp('fetched_at')->nullable();
                $table->timestamps();

                $table->index('type');
                $table->index('enabled');
            });
        }

        if (! Schema::hasTable('chat_source_chunks')) {
            Schema::create('chat_source_chunks', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('source_id');
                $table->unsignedInteger('chunk_index')->default(0);
                $table->longText('content');
                $table->unsignedInteger('chars')->default(0);
                $table->string('hash', 64);
                $table->longText('embedding')->nullable();
                $table->boolean('embedded')->default(false);
                $table->string('embedding_model', 160)->nullable();
                $table->timestamps();

                $table->unique(['source_id', 'chunk_index']);
                $table->index(['source_id', 'embedded']);
            });
        }

        if (Schema::hasTable('chat_settings')) {
            Schema::table('chat_settings', function (Blueprint $table): void {
                if (! Schema::hasColumn('chat_settings', 'sources_enabled')) {
                    $table->boolean('sources_enabled')->default(false);
                }
                if (! Schema::hasColumn('chat_settings', 'embedding_model')) {
                    $table->string('embedding_model', 160)->nullable();
                }
                if (! Schema::hasColumn('chat_settings', 'retrieval_top_k')) {
                    $table->unsignedTinyInteger('retrieval_top_k')->default(6);
                }
                if (! Schema::hasColumn('chat_settings', 'min_similarity')) {
                    $table->decimal('min_similarity', 4, 3)->default(0.200);
                }
            });
        }
    }

    public function down(): void
    {
        // The tables are dropped only by an explicit platform purge.
    }
};
