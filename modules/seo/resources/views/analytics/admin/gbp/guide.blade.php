<x-app-layout>
    @php
        $tocIds = [
            'prerequisites',
            'step-project',
            'step-apis',
            'step-consent',
            'step-client',
            'step-connect',
            'step-location',
            'step-manual',
            'step-auto',
            'step-troubleshooting',
        ];
        $tocLabels = __('analytics::admin.guide.toc');
        $consoleLinks = [
            'project' => 'https://console.cloud.google.com/projectcreate',
            'library' => 'https://console.cloud.google.com/apis/library',
            'consent' => 'https://console.cloud.google.com/apis/credentials/consent',
            'credentials' => 'https://console.cloud.google.com/apis/credentials',
            'docs' => 'https://developers.google.com/my-business/content/prereqs',
        ];
    @endphp

    <div class="ana-admin gbp-admin gbp-guide-page">
        <header class="ana-head">
            <div>
                <span class="ana-eyebrow">{{ __('analytics::admin.guide.eyebrow') }} · v{{ config('analytics.version', '1.4.1') }}</span>
                <h1>{{ __('analytics::admin.guide.title') }}</h1>
                <p>{{ __('analytics::admin.guide.intro') }}</p>
            </div>
            <div class="gbp-head-actions">
                <span class="ana-badge {{ ! empty($settings['connected']) ? 'is-on' : 'is-off' }}">
                    {{ __('analytics::admin.gbp_connection_status') }}:
                    {{ ! empty($settings['connected']) ? __('analytics::admin.gbp_status_connected') : __('analytics::admin.gbp_status_disconnected') }}
                </span>
                <a href="{{ route('admin.plugins.analytics.gbp.index') }}" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.guide.back') }}</a>
            </div>
        </header>

        <div class="ana-notice is-info">{{ __('analytics::admin.guide.demo_note') }}</div>

        <section class="ana-card gbp-guide-redirect">
            <div class="gbp-guide-redirect__head">
                <h2>{{ __('analytics::admin.guide.redirect_title') }}</h2>
                <p class="ana-muted">{{ __('analytics::admin.guide.redirect_hint') }}</p>
            </div>
            <div class="gbp-copy-row">
                <input type="text" dir="ltr" readonly value="{{ $redirectUri }}" id="gbp-guide-redirect-uri" aria-label="{{ __('analytics::admin.guide.redirect_title') }}">
                <button type="button" class="ana-btn ana-btn--small" data-gbp-copy data-target="#gbp-guide-redirect-uri" data-copied="{{ __('analytics::admin.guide.copied') }}">{{ __('analytics::admin.guide.copy') }}</button>
            </div>
            <div class="gbp-copy-row gbp-copy-row--muted">
                <span>{{ __('analytics::admin.guide.origin_title') }}</span>
                <input type="text" dir="ltr" readonly value="{{ $siteOrigin }}" aria-label="{{ __('analytics::admin.guide.origin_title') }}">
            </div>
        </section>

        <nav class="ana-card gbp-guide-toc" aria-label="{{ __('analytics::admin.guide.toc_title') }}">
            <h2>{{ __('analytics::admin.guide.toc_title') }}</h2>
            <ol>
                @foreach ($tocIds as $index => $tocId)
                    <li>
                        <a href="#{{ $tocId }}">{{ is_array($tocLabels) ? ($tocLabels[$index] ?? '') : '' }}</a>
                    </li>
                @endforeach
            </ol>
        </nav>

        <section id="prerequisites" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.prerequisites_title') }}</h2>
            <ul class="gbp-guide-list">
                @foreach ((array) __('analytics::admin.guide.prerequisites_points') as $point)
                    <li>{{ $point }}</li>
                @endforeach
            </ul>
        </section>

        <section id="step-project" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.step1_title') }}</h2>
            <ol class="gbp-guide-list gbp-guide-list--numbered">
                @foreach ((array) __('analytics::admin.guide.step1_steps') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
            <div class="gbp-guide-links">
                <a href="{{ $consoleLinks['project'] }}" target="_blank" rel="noopener noreferrer" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.guide.step1_link') }}</a>
            </div>
        </section>

        <section id="step-apis" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.step2_title') }}</h2>
            <p>{{ __('analytics::admin.guide.step2_intro') }}</p>
            <ul class="gbp-guide-list">
                @foreach ((array) __('analytics::admin.guide.step2_apis') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
            <div class="ana-notice is-info gbp-guide-note">{{ __('analytics::admin.guide.step2_tip') }}</div>
            <div class="gbp-guide-links">
                <a href="{{ $consoleLinks['library'] }}" target="_blank" rel="noopener noreferrer" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.guide.step2_library_link') }}</a>
                <a href="{{ $consoleLinks['docs'] }}" target="_blank" rel="noopener noreferrer" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.guide.step2_docs_link') }}</a>
            </div>
        </section>

        <section id="step-consent" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.step3_title') }}</h2>
            <ol class="gbp-guide-list gbp-guide-list--numbered">
                @foreach ((array) __('analytics::admin.guide.step3_steps') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
            <div class="gbp-guide-links">
                <a href="{{ $consoleLinks['consent'] }}" target="_blank" rel="noopener noreferrer" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.guide.step3_link') }}</a>
            </div>
        </section>

        <section id="step-client" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.step4_title') }}</h2>
            <ol class="gbp-guide-list gbp-guide-list--numbered">
                @foreach ((array) __('analytics::admin.guide.step4_steps') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
            <div class="ana-notice is-info gbp-guide-note">{{ __('analytics::admin.guide.step4_tip') }}</div>
            <div class="gbp-guide-links">
                <a href="{{ $consoleLinks['credentials'] }}" target="_blank" rel="noopener noreferrer" class="ana-btn ana-btn--ghost ana-btn--small">{{ __('analytics::admin.guide.step4_link') }}</a>
            </div>
        </section>

        <section id="step-connect" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.step5_title') }}</h2>
            <ol class="gbp-guide-list gbp-guide-list--numbered">
                @foreach ((array) __('analytics::admin.guide.step5_steps') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
            <figure class="gbp-guide-figure">
                <img src="{{ route('admin.plugins.analytics.gbp.guide.image', ['image' => '01-connection']) }}" alt="{{ __('analytics::admin.guide.step5_shot') }}">
                <figcaption>{{ __('analytics::admin.guide.step5_shot') }}</figcaption>
            </figure>
        </section>

        <section id="step-location" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.step6_title') }}</h2>
            <ol class="gbp-guide-list gbp-guide-list--numbered">
                @foreach ((array) __('analytics::admin.guide.step6_steps') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
            <div class="ana-notice is-info gbp-guide-note">{{ __('analytics::admin.guide.step6_tip') }}</div>
            <figure class="gbp-guide-figure">
                <img src="{{ route('admin.plugins.analytics.gbp.guide.image', ['image' => '02-account-location']) }}" alt="{{ __('analytics::admin.guide.step6_shot') }}">
                <figcaption>{{ __('analytics::admin.guide.step6_shot') }}</figcaption>
            </figure>
        </section>

        <section id="step-manual" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.step7_title') }}</h2>
            <ol class="gbp-guide-list gbp-guide-list--numbered">
                @foreach ((array) __('analytics::admin.guide.step7_steps') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ol>
            <div class="ana-notice is-info gbp-guide-note">{{ __('analytics::admin.guide.step7_tip') }}</div>
            <figure class="gbp-guide-figure">
                <img src="{{ route('admin.plugins.analytics.gbp.guide.image', ['image' => '03-manual-publish']) }}" alt="{{ __('analytics::admin.guide.step7_shot') }}">
                <figcaption>{{ __('analytics::admin.guide.step7_shot') }}</figcaption>
            </figure>
        </section>

        <section id="step-auto" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.step8_title') }}</h2>
            <ul class="gbp-guide-list">
                @foreach ((array) __('analytics::admin.guide.step8_steps') as $line)
                    <li>{{ $line }}</li>
                @endforeach
            </ul>
            <figure class="gbp-guide-figure">
                <img src="{{ route('admin.plugins.analytics.gbp.guide.image', ['image' => '04-publications']) }}" alt="{{ __('analytics::admin.guide.step8_shot') }}">
                <figcaption>{{ __('analytics::admin.guide.step8_shot') }}</figcaption>
            </figure>
        </section>

        <section id="step-troubleshooting" class="ana-card gbp-guide-step">
            <h2>{{ __('analytics::admin.guide.troubleshooting_title') }}</h2>
            <div class="ana-table-wrap">
                <table class="ana-table gbp-guide-table">
                    <thead>
                        <tr>
                            @foreach ((array) __('analytics::admin.guide.troubleshooting_headers') as $header)
                                <th>{{ $header }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ((array) __('analytics::admin.guide.troubleshooting_rows') as $row)
                            <tr>
                                @foreach ((array) $row as $cellIndex => $cell)
                                    <td>
                                        @if ($cellIndex === 0)
                                            <strong class="gbp-guide-issue" dir="ltr">{{ $cell }}</strong>
                                        @else
                                            {{ $cell }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

    </div>
</x-app-layout>
