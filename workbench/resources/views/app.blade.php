<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>LIR-KIT</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        @include('lir-kit::seo')

        @viteReactRefresh
        @vite(['workbench/resources/css/app.css', 'workbench/resources/js/app.tsx'])
        <x-inertia::head />
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
