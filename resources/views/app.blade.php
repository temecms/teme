<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(0.9875 0 0);
            }

            html.dark {
                background-color: oklch(0.185 0.002 260);
            }
        </style>

        {{-- Teme's own icon marks the admin's tab until a site uploads its own; a site's public pages never carry it. --}}
        <link rel="icon" href="/teme/icon.ico" sizes="any">
        <link rel="icon" href="/teme/icon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/teme/apple-touch-icon.png">

        {{-- The admin's shared modules, named for a plugin's own pages (issue 821): before any module script loads. --}}
        <script type="importmap" nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">{!! \App\Domain\Plugins\Pages\AdminKit::importMapJson() !!}</script>

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            {{-- The site's own title from the first paint; Teme only while the site has none (issue 167). --}}
            <title>{{ trim((string) ($page['props']['name'] ?? '')) ?: 'Teme' }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        {{-- An admin error page says what happened even where no script runs. --}}
        @isset($fallback)
            <noscript>
                <h1>{{ $fallback['title'] }}</h1>
                <p>{{ $fallback['text'] }}</p>
            </noscript>
        @endisset
        <x-inertia::app />
    </body>
</html>
