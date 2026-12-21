<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('library_ai_configs')) {
            Schema::create('library_ai_configs', function (Blueprint $table): void {
                $table->id();
                $table->string('stage', 32)->unique();
                $table->string('base_url', 255)->nullable();
                $table->string('model', 160)->nullable();
                $table->text('api_key')->nullable();
                $table->json('options')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('library_ingest_settings')) {
            Schema::create('library_ingest_settings', function (Blueprint $table): void {
                $table->id();
                $table->boolean('enabled')->default(true);
                $table->string('publish_status', 16)->default('draft');
                $table->boolean('auto_create_book')->default(false);
                $table->boolean('auto_create_chapter')->default(true);
                $table->string('default_book_slug', 160)->nullable();
                $table->unsignedInteger('max_text_chars')->default(200000);
                $table->string('vector_driver', 16)->default('bridge');
                $table->string('vector_bridge_url', 255)->nullable();
                $table->text('vector_bridge_token')->nullable();
                $table->string('vector_collection', 64)->default('library');
                $table->string('embedding_model', 160)->default('ollama/bge-m3');
                $table->unsignedSmallInteger('embedding_dims')->default(1024);
                $table->text('allowed_hosts')->nullable();
                $table->timestamps();
            });

            DB::table('library_ingest_settings')->insert([
                'id' => 1,
                'enabled' => true,
                'publish_status' => 'draft',
                'auto_create_book' => false,
                'auto_create_chapter' => true,
                'default_book_slug' => null,
                'max_text_chars' => 200000,
                'vector_driver' => 'bridge',
                'vector_bridge_url' => null,
                'vector_bridge_token' => null,
                'vector_collection' => 'library',
                'embedding_model' => 'ollama/bge-m3',
                'embedding_dims' => 1024,
                'allowed_hosts' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('library_ingest_jobs')) {
            Schema::create('library_ingest_jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->string('video_uuid', 64)->unique();
                $table->string('status', 24)->default('queued');
                $table->string('stage', 24)->nullable();
                $table->json('payload')->nullable();
                $table->longText('source_text')->nullable();
                $table->longText('corrected_text')->nullable();
                $table->longText('rewritten_html')->nullable();
                $table->json('metadata')->nullable();
                $table->unsignedBigInteger('book_id')->nullable();
                $table->unsignedBigInteger('chapter_id')->nullable();
                $table->unsignedBigInteger('lesson_id')->nullable();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->text('error')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index('status');
                $table->index('book_id');
                $table->index('chapter_id');
                $table->index('lesson_id');
            });
        }

        if (! Schema::hasTable('library_chunks')) {
            Schema::create('library_chunks', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('lesson_id');
                $table->string('locale', 12)->default('ar');
                $table->unsignedSmallInteger('chunk_index')->default(0);
                $table->longText('content');
                $table->unsignedInteger('chars')->default(0);
                $table->string('hash', 64);
                $table->boolean('embedded')->default(false);
                $table->string('embedding_model', 160)->nullable();
                $table->timestamp('embedded_at')->nullable();
                $table->timestamps();

                $table->unique(['lesson_id', 'locale', 'chunk_index']);
                $table->index(['lesson_id', 'embedded']);
            });
        }

        if (! Schema::hasTable('library_lesson_meta')) {
            Schema::create('library_lesson_meta', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('lesson_id')->unique();
                $table->json('metadata')->nullable();
                $table->string('audience', 64)->nullable();
                $table->string('level', 24)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('library_course_links')) {
            Schema::create('library_course_links', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('book_id');
                $table->unsignedBigInteger('course_id');
                $table->timestamps();

                $table->unique(['book_id', 'course_id']);
                $table->index('course_id');
            });
        }
    }

    public function down(): void
    {
        // Additive migration: tables are removed only by the platform purge
        // declared in module.json (uninstall.tables).
    }
};
