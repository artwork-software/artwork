<!DOCTYPE html>
<html lang="{{ App::getLocale() }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title inertia>{{ $meta['title'] ?? config('app.name', 'Artwork') }}</title>
        {{-- Angaben für Suchmaschinen und die Vorschau geteilter Links (die Seite selbst rendert erst im Browser). --}}
        @isset($meta)
            <meta name="description" content="{{ $meta['description'] }}">
            <link rel="canonical" href="{{ $meta['url'] }}">
            <meta property="og:type" content="website">
            <meta property="og:title" content="{{ $meta['title'] }}">
            <meta property="og:description" content="{{ $meta['description'] }}">
            <meta property="og:url" content="{{ $meta['url'] }}">
            @if($meta['image'])
                <meta property="og:image" content="{{ $meta['image'] }}">
                <meta name="twitter:card" content="summary_large_image">
            @endif
        @else
            {{-- Warenkorb, Bestätigung und Fehlerseite gehören nicht in Suchergebnisse. --}}
            <meta name="robots" content="noindex">
        @endisset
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
