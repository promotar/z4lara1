<x-app-layout>
    <div class="quick-contact-admin">
        <header class="quick-contact-admin__head">
            <span class="quick-contact-admin__eyebrow">Quick Contact</span>
            <h1>{{ __('quick-contact::admin.title') }}</h1>
            <p>{{ __('quick-contact::admin.subtitle') }}</p>
        </header>

        @if (session('status'))
            <div class="quick-contact-admin__notice is-success">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="quick-contact-admin__notice is-error">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('admin.plugins.quick-contact.update') }}" class="quick-contact-admin__form">
            @csrf

            <section class="quick-contact-admin__section">
                <h2>{{ __('quick-contact::admin.links_title') }}</h2>
                <div class="quick-contact-admin__note">{{ __('quick-contact::admin.links_hint') }}</div>

                <div class="quick-contact-admin__grid">
                    <label class="quick-contact-admin__check">
                        <input type="checkbox" name="enabled" value="1" @checked(! empty($settings['enabled']))>
                        <span>{{ __('quick-contact::admin.enabled') }}</span>
                    </label>
                </div>

                <label>
                    <span>{{ __('quick-contact::admin.whatsapp_url') }}</span>
                    <input type="text" dir="ltr" name="whatsapp_url" maxlength="500" value="{{ old('whatsapp_url', $settings['whatsapp_url'] ?? '') }}" placeholder="https://wa.me/123...">
                    <small>{{ __('quick-contact::admin.whatsapp_hint') }}</small>
                </label>

                <label>
                    <span>{{ __('quick-contact::admin.location_url') }}</span>
                    <input type="text" dir="ltr" name="location_url" maxlength="500" value="{{ old('location_url', $settings['location_url'] ?? '') }}" placeholder="https://maps.google.com/...">
                    <small>{{ __('quick-contact::admin.location_hint') }}</small>
                </label>
            </section>

            <section class="quick-contact-admin__section">
                <h2>{{ __('quick-contact::admin.popup_title') }}</h2>
                <div class="quick-contact-admin__note">{{ __('quick-contact::admin.popup_hint') }}</div>

                <label>
                    <span>{{ __('quick-contact::admin.popup_text_ar') }}</span>
                    <input type="text" name="popup_text_ar" maxlength="500" value="{{ old('popup_text_ar', $settings['popup_text_ar'] ?? '') }}" placeholder="{{ __('quick-contact::front.popup_both') }}">
                </label>

                <label>
                    <span>{{ __('quick-contact::admin.popup_text_en') }}</span>
                    <input type="text" dir="ltr" name="popup_text_en" maxlength="500" value="{{ old('popup_text_en', $settings['popup_text_en'] ?? '') }}" placeholder="Chat with us on WhatsApp or visit our location">
                </label>
            </section>

            <div class="quick-contact-admin__actions">
                <button type="submit" class="quick-contact-admin__save">{{ __('quick-contact::admin.save') }}</button>
            </div>
        </form>
    </div>
</x-app-layout>
