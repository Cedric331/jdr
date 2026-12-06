<template>
    <!-- Le feu de camp : la flamme de la maison, posée sur des bûches
         croisées. La halte du voyage, là où le conteur veille. -->
    <svg
        aria-hidden="true"
        viewBox="0 0 120 120"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
    >
        <!-- grande flamme + flamme interieure (vocabulaire de la chandelle) -->
        <path
            d="M60 22 C70 38 76 48 76 60 C76 74 69 82 60 82 C51 82 44 74 44 60 C44 48 50 38 60 22Z"
            stroke-width="1.7"
        />
        <path
            d="M60 46 C64 53 66 58 66 63 C66 70 63 74 60 74 C57 74 54 70 54 63 C54 58 56 53 60 46Z"
            stroke-width="1.3"
        />
        <!-- etincelles -->
        <path
            d="M44 34l-3-6M78 40l4-5M70 24l2-7"
            stroke-width="1.2"
            opacity="0.7"
        />
        <!-- buches croisees -->
        <path d="M30 100 L90 86M32 86 L88 100" stroke-width="2" />
        <path
            d="M30 100l-8 0M90 86l8-2M32 86l-8-2M88 100l8 1"
            stroke-width="1.4"
        />
        <!-- pierres du foyer -->
        <path
            d="M26 108c4-5 10-5 13 0M44 110c4-5 10-5 13 0M62 110c4-5 10-5 13 0M80 108c4-5 10-5 13 0"
            stroke-width="1.2"
            opacity="0.8"
        />
    </svg>
</template>
