<x-guest-layout>
    <div class="ui-auth-heading ui-auth-heading--password">
        <p class="ui-auth-kicker" data-i18n="core.auth.security_check">{{ __('core.auth.security_check') }}</p>
        <h1 data-i18n="core.auth.confirm_title">{{ __('core.auth.confirm_title') }}</h1>
        <p data-i18n="core.auth.confirm_subtitle">{{ __('core.auth.confirm_subtitle') }}</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" class="ui-auth-form ui-auth-form--password ui-auth-form--compact">
        @csrf

        <label class="ui-auth-field" for="password">
            <span data-i18n="core.auth.password">{{ __('core.auth.password') }}</span>
            <span class="ui-auth-password">
                <input
                    id="password"
                    type="password"
                    name="password"
                    required
                    autofocus
                    autocomplete="current-password"
                    placeholder="{{ __('core.auth.password_placeholder') }}"
                >
                <button type="button" data-auth-toggle-password aria-label="{{ __('core.auth.show_password') }}" aria-controls="password">{{ __('core.auth.show') }}</button>
            </span>
            <x-input-error :messages="$errors->get('password')" class="ui-auth-error" />
        </label>

        <button type="submit" class="ui-auth-submit" data-i18n="core.auth.confirm_continue">{{ __('core.auth.confirm_continue') }}</button>
    </form>
</x-guest-layout>
