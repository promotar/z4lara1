<?php

namespace Modules\Seo\Listeners;

use Illuminate\Http\Request;
use Modules\Seo\Services\ContentSeoService;
use Modules\Seo\Services\SitemapInvalidator;

final class SaveContentMetaOnContentSaved
{
    public function __construct(
        private readonly ContentSeoService $contentSeo,
        private readonly SitemapInvalidator $invalidator,
    ) {
    }

    public function handle(mixed $request = null, mixed $type = null, mixed $id = null, mixed $locale = null): void
    {
        if ($request instanceof Request && is_string($type) && is_numeric($id)) {
            $this->contentSeo->save($request, $type, (int) $id, is_string($locale) && $locale !== '' ? $locale : null);
        }

        $this->invalidator->markDirty();
    }
}
