<template>
    <!-- La constellation du dé : le d20 de la maison, dessiné dans le ciel
         du héros par des étoiles reliées d'un fil. Le genre de détail
         qu'on ne remarque qu'à la deuxième visite, et c'est le but. -->
    <svg
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        aria-hidden="true"
    >
        <g stroke-width="0.25" opacity="0.5">
            <path d="M12 1.8 21 7v10l-9 5.2L3 17V7z" />
            <path d="M12 6.4l5.6 9.2H6.4z" />
            <path d="M12 6.4V1.8M17.6 15.6 21 17M6.4 15.6 3 17" />
        </g>
        <g fill="currentColor" stroke="none">
            <circle cx="12" cy="1.8" r="0.5" />
            <circle cx="21" cy="7" r="0.4" />
            <circle cx="21" cy="17" r="0.5" />
            <circle cx="12" cy="22.2" r="0.4" />
            <circle cx="3" cy="17" r="0.5" />
            <circle cx="3" cy="7" r="0.4" />
            <circle cx="12" cy="6.4" r="0.55" />
            <circle cx="17.6" cy="15.6" r="0.45" />
            <circle cx="6.4" cy="15.6" r="0.45" />
        </g>
        <!-- deux scintillements -->
        <path
            d="M12 0.6v2.4M10.8 1.8h2.4M2 16v2M1 17h2"
            stroke-width="0.18"
            opacity="0.7"
        />
    </svg>
</template>
