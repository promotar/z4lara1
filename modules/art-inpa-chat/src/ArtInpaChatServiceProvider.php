<?php

namespace Modules\ArtInpaChat;

use App\Platform\Core\Services\PluginRuntimeGate;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

final class ArtInpaChatServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        foreach (['ChatError', 'Settings', 'AgentCatalog', 'Identity', 'PrivateFileStore', 'TransientStore', 'ErrorTrace', 'TokenCounter', 'Quota', 'ConversationStore', 'Gateway', 'ChatService', 'UserDeletionParticipant', 'PruneTransient', 'Http/ChatMiddleware', 'Http/ChatThrottle', 'Http/ChatController', 'Http/AdminController'] as $file) {
            require_once __DIR__.'/'.$file.'.php';
        }
        $this->app->scoped(Settings::class);
        $this->app->singleton(UserDeletionParticipant::class);
        $this->app->tag(UserDeletionParticipant::class, \App\Platform\Core\Contracts\UserDeletionParticipant::class);
    }

    public function boot(): void
    {
        if (! $this->app->make(PluginRuntimeGate::class)->allows('art-inpa-chat')) return;
        $this->loadViewsFrom(dirname(__DIR__).'/resources/views', 'art-inpa-chat');
        $this->commands([PruneTransient::class]);
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('art-inpa-chat:prune')->hourly()->withoutOverlapping();
        });
    }
}
