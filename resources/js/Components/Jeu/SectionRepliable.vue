<script setup>
import { computed, ref, watch } from 'vue';

/**
 * Une section de fiche qu'on peut replier.
 *
 * Une fiche de D&D tient sur deux écrans : sorts, aptitudes, compétences,
 * équipement. On n'en consulte que deux ou trois à la fois, et le reste
 * oblige à faire défiler pendant qu'une narration arrive. Replier ce qu'on
 * n'utilise pas, c'est garder sous les yeux ce qu'on utilise.
 *
 * Le choix est GARDÉ dans le navigateur, comme la taille du texte ou le
 * timbre de la voix : c'est une préférence de lecture propre à chacun, pas
 * un état de la partie. Un joueur qui replie ses sorts ne les replie pas
 * pour la table, et les retrouve repliés à la séance suivante.
 */
const props = defineProps({
    titre: { type: String, required: true },

    /** Identifie la section d'une séance à l'autre. */
    cle: { type: String, required: true },

    /** Replié au premier affichage, pour les sections qu'on lit rarement. */
    replieParDefaut: { type: Boolean, default: false },
});

const RANGEMENT = 'jdr.fiche.replies';

const lire = () => {
    try {
        return JSON.parse(localStorage.getItem(RANGEMENT) ?? '{}');
    } catch {
        // Une préférence illisible ne doit pas empêcher de jouer : on
        // repart d'une fiche entièrement dépliée.
        return {};
    }
};

const etat = lire();

const ouverte = ref(
    typeof etat[props.cle] === 'boolean'
        ? etat[props.cle]
        : !props.replieParDefaut,
);

watch(ouverte, (valeur) => {
    try {
        localStorage.setItem(
            RANGEMENT,
            JSON.stringify({ ...lire(), [props.cle]: valeur }),
        );
    } catch {
        // Stockage refusé (navigation privée) : le pli vaut pour la
        // session, et c'est déjà l'essentiel.
    }
});

const identifiant = computed(() => `section-${props.cle}`);
</script>

<template>
    <section class="border-t border-parchemin-200 pt-3 dark:border-encre-700">
        <h4 class="mention">
            <button
                type="button"
                class="flex w-full items-baseline gap-1.5 text-left transition hover:text-stone-700 dark:hover:text-stone-300"
                :aria-expanded="ouverte"
                :aria-controls="identifiant"
                @click="ouverte = !ouverte"
            >
                <!-- Le chevron porte l'état : une section repliée doit se
                     reconnaître sans lire le titre. -->
                <span
                    class="inline-block shrink-0 text-[10px] transition-transform"
                    :class="ouverte ? 'rotate-90' : ''"
                    aria-hidden="true"
                >
                    ▸
                </span>
                <span class="flex-1">{{ titre }}</span>

                <!-- Ce qui mérite de rester visible même replié : un
                     compte, une charge, un total. -->
                <span
                    v-if="$slots.resume"
                    class="shrink-0 normal-case tracking-normal"
                >
                    <slot name="resume" />
                </span>
            </button>
        </h4>

        <div v-show="ouverte" :id="identifiant" class="mt-1.5">
            <slot />
        </div>
    </section>
</template>
