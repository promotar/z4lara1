<?php

namespace Modules\Analytics;

use App\Platform\Core\Services\PluginRuntimeGate;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Modules\Analytics\Console\PruneAnalyticsCommand;
use Modules\Analytics\Http\Middleware\TrackVisit;
use Modules\Analytics\Services\GeoResolver;
use Modules\Analytics\Services\PageClassifier;
use Modules\Analytics\Services\SourceClassifier;
use Modules\Analytics\Services\UserAgentParser;
use Modules\Analytics\Services\VisitRecorder;
use Modules\Analytics\Support\Settings;

final class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Modules\\Analytics\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = __DIR__.'/'.$relative.'.php';
            if (is_file($file)) {
                require_once $file;
            }
        });

        $this->mergeConfigFrom(dirname(__DIR__).'/config/analytics.php', 'analytics');

        $this->app->singleton(Settings::class);
        $this->app->singleton(UserAgentParser::class);
        $this->app->singleton(SourceClassifier::class);
        $this->app->singleton(PageClassifier::class);
        $this->app->singleton(GeoResolver::class);
        $this->app->singleton(VisitRecorder::class);
    }

    public function boot(): void
    {
        if (! $this->app->make(PluginRuntimeGate::class)->allows('analytics')) {
            return;
        }

        $root = dirname(__DIR__);
        $this->loadViewsFrom($root.'/resources/views', 'analytics');
        $this->loadTranslationsFrom($root.'/lang', 'analytics');

        $this->app->make(Router::class)->pushMiddlewareToGroup('web', TrackVisit::class);

        if ($this->app->runningInConsole()) {
            $this->commands([PruneAnalyticsCommand::class]);
        }

        $this->app->booted(function (): void {
            try {
                $schedule = $this->app->make(Schedule::class);
                $schedule->command('analytics:prune')->dailyAt('03:15')->withoutOverlapping();
            } catch (\Throwable) {
            }
        });
    }
}
