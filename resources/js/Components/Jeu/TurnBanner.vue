<script setup>
import { computed, onUnmounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import DeQuiRoule from '@/Components/Jeu/DeQuiRoule.vue';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import { useConfirmation } from '@/Composables/useConfirmation';

const props = defineProps({
    tour: Object,
    partie: Object,
});

const maintenant = ref(Date.now());
const horloge = setInterval(() => (maintenant.value = Date.now()), 1000);
onUnmounted(() => clearInterval(horloge));

/**
 * L'horloge du joueur peut être décalée : le compte à rebours se calcule
 * dans le référentiel du SERVEUR, qui seul décide de la résolution. Le
 * décalage est mesuré une fois, au rendu : il ne bouge pas en cours de
 * séance, seule l'heure locale avance.
 */
const decalage = props.partie.maintenant
    ? Date.now() - new Date(props.partie.maintenant).getTime()
    : 0;

/**
 * Le minuteur part de la PREMIÈRE validation, pas de l'ouverture du tour :
 * tant que personne n'a joué, rien n'est imposé.
 */
const secondesRestantes = computed(() => {
    if (!props.tour?.premiereValidationA || !props.partie.minuteur) {
        return null;
    }

    const fin =
        new Date(props.tour.premiereValidationA).getTime() +
        props.partie.minuteur * 1000;

    return Math.max(
        0,
        Math.round((fin - (maintenant.value - decalage)) / 1000),
    );
});

const minuteur = computed(() => {
    const s = secondesRestantes.value;
    if (s === null) return null;

    return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
});

/**
 * Un envoi à la fois : ces deux boutons déclenchent un appel facturé, et le
 * verrou du serveur protège déjà le portefeuille, mais un bouton qui reste
 * cliquable pendant la requête invite au double-clic.
 */
const envoiEnCours = ref(false);

const options = {
    preserveScroll: true,
    onStart: () => (envoiEnCours.value = true),
    onFinish: () => (envoiEnCours.value = false),
};

/**
 * Relancer après un échec.
 *
 * Rien n'est perdu : les actions des joueurs sont toujours là, c'est la
 * réponse du MJ qui avait manqué.
 */
const relancer = () =>
    router.post(route('parties.tour.relancer', props.partie.slug), {}, options);

const confirmation = useConfirmation();

const forcer = async () => {
    // Après un refus de budget, tout le monde a déjà joué : promettre
    // que « ceux qui n'ont pas joué passeront leur tour » n'aurait aucun
    // sens, et laisserait croire qu'on va perdre une action.
    const budget = props.tour?.budgetRefuse;

    const accorde = await confirmation.demander({
        titre: budget ? 'Relancer la résolution ?' : 'Résoudre sans attendre ?',
        texte: budget
            ? 'Les actions déjà écrites sont intactes : le maître du jeu ' +
              'reprend ce tour là où il s’était arrêté.'
            : 'Le maître du jeu répondra avec les actions déjà écrites. Ceux ' +
              'qui n’ont pas joué passeront leur tour.',
        detail: budget
            ? 'Cela déclenche un appel facturé. Si le plafond n’a pas été ' +
              'relevé, il sera refusé de nouveau.'
            : 'Cela déclenche un appel facturé, comme tout tour résolu.',
        action: budget ? 'Relancer' : 'Résoudre',
    });

    if (!accorde) return;

    router.post(route('parties.tour.forcer', props.partie.slug), {}, options);
};
</script>

<template>
    <div
        v-if="tour"
        class="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-parchemin-200 bg-parchemin-100 px-4 py-3 dark:border-encre-700 dark:bg-encre-800 sm:px-6"
    >
        <span class="font-serif text-sm text-stone-900 dark:text-stone-100">
            Tour {{ tour.numero }}
        </span>

        <!-- Un tour en échec : les actions sont intactes, seule la réponse
             du MJ a manqué. -->
        <span
            v-if="tour.statut === 'echoue'"
            class="flex items-center gap-2 text-sm text-rose-700 dark:text-rose-300"
        >
            <DeQuiRoule class="h-5 w-5" arrete />
            Le maître du jeu n'a pas pu répondre.
        </span>

        <button
            v-if="tour.statut === 'echoue' && partie.estHote"
            type="button"
            class="rounded-md bg-amber-600 px-3 py-1 text-xs font-medium text-white transition hover:bg-amber-500 disabled:cursor-not-allowed disabled:opacity-60 dark:bg-amber-700 dark:hover:bg-amber-600"
            :disabled="envoiEnCours"
            @click="relancer"
        >
            Relancer la résolution
        </button>

        <!-- L'attente la plus frequente de la partie : le tour est parti,
             le MJ ecrit, et rien n'arrivera avant plusieurs secondes. -->
        <span
            v-else-if="tour.statut === 'en_resolution'"
            class="flex items-center gap-2 text-sm text-amber-700 dark:text-amber-300"
        >
            <DeQuiRoule class="h-5 w-5" />
            Le maître du jeu écrit…
        </span>

        <span
            v-else-if="tour.statut === 'echoue'"
            class="text-xs text-stone-500 dark:text-stone-400"
        >
            Vos actions sont conservées.
        </span>

        <!-- Le plafond atteint : le tour est ouvert et complet, mais rien
             ne partira plus tout seul. Sans ce mot, la table lisait « tout
             le monde a joué » et attendait une narration qui ne venait
             jamais. -->
        <span
            v-else-if="tour.budgetRefuse"
            class="flex items-center gap-2 text-sm text-amber-700 dark:text-amber-300"
        >
            <DeQuiRoule class="h-5 w-5" arrete />
            Plafond de la séance atteint.
            <span class="text-stone-500 dark:text-stone-400">
                {{
                    partie.estHote
                        ? 'Ajustez le budget, puis relancez.'
                        : "L'hôte doit ajuster le budget."
                }}
            </span>
        </span>

        <span
            v-else-if="tour.attendus.length === 0"
            class="text-sm text-emerald-700 dark:text-emerald-300"
        >
            Tout le monde a joué.
        </span>

        <span v-else class="text-sm text-stone-600 dark:text-stone-400">
            On attend
            {{ tour.attendus.map((j) => j.name).join(', ') }}
        </span>

        <span
            v-if="minuteur"
            class="rounded bg-stone-200 px-2 py-0.5 font-mono text-xs text-stone-700 dark:bg-encre-700 dark:text-stone-300"
            :title="'Résolution automatique dans ' + minuteur"
        >
            {{ minuteur }}
        </span>

        <button
            v-if="
                partie.estHote &&
                tour.statut === 'ouvert' &&
                (tour.attendus.length > 0 || tour.budgetRefuse)
            "
            type="button"
            class="ml-auto rounded border border-parchemin-200 px-3 py-1 text-xs text-stone-700 transition hover:bg-stone-200 disabled:cursor-not-allowed disabled:opacity-60 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
            :disabled="envoiEnCours"
            @click="forcer"
        >
            {{
                tour.budgetRefuse
                    ? 'Relancer la résolution'
                    : 'Forcer la résolution'
            }}
        </button>

        <ModaleDeConfirmation
            :ouverte="confirmation.ouverte.value"
            v-bind="confirmation.options.value"
            @repondre="confirmation.repondre"
        />
    </div>
</template>
