<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name', 'Artwork') }}</title>
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <style>
            html {
                scroll-behavior: smooth;
            }
        </style>

        <!-- Scripts -->
        {{-- Oeffentliche Laufzeit-Config (config/frontend.php). Muss vor @vite stehen,
             damit die Werte bereitstehen, bevor die Module ausgefuehrt werden. --}}
        {{-- CSP-Nonce (Artwork\Core\Http\Middleware\SecurityHeaders): jedes Inline-Script
             braucht ihn, sonst blockiert der Browser es bei aktiver Policy. --}}
        <script type="text/javascript" nonce="{{ Vite::cspNonce() }}">
            window.__APP_CONFIG__ = @json(config('frontend'));
        </script>

        @routes(nonce: Vite::cspNonce())
        @vite(['resources/js/app.js'])
        @inertiaHead

        <script type="text/javascript" nonce="{{ Vite::cspNonce() }}">
            window.Laravel = {
                csrfToken: "{{ csrf_token() }}",
                jsPermissions: @json(auth()->user() instanceof \Artwork\Modules\User\Models\User ? auth()->user()->objPermissions() : 0)
            }
        </script>

    </head>
    <body class="font-sans antialiased artwork ">
        @inertia

    </body>
</html>
