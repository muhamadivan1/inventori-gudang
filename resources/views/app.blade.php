<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Inventori Gudang: stok multi-gudang, purchase order, dan stock opname">
        <title inertia>{{ config('app.name') }}</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        @routes
        @vite('resources/js/app.ts')
        @inertiaHead
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
