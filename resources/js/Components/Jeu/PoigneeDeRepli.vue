<script setup>
/**
 * La languette qui replie une colonne, à mi-hauteur de son bord.
 *
 * Elle était en haut de la colonne, et elle s'y perdait : le panneau
 * défile, les sections défilent, et le bouton se retrouvait caché derrière
 * ce qu'on venait de lire. Un geste qu'il faut aller chercher n'est pas un
 * geste.
 *
 * À mi-hauteur, elle est toujours là où le regard passe quand on quitte le
 * récit pour la fiche, et sa position ne dépend plus de ce que la colonne
 * contient. C'est la convention des panneaux latéraux rétractables, et les
 * joueurs la connaissent sans qu'on la leur explique.
 *
 * Elle se pose DU CÔTÉ OÙ IL N'Y A PAS DE BARRE DE DÉFILEMENT, et c'est
 * ce que `place` décide. À cheval sur la bordure, elle tombait dessus :
 * deux choses qu'on saisit au même endroit, dont une seule répond au clic.
 *
 * Mesuré sur un rendu réel, parce que cela ne se devine pas : la colonne
 * de combat a sa barre sur son bord droit, donc la languette va DEHORS,
 * au-dessus du récit. Le panneau de droite a la sienne tout à droite,
 * mais c'est la barre du RÉCIT qui longe son bord gauche : sa languette
 * va donc DEDANS. Deux décalages opposés pour une seule règle.
 *
 * Elle porte le LAITON du jeu plutôt que le gris du décor. Les colonnes
 * sont faites de bordures discrètes et de fonds de parchemin, et une
 * languette de la même teinte s'y fondait : on ne la voyait qu'en la
 * cherchant, ce qui est exactement ce qu'on ne veut pas d'une commande.
 */
defineProps({
    /** Le bord auquel elle s'accroche : le côté qui regarde le récit. */
    cote: {
        type: String,
        default: 'droite',
        validator: (v) => ['gauche', 'droite'].includes(v),
    },

    /**
     * `dehors` la pose au-delà de la bordure, `dedans` en deçà. Voir
     * plus haut : c'est la barre de défilement qui décide, pas le goût.
     */
    place: {
        type: String,
        default: 'dehors',
        validator: (v) => ['dehors', 'dedans'].includes(v),
    },

    /** Ouverte, la flèche pointe vers la fermeture, et l'inverse. */
    ouvert: { type: Boolean, default: true },

    /** Ce que la languette replie, pour le dire aux lecteurs d'écran. */
    libelle: { type: String, required: true },
});

defineEmits(['basculer']);
</script>

<template>
    <button
        type="button"
        class="group absolute top-1/2 z-30 hidden h-14 -translate-y-1/2 items-center justify-center border border-laiton-300/70 bg-parchemin-50 shadow-sm transition hover:border-laiton-500 hover:bg-parchemin-100 dark:border-laiton-700/70 dark:bg-encre-800 dark:hover:border-laiton-500 dark:hover:bg-encre-700 lg:flex"
        :class="[
            // Dedans, elle tient dans la marge du panneau et pas un pixel
            // de plus : plus large, elle rognait la première lettre de
            // chaque ligne qu'elle croisait.
            place === 'dedans' ? 'w-4' : 'w-[19px]',
            cote === 'droite'
                ? 'rounded-r-md border-l-0'
                : 'rounded-l-md border-r-0',
            place === 'dehors'
                ? cote === 'droite'
                    ? '-right-[20px]'
                    : '-left-[20px]'
                : cote === 'droite'
                  ? 'right-0'
                  : 'left-0',
        ]"
        :aria-label="(ouvert ? 'Replier ' : 'Afficher ') + libelle"
        :title="(ouvert ? 'Replier ' : 'Afficher ') + libelle"
        :aria-expanded="ouvert"
        @click="$emit('basculer')"
    >
        <svg
            class="text-laiton-600 transition group-hover:text-laiton-500 dark:text-laiton-400 dark:group-hover:text-laiton-300"
            :class="place === 'dedans' ? 'h-3 w-3' : 'h-3.5 w-3.5'"
            viewBox="0 0 20 20"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linecap="round"
            stroke-linejoin="round"
            aria-hidden="true"
        >
            <!-- La flèche dit où va la colonne, pas où est le bouton :
                 ouverte elle montre la sortie, repliée le retour. -->
            <path
                :d="
                    (cote === 'droite') === ouvert
                        ? 'M12 4l-5 6 5 6'
                        : 'M8 4l5 6-5 6'
                "
            />
        </svg>
    </button>
</template>
