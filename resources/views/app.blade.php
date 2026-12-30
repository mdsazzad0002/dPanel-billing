<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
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
                background-color: oklch(0.985 0.003 265);
            }

            html.dark {
                background-color: oklch(0.165 0.014 272);
            }
        </style>

        {{-- The company's colour; resources/js/lib/brand.ts keeps it up to date after a save --}}
        <style id="brand">@if ($color = $page['props']['brand']['color'] ?? null)html:root, html.dark { --primary: {{ $color }}; --primary-foreground: {{ $page['props']['brand']['on_color'] }}; --ring: {{ $color }}; }@endif</style>

        {{-- Made from the logo or icon in Settings --}}
        @if ($favicon = \App\Support\SiteIcons::url('favicon.ico'))
        <link rel="icon" href="{{ $favicon }}" sizes="16x16 32x32 48x48">
        <link rel="icon" href="{{ \App\Support\SiteIcons::url('icon-32.png') }}" type="image/png" sizes="32x32">
        <link rel="icon" href="{{ \App\Support\SiteIcons::url('icon-192.png') }}" type="image/png" sizes="192x192">
        <link rel="apple-touch-icon" href="{{ \App\Support\SiteIcons::url('apple-touch-icon.png') }}">
        @endif
        <link rel="manifest" href="/site.webmanifest">
        <meta name="theme-color" content="{{ $page['props']['brand']['color'] ?? '#ffffff' }}">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ $page['props']['name'] ?? config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
