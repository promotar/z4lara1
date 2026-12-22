<?php

namespace Modules\ContentApi\Resources;

use Illuminate\Http\Request;
use Modules\ContentApi\Support\ApiException;
use Modules\ContentApi\Support\ApiResult;
use Modules\ContentApi\Support\Settings;
use Symfony\Component\HttpFoundation\Response;

abstract class AbstractContentApiResource implements ContentApiResource
{
    public function __construct(protected readonly Settings $settings)
    {
    }

    public function actions(): array
    {
        return ['read', 'write', 'media'];
    }

    public function enabled(): bool
    {
        return $this->settings->resourceEnabled($this->key());
    }

    public function restore(Request $request, string $id): ApiResult
    {
        throw new ApiException('not_supported', "The {$this->key()} resource does not support restore.", 405);
    }

    public function export(Request $request): Response
    {
        throw new ApiException('not_supported', "The {$this->key()} resource does not support export.", 405);
    }

    public function uploadMedia(Request $request, string $id): ApiResult
    {
        throw new ApiException('not_supported', "The {$this->key()} resource does not support media uploads.", 405);
    }

    public function deleteMedia(Request $request, string $id, string $mediaId): ApiResult
    {
        throw new ApiException('not_supported', "The {$this->key()} resource does not support media deletion.", 405);
    }
}
