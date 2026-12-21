<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('art_assistant_settings')) {
            Schema::create('art_assistant_settings', function (Blueprint $table): void {
                $table->id();
                $table->boolean('enabled')->default(true);
                $table->string('base_url', 255)->nullable();
                $table->string('model', 160)->default('z4flash');
                $table->string('vision_model', 160)->nullable();
                $table->text('api_key')->nullable();
                $table->decimal('temperature', 3, 2)->default(0.30);
                $table->unsignedInteger('max_tokens')->default(8192);
                $table->unsignedInteger('max_upload_kb')->default(20480);
                $table->unsignedSmallInteger('display_max_px')->default(2000);
                $table->unsignedSmallInteger('thumb_max_px')->default(600);
                $table->json('prompts')->nullable();
                $table->timestamps();
            });

            DB::table('art_assistant_settings')->insert([
                'id' => 1,
                'enabled' => true,
                'base_url' => '',
                'model' => 'z4flash',
                'vision_model' => 'z4flash',
                'api_key' => null,
                'temperature' => 0.30,
                'max_tokens' => 8192,
                'max_upload_kb' => 20480,
                'display_max_px' => 2000,
                'thumb_max_px' => 600,
                'prompts' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('art_assistant_sessions')) {
            Schema::create('art_assistant_sessions', function (Blueprint $table): void {
                $table->id();
                $table->char('public_id', 36)->unique();
                $table->unsignedBigInteger('core_user_id');
                $table->unsignedBigInteger('artist_identity_id')->nullable();
                $table->unsignedBigInteger('artwork_id')->nullable();
                $table->char('artwork_public_id', 36)->nullable();
                $table->char('draft_key', 36);
                $table->string('state', 24)->default('active');
                $table->string('step_key', 64)->nullable();
                $table->unsignedInteger('step_index')->default(0);
                $table->string('original_path', 255)->nullable();
                $table->string('display_path', 255)->nullable();
                $table->string('thumb_path', 255)->nullable();
                $table->string('original_name', 255)->nullable();
                $table->string('mime_type', 64)->nullable();
                $table->unsignedInteger('image_width')->nullable();
                $table->unsignedInteger('image_height')->nullable();
                $table->json('crop_box')->nullable();
                $table->json('analysis')->nullable();
                $table->json('answers')->nullable();
                $table->char('media_public_id', 36)->nullable();
                $table->json('price_hint')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();

                $table->index('core_user_id');
                $table->index('state');
                $table->index('artwork_id');
            });
        }

        if (! Schema::hasTable('art_assistant_messages')) {
            Schema::create('art_assistant_messages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('session_id')->constrained('art_assistant_sessions')->cascadeOnDelete();
                $table->string('role', 16);
                $table->string('field_key', 64)->nullable();
                $table->longText('content');
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['session_id', 'id']);
            });
        }
    }

    public function down(): void
    {
        // Additive migration; the platform purge removes declared tables.
    }
};
