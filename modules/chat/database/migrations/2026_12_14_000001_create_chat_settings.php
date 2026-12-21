<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('chat_settings')) {
            return;
        }

        Schema::create('chat_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(true);
            $table->string('chat_name', 120)->nullable();
            $table->text('welcome_message')->nullable();
            $table->string('placeholder', 160)->nullable();
            $table->string('accent_color', 16)->default('#7c1d1d');
            $table->string('position', 8)->default('right');
            $table->string('base_url', 255)->nullable();
            $table->text('api_key')->nullable();
            $table->string('model', 160)->nullable();
            $table->string('reasoning_effort', 16)->default('none');
            $table->unsignedInteger('max_tokens_per_reply')->default(512);
            $table->unsignedInteger('session_token_limit')->default(20000);
            $table->decimal('temperature', 3, 2)->default(0.70);
            $table->text('system_prompt')->nullable();
            $table->unsignedTinyInteger('max_history')->default(12);
            $table->unsignedInteger('max_input_chars')->default(2000);
            $table->unsignedTinyInteger('rate_limit')->default(20);
            $table->timestamps();
        });

        DB::table('chat_settings')->insert([
            'id' => 1,
            'enabled' => true,
            'chat_name' => null,
            'welcome_message' => null,
            'placeholder' => null,
            'accent_color' => '#7c1d1d',
            'position' => 'right',
            'base_url' => null,
            'api_key' => null,
            'model' => 'z4flash',
            'reasoning_effort' => 'none',
            'max_tokens_per_reply' => 512,
            'session_token_limit' => 20000,
            'temperature' => 0.70,
            'system_prompt' => null,
            'max_history' => 12,
            'max_input_chars' => 2000,
            'rate_limit' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // The table is dropped only by an explicit platform purge.
    }
};
