<?php

namespace Modules\QuickContact\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\QuickContact\Support\QuickContactSettings;

final class QuickContactAdminController extends Controller
{
    public function __construct(private readonly QuickContactSettings $settings) {}

    public function index(): View
    {
        return view('quick-contact::admin.settings', [
            'settings' => $this->settings->current(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'whatsapp_url' => ['nullable', 'string', 'max:500'],
            'location_url' => ['nullable', 'string', 'max:500'],
            'popup_text_ar' => ['nullable', 'string', 'max:500'],
            'popup_text_en' => ['nullable', 'string', 'max:500'],
        ]);

        $whatsappRaw = trim((string) ($data['whatsapp_url'] ?? ''));
        $locationRaw = trim((string) ($data['location_url'] ?? ''));
        $whatsapp = QuickContactSettings::normalizeWhatsapp($whatsappRaw);
        $location = QuickContactSettings::normalizeLocation($locationRaw);

        $errors = [];
        if ($whatsappRaw !== '' && $whatsapp === null) {
            $errors['whatsapp_url'] = __('quick-contact::admin.invalid_whatsapp');
        }
        if ($locationRaw !== '' && $location === null) {
            $errors['location_url'] = __('quick-contact::admin.invalid_location');
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $this->settings->update([
            'enabled' => $request->boolean('enabled'),
            'whatsapp_url' => $whatsapp,
            'location_url' => $location,
            'popup_text_ar' => $data['popup_text_ar'] ?? null,
            'popup_text_en' => $data['popup_text_en'] ?? null,
        ]);

        return back()->with('status', __('quick-contact::admin.saved'));
    }
}
