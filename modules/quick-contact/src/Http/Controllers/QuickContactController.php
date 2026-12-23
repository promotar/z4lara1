<?php

namespace Modules\QuickContact\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\QuickContact\Support\QuickContactSettings;

final class QuickContactController extends Controller
{
    public function __construct(private readonly QuickContactSettings $settings) {}

    public function config(Request $request): JsonResponse
    {
        return response()
            ->json([
                'ok' => true,
                'data' => $this->settings->publicConfig(app()->getLocale()),
            ])
            ->header('Cache-Control', 'no-store');
    }
}
