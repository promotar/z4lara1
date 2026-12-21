<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('chat_sources')) {
            return;
        }

        Schema::table('chat_sources', function (Blueprint $table): void {
            if (! Schema::hasColumn('chat_sources', 'source_date')) {
                $table->timestamp('source_date')->nullable();
                $table->index('source_date');
            }
        });
    }

    public function down(): void
    {
        // Additive migration.
    }
};
