<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#183f36">
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="preload" href="/fonts/plus-jakarta-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
        <link rel="preload" href="/fonts/newsreader-latin-600.woff2" as="font" type="font/woff2" crossorigin>
        <title>{{ $nombreCondominio }} · Gestión del condominio</title>
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body>
        <div id="app" data-condominium-name="{{ $nombreCondominio }}"></div>
    </body>
</html>
