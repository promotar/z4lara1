<?php

namespace Modules\QuickContact;

use App\Platform\Core\Services\PluginRuntimeGate;
use Illuminate\Support\ServiceProvider;
use Modules\QuickContact\Support\QuickContactSettings;

final class QuickContactServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Modules\\QuickContact\\';
            if (! str_starts_with($class, $prefix)) {
                return;
            }
            $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
            $file = __DIR__.'/'.$relative.'.php';
            if (is_file($file)) {
                require_once $file;
            }
        });

        $this->mergeConfigFrom(dirname(__DIR__).'/config/quick-contact.php', 'quick-contact');
        $this->app->singleton(QuickContactSettings::class);
    }

    public function boot(): void
    {
        if (! $this->app->make(PluginRuntimeGate::class)->allows('quick-contact')) {
            return;
        }

        $root = dirname(__DIR__);
        $this->loadViewsFrom($root.'/resources/views', 'quick-contact');
        $this->loadTranslationsFrom($root.'/lang', 'quick-contact');
    }
}
