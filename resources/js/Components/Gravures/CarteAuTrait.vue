<template>
    <!-- La carte au trait : l'invitation au départ. Elle ouvre l'état vide
         du registre et la page d'inscription, les deux endroits où l'on
         n'a pas encore d'histoire. Une route en pointillé, une croix, deux
         chaînes de montagnes : le vocabulaire entier d'une carte de jeu de
         rôle, sans un seul aplat. -->
    <svg
        viewBox="0 0 170 120"
        fill="none"
        stroke="currentColor"
        stroke-width="1.6"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <!-- Le parchemin, roulé à ses deux bords. -->
        <path d="M30 22 H140 v76 H30z" />
        <path
            d="M30 22c-7 0-11 4-11 9s4 9 11 9M30 98c-7 0-11-4-11-9"
            stroke-width="1.2"
        />
        <path
            d="M140 22c7 0 11 4 11 9s-4 9-11 9M140 98c7 0 11-4 11-9"
            stroke-width="1.2"
        />

        <!-- La route, et la croix où elle mène. -->
        <path
            d="M44 84 C58 70 62 52 78 50 C94 48 100 38 118 34"
            stroke-dasharray="3 4"
            stroke-width="1.3"
        />
        <path d="M114 30l8 8M122 30l-8 8" stroke-width="1.7" />

        <!-- Montagnes au nord, eau au sud. -->
        <path d="M52 40l6-9 6 9M62 44l5-8 5 8" stroke-width="1.1" />
        <path
            d="M96 74c4-3 8-3 12 0M102 70c3-2 6-2 9 0"
            stroke-width="0.9"
            opacity="0.7"
        />
    </svg>
</template>
