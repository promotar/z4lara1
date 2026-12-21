<?php

namespace Modules\Seo\Listeners;

use Modules\Seo\Services\SitemapInvalidator;

final class InvalidateSitemapOnModelEvent
{
    public function __construct(private readonly SitemapInvalidator $invalidator)
    {
    }

    public function handle(mixed $eventName = null, mixed $payload = null): void
    {
        $model = is_array($payload) ? ($payload[0] ?? null) : $payload;

        if (! is_object($model)) {
            return;
        }

        $class = get_class($model);

        if (str_starts_with($class, 'Modules\\Seo\\Models\\')
            || str_starts_with($class, 'App\\Platform\\Core\\Models\\')
            || str_starts_with($class, 'Illuminate\\')
            || $class === 'App\\Models\\User') {
            return;
        }

        $this->invalidator->markDirty();
    }
}
