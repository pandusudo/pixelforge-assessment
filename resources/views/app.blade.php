<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  data-appearance="{{ $appearance ?? 'dark' }}" @class(['dark' => ($appearance ?? 'dark') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <script>
            (function () {
                const root = document.documentElement;
                let appearance = root.dataset.appearance;
                try {
                    const saved = localStorage.getItem('appearance');
                    if (['light', 'dark', 'system'].includes(saved)) appearance = saved;
                } catch {}
                root.classList.toggle('dark', appearance === 'dark' || (
                    appearance === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches
                ));
            })();
        </script>
        <style>
            html { background-color: #f8f6fc; }
            html.dark { background-color: #0c0a14; }
        </style>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        <x-inertia::head>
            <title>{{ config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
