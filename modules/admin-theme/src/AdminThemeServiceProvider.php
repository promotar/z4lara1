<?php

namespace Modules\AdminTheme;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AdminThemeServiceProvider extends ServiceProvider
{
    private const CURRENT_SLUG = 'admin-theme';

    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        View::addNamespace('admin-theme', dirname(__DIR__).'/resources/views');

        View::composer(['layouts.app', 'components.page-builder-focus-layout'], function (): void {
            $css = $this->stylesheet('admin-theme.css');
            $navigationCss = $this->stylesheet('admin-navigation.css');
            $pageCss = $this->stylesheet('admin-pages.css');

            if ($css === null) {
                return;
            }

            view()->startPush('styles');
            echo '<style data-plugin-admin-style="admin-theme">'.PHP_EOL.$css.PHP_EOL.'</style>';
            if ($navigationCss !== null) {
                echo '<style data-plugin-admin-component="admin-navigation">'.PHP_EOL
                    .$navigationCss
                    .PHP_EOL.'</style>';
            }
            if ($pageCss !== null) {
                echo '<style data-plugin-admin-component="admin-pages">'.PHP_EOL
                    .$pageCss
                    .PHP_EOL.'</style>';
            }
            echo '<style data-plugin-admin-settings="admin-theme">'.PHP_EOL
                .$this->app->make(ThemeSettings::class)->css()
                .PHP_EOL.'</style>';
            view()->stopPush();
        });
    }


    private function stylesheet(string $filename): ?string
    {
        $path = __DIR__.'/../resources/css/'.$filename;

        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        return (string) file_get_contents($path);
    }
}
