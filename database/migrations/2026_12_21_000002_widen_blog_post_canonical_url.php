<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('blog_posts') && Schema::hasColumn('blog_posts', 'canonical_url')) {
            DB::statement('ALTER TABLE `blog_posts` MODIFY `canonical_url` VARCHAR(1024) NULL');
        }
    }

    public function down(): void
    {
        // Keep widened column; shortening could truncate existing canonical URLs.
    }
};
