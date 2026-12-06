<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        {{-- La couleur du parchemin-100, le vrai fond du body : l'ancienne
             valeur datait d'avant La Veillee et ne correspondait a rien. --}}
        <meta name="theme-color" content="#f0e7d3">

        {{-- Ce que montre un lien partage : l'accueil est desormais public,
             il doit se presenter. L'image est un PNG rendu depuis les
             gravures du Seuil (public/og.png) : les reseaux ignorent le
             SVG, et c'est la seule image raster du projet. --}}
        <meta name="description" content="Jeu de rôle narratif au tour de table : plusieurs joueurs, chacun chez soi, une même partie. Claude tient le rôle du maître du jeu.">
        <meta property="og:title" content="{{ config('app.name', 'JDR') }}">
        <meta property="og:description" content="Plusieurs joueurs, chacun chez soi, la même histoire. Claude décrit, arbitre, et se souvient.">
        <meta property="og:type" content="website">
        <meta property="og:locale" content="fr_FR">
        <meta property="og:image" content="{{ rtrim(config('app.url'), '/') }}/og.png">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta name="twitter:card" content="summary_large_image">

        {{-- La marque, a toutes les tailles que les plateformes reclament :
             le SVG pour les navigateurs, l'ICO en repli, la tuile Apple
             pour l'ecran d'accueil d'un telephone, et le manifeste pour
             « ajouter a l'ecran d'accueil ». Tous rendus depuis le meme
             d20 au trait, la seule famille raster du projet avec og.png. --}}
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="icon" type="image/x-icon" sizes="48x48" href="/favicon.ico">
        <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
        <link rel="manifest" href="/site.webmanifest">

        {{-- Le theme est applique avant toute peinture : sans ce script, une
             partie jouee de nuit commence par un eclair blanc a chaque
             navigation. --}}
        <script>
            (function () {
                var choix = localStorage.getItem('jdr.theme') || 'systeme';
                var sombre = choix === 'sombre' || (choix === 'systeme'
                    && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', sombre);
            })();
        </script>

        <title inertia>{{ config('app.name', 'JDR') }}</title>

        {{-- Aucune police distante : les piles sont definies dans
             tailwind.config.js et n'ont rien a telecharger. Une partie peut
             donc se jouer sans acces a Internet cote navigateur, et la page
             ne saute pas au chargement. --}}

        @routes
        @vite(['resources/js/app.js', "resources/js/Pages/{$page['component']}.vue"])
        @inertiaHead
    </head>
    <body class="bg-parchemin-100 font-sans antialiased dark:bg-encre-900">
        @inertia
    </body>
</html>
