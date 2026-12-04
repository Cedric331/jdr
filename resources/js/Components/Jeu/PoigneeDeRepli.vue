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
 * Elle déborde du bord, à moitié : posée à l'intérieur, elle mangerait du
 * contenu ; posée à l'extérieur, elle flotterait sans attache. À cheval,
 * elle se lit comme ce qu'elle est, la prise d'un volet.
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
        class="group absolute top-1/2 z-30 hidden h-14 w-[18px] -translate-y-1/2 items-center justify-center border border-parchemin-200 bg-parchemin-100 shadow-sm transition hover:bg-parchemin-200 dark:border-encre-700 dark:bg-encre-800 dark:hover:bg-encre-700 lg:flex"
        :class="
            cote === 'droite'
                ? '-right-[9px] rounded-l-md'
                : '-left-[9px] rounded-r-md'
        "
        :aria-label="(ouvert ? 'Replier ' : 'Afficher ') + libelle"
        :title="(ouvert ? 'Replier ' : 'Afficher ') + libelle"
        :aria-expanded="ouvert"
        @click="$emit('basculer')"
    >
        <svg
            class="h-3.5 w-3.5 text-stone-400 transition group-hover:text-stone-800 dark:text-stone-500 dark:group-hover:text-stone-200"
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
