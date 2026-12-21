<!DOCTYPE html>
@php
    try {
        $platformSettings = app(\App\Platform\Core\Services\SettingsRepository::class)->values();
    } catch (\Throwable $exception) {
        $platformSettings = [];
    }

    $siteTitle = trim((string) ($platformSettings['general.site_title'] ?? '')) ?: (string) config('app.name');
    $tagline = trim((string) ($platformSettings['general.tagline'] ?? ''));
    $browserTitle = $tagline !== '' ? $siteTitle.' - '.$tagline : $siteTitle;
    $siteIcon = $platformSettings['general.site_icon'] ?? null;
    $activeLocale = $platformLocale ?? app()->getLocale();
    $isArabic = str_starts_with(strtolower((string) $activeLocale), 'ar');
@endphp
<html lang="{{ str_replace('_', '-', $activeLocale) }}" dir="{{ $platformDirection ?? app(\App\Platform\Core\Localization\PlatformLocale::class)->direction() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="application-name" content="{{ $siteTitle }}">

        <title>{{ $browserTitle }}</title>
        @if ($siteIcon)
            <link rel="icon" href="{{ $siteIcon }}">
        @else
            <link rel="icon" href="data:,">
        @endif

        @if ($isArabic)
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        <link rel="stylesheet" href="{{ asset('auth-brand-overrides.css') }}?v=20260721-account-responsive-audit-3">
        @include('platform.plugin-assets', ['scope' => 'guest', 'kind' => 'styles'])

        @if ($isArabic)
            <style>
                html[lang^="ar"] body,
html[lang^="ar"] body :not(i):not(svg):not(code):not(pre):not(kbd):not(samp):not(text):not(.fa):not(.fas):not(.far):not(.fab):not(.material-icons):not(.material-symbols-outlined):not([class^="fa-"]):not([class*=" fa-"]):not(.font-mono):not([class*="font-mono"]):not(textarea[spellcheck="false"]) {
                    font-family: 'Cairo', 'Figtree', ui-sans-serif, system-ui, sans-serif !important;
                }
                }
                .ui-auth-locale-bar {
                    position: fixed;
                    top: 14px;
                    inset-inline-end: 18px;
                    z-index: 30;
                    display: inline-flex;
                    align-items: center;
                    padding: .30rem .55rem;
                    border-radius: 999px;
                    background: rgba(255, 255, 255, .92);
                    color: #7f1d1d;
                    box-shadow: 0 8px 24px rgba(15, 23, 42, .10);
                }
            </style>
        @else
            <style>
                .ui-auth-locale-bar {
                    position: fixed;
                    top: 14px;
                    inset-inline-end: 18px;
                    z-index: 30;
                    display: inline-flex;
                    align-items: center;
                    padding: .30rem .55rem;
                    border-radius: 999px;
                    background: rgba(255, 255, 255, .92);
                    color: #7f1d1d;
                    box-shadow: 0 8px 24px rgba(15, 23, 42, .10);
                }
            </style>
        @endif
    </head>
    <body class="ui-auth-body">
        <div class="ui-auth-locale-bar">
            {{-- Language switcher moved to Settings. --}}
        </div>

        <main class="ui-auth-stage">
            <section class="ui-auth-card" aria-label="{{ __('core.auth.region') }} - {{ $siteTitle }}">
                <a href="{{ route('front.home') }}" class="ui-auth-logo" aria-label="{{ $siteTitle }}">
                    <x-application-logo />
                    <span class="ui-auth-logo-fallback">
                        <strong>{{ $siteTitle }}</strong>
                        @if ($tagline !== '')
                            <small>{{ $tagline }}</small>
                        @endif
                    </span>
                </a>

                {{ $slot }}
            </section>
        </main>
        @include('platform.plugin-assets', ['scope' => 'guest', 'kind' => 'scripts'])
    
        {{-- Keep mixed-language text readable without flipping its alignment:
         block elements keep the page direction; only bidi runs are recomputed.
         app.js adds dir="auto" to blocks, so this repairs it after load and
         keeps repairing it when dynamic content appears. --}}
    <style>.platform-plaintext{unicode-bidi:plaintext;direction:inherit;text-align:inherit}[data-auto-direction="true"]:not(input):not(textarea){direction:inherit!important;unicode-bidi:plaintext;text-align:inherit}</style>
    <script>
        (function () {
            var blocks = {H1:1,H2:1,H3:1,H4:1,H5:1,H6:1,P:1,LI:1,DT:1,DD:1,DIV:1,BLOCKQUOTE:1,FIGCAPTION:1,SUMMARY:1,TD:1,TH:1};

            function fix(element) {
                if (element && blocks[element.tagName] && element.getAttribute('dir') === 'auto') {
                    element.removeAttribute('dir');
                    element.classList.add('platform-plaintext');
                }
            }

            function scan(root) {
                if (!root.querySelectorAll) { return; }
                root.querySelectorAll('[data-auto-direction="true"]').forEach(fix);
            }

            scan(document);

            new MutationObserver(function (mutations) {
                mutations.forEach(function (mutation) {
                    if (mutation.type === 'attributes') {
                        fix(mutation.target);
                        return;
                    }
                    mutation.addedNodes.forEach(function (node) {
                        if (node.nodeType === 1) {
                            fix(node);
                            scan(node);
                        }
                    });
                });
            }).observe(document.documentElement, {
                subtree: true,
                attributes: true,
                attributeFilter: ['dir'],
                childList: true,
            });

            window.addEventListener('load', function () { scan(document); });
        })();
    </script>
</body>
</html>
