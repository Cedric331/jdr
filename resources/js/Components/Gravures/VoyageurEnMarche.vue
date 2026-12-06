<template>
    <!-- Le voyageur en marche : capuche, cape, bâton et baluchon.
         Le départ de l'histoire que l'accueil raconte en descendant. -->
    <svg
        aria-hidden="true"
        viewBox="0 0 120 150"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
    >
        <!-- chemin pointille qui vient du haut et repart en bas -->
        <path
            d="M96 6 C88 26 78 40 70 52"
            stroke-dasharray="2 6"
            stroke-width="1.3"
            opacity="0.7"
        />
        <path
            d="M50 128 C40 136 30 142 18 146"
            stroke-dasharray="2 6"
            stroke-width="1.3"
            opacity="0.7"
        />
        <!-- tete sous capuche, vue de profil vers la gauche -->
        <path
            d="M52 48 C48 40 52 32 60 31 C68 30 73 36 72 44 C71 49 66 52 60 52"
            stroke-width="1.7"
        />
        <path d="M60 31 C56 26 58 20 64 18" stroke-width="1.4" />
        <!-- cape qui tombe et flotte -->
        <path
            d="M52 50 C44 64 42 84 46 102 L58 98 C54 84 54 66 58 54"
            stroke-width="1.7"
        />
        <path
            d="M72 46 C78 62 80 82 74 100 C70 90 68 74 66 60"
            stroke-width="1.5"
        />
        <!-- jambes en marche -->
        <path d="M56 100 L48 124 M50 124l-6 2" stroke-width="1.7" />
        <path d="M68 100 L72 122 M72 122l7 1" stroke-width="1.7" />
        <!-- baton de marche -->
        <path d="M84 36 L78 126" stroke-width="1.8" />
        <path d="M84 36c3-4 3-8 0-12" stroke-width="1.3" />
        <!-- main sur le baton -->
        <path d="M70 62 C74 62 78 64 81 68" stroke-width="1.5" />
        <!-- baluchon dans le dos -->
        <path
            d="M50 58 C42 58 38 66 42 72 C46 77 54 75 56 70"
            stroke-width="1.5"
        />
        <!-- herbe -->
        <path
            d="M30 132c3-4 7-5 10-3M86 130c3-3 7-4 10-2"
            stroke-width="1"
            opacity="0.6"
        />
    </svg>
</template>
