<?php

namespace Modules\ArtAssistant\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\ArtAssistant\Services\AssistantService;
use Modules\ArtAssistant\Support\Settings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class AssistantController extends Controller
{
    public function __construct(
        private readonly AssistantService $assistant,
        private readonly Settings $settings,
    ) {}

    public function index(Request $request): View
    {
        return view('art-assistant::index', [
            'sessions' => $this->assistant->sessions((int) $request->user()->id),
        ]);
    }

    public function start(Request $request): RedirectResponse
    {
        if (! $this->settings->enabled()) {
            return back()->with('error', __('art-assistant::chat.disabled'));
        }

        try {
            $session = $this->assistant->start((int) $request->user()->id);
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('assistant.show', $session->public_id);
    }

    public function show(Request $request, string $session): View
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);

        return view('art-assistant::chat', $this->assistant->viewData($row));
    }

    public function upload(Request $request, string $session): JsonResponse|RedirectResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);
        $maxKb = (int) $this->settings->current()['max_upload_kb'];

        $request->validate([
            'image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.$maxKb],
        ]);

        try {
            $result = $this->assistant->upload($row, $request->file('image'));
        } catch (\Throwable $exception) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
            }

            return back()->with('error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'analysis' => $result['analysis'],
                'crop' => $result['crop'],
                'preview' => route('assistant.media', ['session' => $row->public_id, 'kind' => 'display', 'v' => time()]),
            ]);
        }

        return back()->with('status', __('art-assistant::chat.analysis_ready_short'));
    }

    public function crop(Request $request, string $session): JsonResponse|RedirectResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);

        $data = $request->validate([
            'x' => ['required', 'numeric', 'min:0', 'max:95'],
            'y' => ['required', 'numeric', 'min:0', 'max:95'],
            'w' => ['required', 'numeric', 'min:5', 'max:100'],
            'h' => ['required', 'numeric', 'min:5', 'max:100'],
        ]);

        try {
            $crop = $this->assistant->recrop($row, $data);
        } catch (\Throwable $exception) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
            }

            return back()->with('error', $exception->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'crop' => $crop,
                'preview' => route('assistant.media', ['session' => $row->public_id, 'kind' => 'display', 'v' => time()]),
            ]);
        }

        return back()->with('status', __('art-assistant::chat.crop_saved'));
    }

    public function confirm(Request $request, string $session): RedirectResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);

        try {
            $this->assistant->confirmCrop($row);
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('assistant.show', $row->public_id)->with('status', __('art-assistant::chat.crop_confirmed_short'));
    }

    public function step(Request $request, string $session): RedirectResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);
        $values = $request->except(['_token', '_method']);

        try {
            $this->assistant->saveStep($row, $values, $request->file('evidence_file'));
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->route('assistant.show', $row->public_id);
    }

    public function back(Request $request, string $session): RedirectResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);
        $this->assistant->previousStep($row);

        return redirect()->route('assistant.show', $row->public_id);
    }

    public function suggest(Request $request, string $session): JsonResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);

        $data = $request->validate([
            'field' => ['required', 'string', 'max:64'],
            'current' => ['nullable', 'string', 'max:4000'],
        ]);

        try {
            $result = $this->assistant->suggest($row, $data['field'], (string) ($data['current'] ?? ''));
        } catch (\Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'value' => $result['value']]);
    }

    public function price(Request $request, string $session): JsonResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);

        try {
            $result = $this->assistant->priceHint($row);
        } catch (\Throwable $exception) {
            return response()->json(['ok' => false, 'message' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'hint' => $result]);
    }

    public function submit(Request $request, string $session): RedirectResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);

        try {
            $result = $this->assistant->submit($row);
        } catch (\Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if (! $result['ok']) {
            return back()->with('error', __('art-assistant::chat.missing_fields', [
                'fields' => implode('، ', array_map(static fn (string $f): string => __('art-assistant::fields.'.$f), $result['missing'])),
            ]));
        }

        return redirect()->route('assistant.show', $row->public_id)->with('status', __('art-assistant::chat.submitted'));
    }

    public function media(Request $request, string $session, string $kind): BinaryFileResponse
    {
        $row = $this->assistant->session($session, (int) $request->user()->id);

        $path = match ($kind) {
            'original' => $row->original_path,
            'thumb' => $row->thumb_path,
            default => $row->display_path,
        };

        abort_if($path === null, 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, max-age=60',
        ]);
    }
}
