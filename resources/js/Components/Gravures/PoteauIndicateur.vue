<template>
    <!-- La croisée des chemins : deux flèches, un corbeau qui attend de
         voir quel chemin on prend. Le deuxième temps du voyage. -->
    <svg
        aria-hidden="true"
        viewBox="0 0 120 140"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
    >
        <path
            d="M20 8 C32 24 44 36 56 44"
            stroke-dasharray="2 6"
            stroke-width="1.3"
            opacity="0.7"
        />
        <path
            d="M44 120 C34 128 24 132 12 136M76 120 C86 128 96 132 108 136"
            stroke-dasharray="2 6"
            stroke-width="1.3"
            opacity="0.7"
        />
        <!-- poteau -->
        <path d="M60 118 V38" stroke-width="2" />
        <!-- fleche gauche -->
        <path d="M58 48 H26 L18 54 L26 60 H58Z" stroke-width="1.6" />
        <!-- fleche droite, plus haut -->
        <path d="M62 30 H96 L104 36 L96 42 H62Z" stroke-width="1.6" />
        <!-- inscriptions suggerees -->
        <path d="M32 54h18M68 36h20" stroke-width="1" opacity="0.6" />
        <!-- socle de pierres -->
        <path d="M48 120c4-5 9-5 12 0M58 121c4-4 9-4 12 0" stroke-width="1.3" />
        <!-- corbeau pose sur la fleche droite -->
        <path
            d="M88 26 C92 22 97 22 99 26 C101 28 100 30 97 30 L90 30Z"
            stroke-width="1.4"
        />
        <path d="M99 26l5-2" stroke-width="1.2" />
        <circle cx="95" cy="25.5" r="0.9" fill="currentColor" stroke="none" />
    </svg>
</template>
