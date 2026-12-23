<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('analytics_visitors')) {
            Schema::create('analytics_visitors', function (Blueprint $table): void {
                $table->id();
                $table->char('visitor_hash', 64)->unique();
                $table->timestamp('first_seen_at')->index();
                $table->timestamp('last_seen_at')->index();
                $table->unsignedInteger('visits_count')->default(0);
                $table->unsignedBigInteger('pageviews_count')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('analytics_pageviews')) {
            if (! Schema::hasColumn('analytics_pageviews', 'visitor_type')) {
                Schema::table('analytics_pageviews', function (Blueprint $table): void {
                    $table->string('visitor_type', 20)->default('new')->after('visitor_hash');
                });
            }
            try {
                DB::statement('CREATE INDEX analytics_pageviews_visitor_type_idx ON analytics_pageviews (visitor_type)');
            } catch (\Throwable) {
                // Index may already exist on re-run.
            }
            try {
                DB::statement('CREATE INDEX analytics_pageviews_date_visitor_type_idx ON analytics_pageviews (date, visitor_type)');
            } catch (\Throwable) {
            }
            try {
                $hasVisitors = DB::table('analytics_visitors')->exists();
                if (! $hasVisitors) {
                    DB::statement(
                        'INSERT INTO analytics_visitors (visitor_hash, first_seen_at, last_seen_at, visits_count, pageviews_count, created_at, updated_at) '
                        .'SELECT visitor_hash, MIN(visited_at), MAX(visited_at), COUNT(DISTINCT session_hash), COUNT(*), NOW(), NOW() '
                        .'FROM analytics_pageviews GROUP BY visitor_hash'
                    );
                }
            } catch (\Throwable) {
                // Backfill is best-effort; new visits are tracked live.
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('analytics_pageviews')) {
            foreach (['analytics_pageviews_date_visitor_type_idx', 'analytics_pageviews_visitor_type_idx'] as $index) {
                try {
                    DB::statement("DROP INDEX {$index} ON analytics_pageviews");
                } catch (\Throwable) {
                }
            }
            if (Schema::hasColumn('analytics_pageviews', 'visitor_type')) {
                Schema::table('analytics_pageviews', function (Blueprint $table): void {
                    $table->dropColumn('visitor_type');
                });
            }
        }
        Schema::dropIfExists('analytics_visitors');
    }
};
