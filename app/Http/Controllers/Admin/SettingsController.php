<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Platform\Core\Services\PlatformMailConfigurator;
use App\Platform\Core\Services\SettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

class SettingsController extends Controller
{
    public function index(SettingsRepository $settings): View
    {
        return view('admin.settings.index', [
            'isSuperAdmin' => (bool) request()->user()?->hasRole('super-admin'),
            'groups' => $settings->all(),
            'settingsPath' => $settings->path(),
            'coreUpdates' => app(\App\Platform\Core\Updates\CoreUpdateService::class)->state(),
        ]);
    }

    public function mediaLibrary(Request $request, SettingsRepository $settings): JsonResponse
    {
        $page = max(1, (int) $request->integer('page', 1));
        $perPage = (int) $request->integer('per_page', 60);
        $search = $request->string('search')->toString();

        return response()->json($settings->mediaLibraryPage($page, $perPage, $search));
    }

    public function update(Request $request, SettingsRepository $settings, PlatformMailConfigurator $mail): RedirectResponse
    {
        $request->validate([
            'settings' => ['required', 'array'],
            'files' => ['nullable', 'array'],
            'files.*.*' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,ico', 'max:2048'],
            'media' => ['nullable', 'array'],
            'remove_files' => ['nullable', 'array'],
            'settings.general.email_verification_required' => ['nullable', 'boolean'],
            'settings.mail.smtp_enabled' => ['nullable', 'boolean'],
            'settings.mail.smtp_host' => ['nullable', 'required_if:settings.mail.smtp_enabled,1', 'string', 'max:255'],
            'settings.mail.smtp_port' => ['nullable', 'required_if:settings.mail.smtp_enabled,1', 'integer', 'min:1', 'max:65535'],
            'settings.mail.smtp_encryption' => ['nullable', 'required_if:settings.mail.smtp_enabled,1', 'in:tls,smtps,none'],
            'settings.mail.smtp_username' => ['nullable', 'string', 'max:255'],
            'settings.mail.smtp_password' => ['nullable', 'string', 'max:4000'],
            'settings.mail.smtp_timeout' => ['nullable', 'integer', 'min:1', 'max:300'],
            'settings.mail.from_address' => ['nullable', 'required_if:settings.mail.smtp_enabled,1', 'email', 'max:255'],
            'settings.mail.from_name' => ['nullable', 'required_if:settings.mail.smtp_enabled,1', 'string', 'max:255'],
        ]);

        $payload = $request->input('settings', []);

        // Site language is a super-admin-only setting.
        if (! $request->user()?->hasRole('super-admin')) {
            unset($payload['general']['site_language']);
        }

        $settings->update(
            $payload,
            $request->file('files', []),
            $request->input('remove_files', []),
            $request->input('media', []),
            $request->user()?->id,
            'admin.settings',
        );
        $mail->apply();
        return back()->with('status', $this->message($settings, 'تم حفظ الإعدادات بنجاح.', 'Settings saved successfully.'));
    }

    public function testMail(Request $request, SettingsRepository $settings, PlatformMailConfigurator $mail): RedirectResponse
    {
        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:255'],
        ]);
        $values = $settings->values();
        if (! filter_var($values['mail.smtp_enabled'] ?? false, FILTER_VALIDATE_BOOL)) {
            return back()->withErrors(['test_email' => __('core.settings.validation.smtp_not_ready')])->withFragment('settings-mail');
        }

        try {
            $mail->apply();
            $applicationName = (string) config('app.name');
            Mail::raw('This is a test message from the '.$applicationName.' platform SMTP settings.', function ($message) use ($validated, $applicationName): void {
                $message->to($validated['test_email'])->subject($applicationName.' SMTP test');
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['test_email' => __('core.settings.validation.smtp_test_failed').$exception->getMessage()])->withFragment('settings-mail');
        }

        return back()->with('status', __('core.settings.flash.test_sent'))->withFragment('settings-mail');
    }

    public function updateMedia(Request $request, SettingsRepository $settings): RedirectResponse
    {
        $validated = $request->validate([
            'media_url' => ['required', 'string'],
            'alt_text' => ['nullable', 'string', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
            'caption' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $settings->updateMediaMetadata($validated['media_url'], $validated);

        return back()->with('status', $this->message($settings, 'تم حفظ بيانات السيو للصورة بنجاح.', 'Image SEO data saved successfully.'));
    }

    private function message(SettingsRepository $settings, string $arabic, string $english): string
    {
        return ($settings->values()['general.site_language'] ?? 'en') === 'ar' ? $arabic : $english;
    }
}
