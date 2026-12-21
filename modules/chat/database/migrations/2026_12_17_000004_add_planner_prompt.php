<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_settings')) {
            return;
        }

        Schema::table('chat_settings', function (Blueprint $table): void {
            if (! Schema::hasColumn('chat_settings', 'planner_prompt')) {
                $table->text('planner_prompt')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Columns are kept; an explicit purge drops the table.
    }
};
