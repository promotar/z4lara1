<?php

namespace Modules\Seo\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Seo\Services\ContentSeoService;
use Modules\Seo\Services\SeoContentTypeRegistry;
use Modules\Seo\Services\SitemapInvalidator;

final class ContentMetaController extends Controller
{
    public function show(
        string $type,
        int $id,
        ContentSeoService $contentSeo,
        SeoContentTypeRegistry $types,
    ): JsonResponse {
        abort_unless($types->has($type), 404);

        $locale = request()->query('locale');
        $meta = $contentSeo->override($type, $id, is_string($locale) && $locale !== '' ? $locale : null);

        return response()->json([
            'type' => $type,
            'id' => $id,
            'meta' => $meta,
        ]);
    }

    public function save(
        Request $request,
        string $type,
        int $id,
        ContentSeoService $contentSeo,
        SeoContentTypeRegistry $types,
        SitemapInvalidator $invalidator,
    ): JsonResponse {
        abort_unless($types->has($type), 404);

        $locale = $request->input('locale');
        $contentSeo->save($request, $type, $id, is_string($locale) && $locale !== '' ? $locale : null);
        $invalidator->markDirty();

        return response()->json([
            'saved' => true,
            'message' => __('seo::ui.meta_saved'),
        ]);
    }
}
