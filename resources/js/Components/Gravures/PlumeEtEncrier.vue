<template>
    <!-- La plume et l'encrier : ce qui s'est passé s'écrit, et le journal
         s'en souviendra. -->
    <svg
        aria-hidden="true"
        viewBox="0 0 120 140"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
    >
        <!-- plume : rachis courbe -->
        <path d="M46 112 C58 86 76 52 98 24" stroke-width="1.7" />
        <!-- barbes cote gauche -->
        <path
            d="M58 86 C50 84 44 78 42 70 C52 72 58 76 62 80M68 68 C62 64 58 58 58 50 C66 54 70 58 73 63M78 50 C74 46 72 40 73 33 C79 37 82 41 84 45"
            stroke-width="1.4"
        />
        <!-- barbes cote droit -->
        <path
            d="M64 88 C70 88 76 86 80 81M74 70 C80 70 85 67 88 62M84 52 C89 52 93 49 96 44"
            stroke-width="1.4"
        />
        <!-- bec taille -->
        <path d="M46 112l-4 10" stroke-width="1.5" />
        <!-- encrier -->
        <path
            d="M22 132 C22 124 26 118 34 118 C42 118 46 124 46 132Z"
            stroke-width="1.6"
        />
        <path d="M28 118v-5h12v5" stroke-width="1.4" />
        <!-- goutte et ligne ecrite -->
        <path d="M58 132c8-2 18-3 28-2" stroke-width="1.1" opacity="0.6" />
    </svg>
</template>
