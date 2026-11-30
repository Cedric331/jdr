<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#f8f4ec">

        <title inertia>{{ config('app.name', 'JDR') }}</title>

        {{-- Aucune police distante : les piles sont definies dans
             tailwind.config.js et n'ont rien a telecharger. Une partie peut
             donc se jouer sans acces a Internet cote navigateur, et la page
             ne saute pas au chargement. --}}

        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="bg-parchemin-100 font-sans antialiased">
        @inertia
    </body>
</html>
