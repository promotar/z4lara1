<?php

namespace Modules\Seo\Analytics\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Seo\Analytics\Support\Settings;

final class PruneAnalyticsCommand extends Command
{
    protected $signature = 'analytics:prune {--days= : Override the configured retention period in days}';

    protected $description = 'Prune visitor analytics records older than the configured retention period.';

    public function handle(Settings $settings): int
    {
        $override = $this->option('days');
        $days = $override !== null && $override !== ''
            ? max(0, (int) $override)
            : (int) ($settings->current()['retention_days'] ?? 0);

        if (Schema::hasTable('analytics_geo_cache')) {
            DB::table('analytics_geo_cache')
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', now())
                ->delete();
        }

        if ($days <= 0) {
            $this->info('Analytics retention is disabled; nothing was pruned.');
            return self::SUCCESS;
        }

        $deleted = 0;
        $cutoff = now()->subDays($days);
        if (Schema::hasTable('analytics_pageviews')) {
            $deleted = DB::table('analytics_pageviews')->where('date', '<', $cutoff->toDateString())->delete();
        }
        $visitorsDeleted = 0;
        if (Schema::hasTable('analytics_visitors')) {
            $visitorsDeleted = DB::table('analytics_visitors')->where('last_seen_at', '<', $cutoff)->delete();
        }

        $this->info("Pruned {$deleted} page view record(s) and {$visitorsDeleted} visitor record(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
