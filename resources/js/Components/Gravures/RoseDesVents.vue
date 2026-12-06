<template>
    <!-- La rose des vents : la pièce maîtresse du bord de carte des pages
         connectées. Les demi-pointes pleines donnent l'ombre portée des
         roses gravées ; le nord porte sa petite fleur. -->
    <svg
        viewBox="0 0 100 100"
        fill="none"
        stroke="currentColor"
        stroke-width="1.4"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
    >
        <circle cx="50" cy="50" r="38" stroke-width="1.2" />
        <circle cx="50" cy="50" r="33" stroke-width="0.7" opacity="0.6" />
        <path d="M50 12 L55 50 L50 88 L45 50Z" stroke-width="1.3" />
        <path d="M12 50 L50 45 L88 50 L50 55Z" stroke-width="1.3" />
        <path
            d="M50 12 L55 50 L50 50Z M88 50 L50 55 L50 50Z M50 88 L45 50 L50 50Z M12 50 L50 45 L50 50Z"
            fill="currentColor"
            stroke="none"
            opacity="0.55"
        />
        <path
            d="M27 27 L47 47M73 27 L53 47M27 73 L47 53M73 73 L53 53"
            stroke-width="1"
        />
        <circle cx="50" cy="50" r="2.2" stroke-width="1.1" />
        <path d="M50 10 C47 6 48 2 50 1 C52 2 53 6 50 10Z" stroke-width="1.1" />
        <path
            d="M50 12v-4M50 88v4M12 50h-4M88 50h4"
            stroke-width="1"
            opacity="0.7"
        />
    </svg>
</template>
