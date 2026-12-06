<template>
    <!-- L'auberge du Seuil : la fenêtre éclairée, la fumée, et l'enseigne
         au d20. La fin du voyage : on y prend place. -->
    <svg
        aria-hidden="true"
        viewBox="0 0 150 160"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
    >
        <path
            d="M12 12 C24 30 38 44 52 52"
            stroke-dasharray="2 6"
            stroke-width="1.3"
            opacity="0.7"
        />
        <!-- corps du batiment -->
        <path d="M34 150 V84 L75 56 L116 84 V150" stroke-width="1.9" />
        <!-- toit deborde -->
        <path d="M26 90 L75 56 L124 90" stroke-width="1.7" />
        <!-- cheminee + fumee -->
        <path d="M98 70v-18h10v26" stroke-width="1.5" />
        <path d="M104 44c-3-5 3-8 0-13" stroke-width="1.2" opacity="0.7" />
        <!-- porte -->
        <path d="M62 150v-30c0-8 6-13 13-13s13 5 13 13v30" stroke-width="1.6" />
        <circle cx="83" cy="128" r="1.3" fill="currentColor" stroke="none" />
        <!-- fenetre eclairee : croisillons + hachures de lumiere -->
        <path d="M42 108h14v16H42zM49 108v16M42 116h14" stroke-width="1.3" />
        <path d="M38 130l-4 4M58 130l4 4" stroke-width="0.9" opacity="0.6" />
        <!-- enseigne suspendue avec le d20 -->
        <path d="M116 96h22M127 96v6" stroke-width="1.5" />
        <rect
            x="119"
            y="102"
            width="16"
            height="16"
            rx="2"
            stroke-width="1.4"
        />
        <g transform="translate(121 104) scale(0.5)" stroke-width="2.4">
            <path d="M12 1.8 21 7v10l-9 5.2L3 17V7z" />
            <path d="M12 6.4l5.6 9.2H6.4z" />
        </g>
        <!-- sol -->
        <path d="M20 150h112" stroke-width="1.4" />
    </svg>
</template>
