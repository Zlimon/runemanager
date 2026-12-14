@php
    // Resolve the effective resource pack + dark mode for the current viewer so
    // the <html> theme is correct on first paint for EVERY page — including the
    // auth pages, which don't mount AppLayout (the client-side toggler). Mirrors
    // App\Http\Middleware\HandleInertiaRequests::share().
    $user = auth()->user();
    $pack = \App\Models\ResourcePack::effectiveFor($user);
    // Same precedence as the Inertia share: user toggle > guest cookie >
    // instance default > pack flag (see App\Support\Instance::resolveDarkMode).
    $darkMode = \App\Support\Instance::resolveDarkMode($user, $pack);
    // Vanilla gets its own fixed DaisyUI theme; everything else rides on
    // the light/dark base pair (see App\Support\Instance::themeFor).
    $theme = \App\Support\Instance::themeFor($pack, $darkMode);
@endphp
<!DOCTYPE html>
{{-- `has-pack` gates the pack-derived surface colours in app.css, so the
     untextured interface resolves straight to DaisyUI tokens instead. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      class="{{ $darkMode ? 'dark' : '' }} {{ $pack ? 'has-pack' : 'no-pack' }}"
      data-theme="{{ $theme }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title data-inertia>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @routes
        {{-- Client-facing Reverb connection details, read at runtime so one built
             image serves any host. Never includes the app secret. --}}
        <script>window.__reverb = @json(\App\Support\Instance::reverbClientConfig());</script>
        {{-- Sentry's browser options, read at runtime like Reverb's; null sends nothing. --}}
        <script>window.__sentry = @json(\App\Support\Instance::sentryClientConfig());</script>
        @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/css/app.css', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead

        @if ($stylesheetUrl = $pack?->stylesheetUrl())
            {{-- Cache-busted on the CSS file's mtime (see ResourcePack::stylesheetUrl). --}}
            <link rel="stylesheet" href="{{ $stylesheetUrl }}">
            @if ($pack->background_color || $pack->accent_color)
                {{-- Pack palette extracted at install time — emitted as CSS variables so
                     flat container backgrounds can pick up the pack's colour without
                     reaching for textured tiles. See app.css for the consumers. --}}
                <style>
                    :root {
                        @if ($pack->background_color) --pack-bg: {{ $pack->background_color }}; @endif
                        @if ($pack->accent_color) --pack-accent: {{ $pack->accent_color }}; @endif
                        @if ($pack->accent_ui_color) --pack-accent-ui: {{ $pack->accent_ui_color }}; @endif
                    }
                </style>
            @endif
        @endif
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
