<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ config('app.name', 'Artwork') }}</title>
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Öffentliche Seite: keine internen Rechte-, Nutzer- oder Routendaten im DOM. --}}
        {{-- CSP-Nonce, siehe Artwork\Core\Http\Middleware\SecurityHeaders. --}}
        {{-- Nur die Routen der Gruppe `shop` (config/ziggy.php), keine interne Routenkarte. --}}
        @routes(group: 'shop', nonce: Vite::cspNonce())
        @vite(['resources/js/app-shop.js'])
        @inertiaHead
    </head>
    <body class="font-sans antialiased artwork">
        @inertia
    </body>
</html>
