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
 * Elle vit DANS LA GOUTTIÈRE, entre le récit et la colonne, aux côtés du
 * filet de redimensionnement. Posée à cheval sur une bordure, elle tombait
 * sur une barre de défilement : deux choses qu'on saisit au même endroit,
 * dont une seule répond au clic. La gouttière est l'endroit où il n'y a
 * rien d'autre, et elle est la même des deux côtés.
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
        class="group absolute left-0 top-1/2 z-30 hidden h-14 w-4 -translate-y-1/2 items-center justify-center border border-laiton-300/70 bg-parchemin-50 shadow-sm transition hover:border-laiton-500 hover:bg-parchemin-100 dark:border-laiton-700/70 dark:bg-encre-800 dark:hover:border-laiton-500 dark:hover:bg-encre-700 lg:flex"
        :class="
            cote === 'droite'
                ? 'rounded-r-md border-l-0'
                : 'rounded-l-md border-r-0'
        "
        :aria-label="(ouvert ? 'Replier ' : 'Afficher ') + libelle"
        :title="(ouvert ? 'Replier ' : 'Afficher ') + libelle"
        :aria-expanded="ouvert"
        @click="$emit('basculer')"
    >
        <svg
            class="h-3 w-3 text-laiton-600 transition group-hover:text-laiton-500 dark:text-laiton-400 dark:group-hover:text-laiton-300"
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
