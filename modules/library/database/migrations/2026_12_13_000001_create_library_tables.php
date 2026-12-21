<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('library_settings')) {
            Schema::create('library_settings', function (Blueprint $table): void {
                $table->id();
                $table->boolean('api_enabled')->default(false);
                $table->string('api_key_hash', 64)->nullable();
                $table->string('api_key_prefix', 16)->nullable();
                $table->boolean('require_key_for_read')->default(false);
                $table->boolean('auto_publish')->default(false);
                $table->unsignedSmallInteger('words_per_page')->default(300);
                $table->unsignedSmallInteger('results_per_page')->default(20);
                $table->unsignedTinyInteger('min_query_length')->default(2);
                $table->boolean('enable_prefix')->default(true);
                $table->boolean('enable_near')->default(true);
                $table->unsignedTinyInteger('near_distance')->default(3);
                $table->boolean('show_summaries')->default(true);
                $table->unsignedSmallInteger('books_per_page')->default(12);
                $table->string('default_status', 16)->default('draft');
                $table->timestamps();
            });

            DB::table('library_settings')->insert([
                'id' => 1,
                'api_enabled' => false,
                'require_key_for_read' => false,
                'auto_publish' => false,
                'words_per_page' => 300,
                'results_per_page' => 20,
                'min_query_length' => 2,
                'enable_prefix' => true,
                'enable_near' => true,
                'near_distance' => 3,
                'show_summaries' => true,
                'books_per_page' => 12,
                'default_status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('library_books')) {
            Schema::create('library_books', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->string('slug', 160)->unique();
                $table->string('locale', 12)->default('ar');
                $table->string('title', 255);
                $table->text('summary')->nullable();
                $table->string('cover_path', 255)->nullable();
                $table->string('cover_alt', 255)->nullable();
                $table->string('status', 16)->default('draft');
                $table->integer('sort_order')->default(0);
                $table->timestamps();
                $table->index('status');
                $table->index('locale');
            });
        }

        if (! Schema::hasTable('library_book_translations')) {
            Schema::create('library_book_translations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('book_id')->constrained('library_books')->cascadeOnDelete();
                $table->string('locale', 12);
                $table->string('slug', 160)->nullable();
                $table->string('title', 255)->nullable();
                $table->text('summary')->nullable();
                $table->string('cover_path', 255)->nullable();
                $table->string('cover_alt', 255)->nullable();
                $table->string('seo_title', 255)->nullable();
                $table->text('seo_description')->nullable();
                $table->timestamps();
                $table->unique(['book_id', 'locale']);
                $table->index(['locale', 'slug']);
            });
        }

        if (! Schema::hasTable('library_chapters')) {
            Schema::create('library_chapters', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->foreignId('book_id')->constrained('library_books')->cascadeOnDelete();
                $table->string('slug', 160);
                $table->string('locale', 12)->default('ar');
                $table->string('title', 255);
                $table->text('summary')->nullable();
                $table->string('status', 16)->default('draft');
                $table->integer('sort_order')->default(0);
                $table->timestamps();
                $table->unique(['book_id', 'slug']);
                $table->index(['book_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('library_chapter_translations')) {
            Schema::create('library_chapter_translations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('chapter_id')->constrained('library_chapters')->cascadeOnDelete();
                $table->string('locale', 12);
                $table->string('slug', 160)->nullable();
                $table->string('title', 255)->nullable();
                $table->text('summary')->nullable();
                $table->timestamps();
                $table->unique(['chapter_id', 'locale']);
                $table->index(['locale', 'slug']);
            });
        }

        if (! Schema::hasTable('library_lessons')) {
            Schema::create('library_lessons', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->foreignId('chapter_id')->constrained('library_chapters')->cascadeOnDelete();
                $table->string('slug', 160);
                $table->string('locale', 12)->default('ar');
                $table->string('title', 255);
                $table->text('summary')->nullable();
                $table->longText('content')->nullable();
                $table->string('content_format', 16)->default('html');
                $table->unsignedInteger('word_count')->default(0);
                $table->unsignedSmallInteger('page_count')->default(0);
                $table->string('status', 16)->default('draft');
                $table->integer('sort_order')->default(0);
                $table->timestamps();
                $table->unique(['chapter_id', 'slug']);
                $table->index(['chapter_id', 'sort_order']);
                $table->index('status');
            });
        }

        if (! Schema::hasTable('library_lesson_translations')) {
            Schema::create('library_lesson_translations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('lesson_id')->constrained('library_lessons')->cascadeOnDelete();
                $table->string('locale', 12);
                $table->string('slug', 160)->nullable();
                $table->string('title', 255)->nullable();
                $table->text('summary')->nullable();
                $table->longText('content')->nullable();
                $table->string('content_format', 16)->default('html');
                $table->unsignedInteger('word_count')->default(0);
                $table->unsignedSmallInteger('page_count')->default(0);
                $table->timestamps();
                $table->unique(['lesson_id', 'locale']);
                $table->index(['locale', 'slug']);
            });
        }

        if (! Schema::hasTable('library_lesson_pages')) {
            Schema::create('library_lesson_pages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('lesson_id')->constrained('library_lessons')->cascadeOnDelete();
                $table->string('locale', 12);
                $table->unsignedSmallInteger('page_number');
                $table->longText('content');
                $table->unsignedInteger('word_count')->default(0);
                $table->timestamps();
                $table->unique(['lesson_id', 'locale', 'page_number']);
                $table->index(['lesson_id', 'locale']);
            });
        }

        if (! Schema::hasTable('library_media')) {
            Schema::create('library_media', function (Blueprint $table): void {
                $table->id();
                $table->string('public_id', 40)->unique();
                $table->unsignedBigInteger('book_id')->nullable();
                $table->unsignedBigInteger('lesson_id')->nullable();
                $table->string('locale', 12)->nullable();
                $table->string('kind', 16)->default('content');
                $table->string('path', 255);
                $table->string('alt', 255)->nullable();
                $table->text('caption')->nullable();
                $table->string('filename', 255)->nullable();
                $table->string('mime', 100)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->timestamps();
                $table->index('book_id');
                $table->index('lesson_id');
                $table->index(['kind', 'locale']);
            });
        }

        if (! Schema::hasTable('library_search_terms')) {
            Schema::create('library_search_terms', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('lesson_id')->constrained('library_lessons')->cascadeOnDelete();
                $table->unsignedBigInteger('media_id')->nullable();
                $table->string('locale', 12);
                $table->string('field', 16);
                $table->string('term', 120);
                $table->text('positions')->nullable();
                $table->timestamps();
                $table->index('term');
                $table->index(['lesson_id', 'locale']);
                $table->index(['locale', 'field']);
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'library_search_terms',
            'library_media',
            'library_lesson_pages',
            'library_lesson_translations',
            'library_lessons',
            'library_chapter_translations',
            'library_chapters',
            'library_book_translations',
            'library_books',
            'library_settings',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
