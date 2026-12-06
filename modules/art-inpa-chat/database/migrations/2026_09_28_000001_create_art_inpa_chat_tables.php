<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('art_chat_settings')) {
            Schema::create('art_chat_settings', function (Blueprint $table) {
                $table->unsignedInteger('id')->primary();
                $table->text('payload');
            });
        }
        if (! Schema::hasTable('art_chat_plans')) {
            Schema::create('art_chat_plans', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->boolean('enabled')->default(true);
                $table->string('timezone', 64)->default('Asia/Amman');
                $table->unsignedTinyInteger('reset_hour')->default(0);
                $table->unsignedTinyInteger('week_start')->default(1);
                $table->unsignedTinyInteger('month_day')->default(1);
                foreach (['daily', 'weekly', 'monthly'] as $period) {
                    $table->unsignedInteger($period.'_messages')->nullable();
                    $table->unsignedBigInteger($period.'_tokens')->nullable();
                }
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('art_chat_profiles')) {
            Schema::create('art_chat_profiles', function (Blueprint $table) {
                $table->unsignedBigInteger('user_id')->primary();
                $table->unsignedBigInteger('plan_id')->nullable()->index();
                $table->string('custom_instructions', 1000)->default('');
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('art_chat_conversations')) {
            Schema::create('art_chat_conversations', function (Blueprint $table) {
                $table->uuid('chat_id')->primary();
                $table->unsignedBigInteger('user_id');
                $table->string('agent_id', 64);
                $table->string('title', 160);
                $table->boolean('has_messages')->default(false);
                $table->timestamps();
                $table->index(['user_id', 'updated_at']);
            });
        }
        if (! Schema::hasTable('art_chat_usage')) {
            Schema::create('art_chat_usage', function (Blueprint $table) {
                $table->uuid('request_id')->primary();
                $table->unsignedBigInteger('user_id');
                $table->uuid('chat_id')->index();
                $table->string('fingerprint', 64);
                $table->unsignedInteger('input_tokens');
                $table->string('status', 16)->default('reserved');
                $table->timestamps();
                $table->index(['user_id', 'created_at', 'status']);
            });
        }
        if (! DB::table('art_chat_plans')->exists()) {
            DB::table('art_chat_plans')->insert([
                'name' => 'البكج الأساسي', 'enabled' => true, 'timezone' => 'Asia/Amman',
                'reset_hour' => 0, 'week_start' => 1, 'month_day' => 1,
                'daily_messages' => 30, 'weekly_messages' => null, 'monthly_messages' => null,
                'daily_tokens' => 20000, 'weekly_tokens' => 100000, 'monthly_tokens' => 300000,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (['usage', 'conversations', 'profiles', 'plans', 'settings'] as $table) {
            Schema::dropIfExists('art_chat_'.$table);
        }
    }
};
