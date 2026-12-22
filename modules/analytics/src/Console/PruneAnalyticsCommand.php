<?php

namespace Modules\Analytics\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Analytics\Support\Settings;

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
        if (Schema::hasTable('analytics_pageviews')) {
            $cutoff = now()->subDays($days)->toDateString();
            $deleted = DB::table('analytics_pageviews')->where('date', '<', $cutoff)->delete();
        }

        $this->info("Pruned {$deleted} analytics record(s) older than {$days} day(s).");

        return self::SUCCESS;
    }
}
