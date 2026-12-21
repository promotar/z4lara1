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
            if (! Schema::hasColumn('chat_settings', 'tool_mode')) {
                $table->boolean('tool_mode')->default(true);
            }
            if (! Schema::hasColumn('chat_settings', 'agent_prompt')) {
                $table->text('agent_prompt')->nullable();
            }
            if (! Schema::hasColumn('chat_settings', 'max_tool_iterations')) {
                $table->unsignedTinyInteger('max_tool_iterations')->default(3);
            }
        });
    }

    public function down(): void
    {
        // Columns are kept; an explicit purge drops the table.
    }
};
