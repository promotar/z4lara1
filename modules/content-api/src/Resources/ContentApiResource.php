<?php

namespace Modules\ContentApi\Resources;

use Illuminate\Http\Request;
use Modules\ContentApi\Support\ApiResult;
use Symfony\Component\HttpFoundation\Response;

interface ContentApiResource
{
    public function key(): string;

    public function label(): string;

    public function description(): string;

    /** @return list<string> Action names; each becomes a "<key>:<action>" scope. */
    public function actions(): array;

    public function enabled(): bool;

    public function index(Request $request): ApiResult|Response;

    public function show(Request $request, string $id): ApiResult;

    public function store(Request $request): ApiResult;

    public function update(Request $request, string $id): ApiResult;

    public function destroy(Request $request, string $id): ApiResult;

    public function restore(Request $request, string $id): ApiResult;

    public function export(Request $request): Response;

    public function uploadMedia(Request $request, string $id): ApiResult;

    public function deleteMedia(Request $request, string $id, string $mediaId): ApiResult;
}
