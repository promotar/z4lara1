<x-guest-layout>
    <div class="ui-auth-heading ui-auth-heading--password">
        <h1 data-i18n="core.auth.forgot_title">{{ __('core.auth.forgot_title') }}</h1>
        <p data-i18n="core.auth.forgot_subtitle">{{ __('core.auth.forgot_subtitle') }}</p>
    </div>

    <x-auth-session-status class="ui-auth-status ui-auth-status--success" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="ui-auth-form ui-auth-form--password">
        @csrf

        <label class="ui-auth-field" for="email">
            <span data-i18n="core.auth.email">{{ __('core.auth.email') }}</span>
            <span class="ui-auth-input-wrap">
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    required
                    autofocus
                    autocomplete="username"
                    placeholder="{{ __('core.auth.email_placeholder') }}"
                >
            </span>
            <x-input-error :messages="$errors->get('email')" class="ui-auth-error" />
        </label>

        <button type="submit" class="ui-auth-submit" data-i18n="core.auth.send_reset_link">{{ __('core.auth.send_reset_link') }}</button>

        <div class="ui-auth-divider"><span data-i18n="core.common.or">{{ __('core.common.or') }}</span></div>

        <p class="ui-auth-switch ui-auth-switch--back">
            <a href="{{ route('login') }}">
                <span aria-hidden="true">←</span>
                <span data-i18n="core.auth.back_to_sign_in">{{ __('core.auth.back_to_sign_in') }}</span>
            </a>
        </p>
    </form>
</x-guest-layout>
