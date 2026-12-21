<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('exhibition_artwork_media')) {
            return;
        }

        if (! Schema::hasColumn('exhibition_artwork_media', 'original_disk')) {
            Schema::table('exhibition_artwork_media', function (Blueprint $table): void {
                $table->string('original_disk', 32)->default('local')->after('disk');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('exhibition_artwork_media') && Schema::hasColumn('exhibition_artwork_media', 'original_disk')) {
            Schema::table('exhibition_artwork_media', function (Blueprint $table): void {
                $table->dropColumn('original_disk');
            });
        }
    }
};
