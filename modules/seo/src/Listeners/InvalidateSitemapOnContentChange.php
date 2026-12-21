<?php

namespace Modules\Seo\Listeners;

use Modules\Seo\Services\SitemapInvalidator;

final class InvalidateSitemapOnContentChange
{
    public function __construct(private readonly SitemapInvalidator $invalidator)
    {
    }

    public function handle(mixed ...$args): void
    {
        $this->invalidator->markDirty();
    }
}
