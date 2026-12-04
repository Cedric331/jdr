<script setup>
import { inject, onMounted, onUnmounted, ref } from 'vue';
import {
    LARGEURS_FIL,
    PANNEAU_MAX,
    PANNEAU_MIN,
    POLICES,
} from '@/Composables/useConfortDeLecture';

/**
 * Les réglages de lecture.
 *
 * Séparés de ceux de la voix : l'un règle ce qu'on entend, l'autre ce qu'on
 * voit, et les mélanger ferait un panneau qu'on n'ouvre plus.
 */
/**
 * Dans l'en-tête, les trois réglages personnels (thème, lecture, voix)
 * forment un seul groupe d'icônes : trois boutons bordés et libellés
 * côte à côte pesaient autant que les actions de la partie, qu'on fait
 * dix fois moins souvent.
 */
defineProps({
    compact: { type: Boolean, default: false },
});

const confort = inject('confort', null);

/**
 * Les rappels de tour vivent ici aussi : comme la taille du texte, ce sont
 * des préférences propres à chaque joueur, gardées dans son navigateur.
 * Elles ne changent rien pour les autres.
 */
const alertes = inject('alertes', null);

const ouvert = ref(false);

// Escape referme, comme le clic à côté : un panneau qui ne se ferme qu'à
// la souris exclut le clavier.
const surEchap = (e) => {
    if (e.key === 'Escape' && ouvert.value) ouvert.value = false;
};

onMounted(() => window.addEventListener('keydown', surEchap));
onUnmounted(() => window.removeEventListener('keydown', surEchap));
</script>

<template>
    <div v-if="confort" class="relative">
        <button
            type="button"
            class="inline-flex items-center justify-center text-stone-500 transition hover:bg-parchemin-100 hover:text-stone-800 dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-200"
            :class="
                compact
                    ? 'h-7 w-7'
                    : 'gap-1.5 rounded border border-parchemin-200 px-2.5 py-1 text-xs dark:border-encre-700'
            "
            :aria-expanded="ouvert"
            aria-label="Réglages de lecture"
            title="Taille du texte et largeur des colonnes"
            @click="ouvert = !ouvert"
        >
            <svg
                class="h-4 w-4"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.7"
                stroke-linecap="round"
                stroke-linejoin="round"
                aria-hidden="true"
            >
                <path d="M4 7V5h10v2M9 5v14M7 19h4" />
                <path d="M15 12v-1h6v1M18 11v8M16.5 19h3" />
            </svg>
            <template v-if="!compact">Lecture</template>
        </button>

        <!-- Cliquer à côté referme : un panneau qui reste ouvert cache le
             fil pendant qu'on joue. -->
        <div
            v-if="ouvert"
            class="fixed inset-0 z-10"
            @click="ouvert = false"
        ></div>

        <div
            v-if="ouvert"
            class="absolute right-0 z-20 mt-2 w-72 rounded-lg border border-parchemin-200 bg-parchemin-50 p-4 shadow-lg dark:border-encre-700 dark:bg-encre-800"
        >
            <h3 class="font-serif text-sm text-stone-900 dark:text-stone-100">
                Confort de lecture
            </h3>
            <p
                class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
            >
                Une séance se lit pendant deux heures. Ces réglages restent dans
                votre navigateur : ils ne changent rien pour les autres joueurs.
            </p>

            <div class="mt-4">
                <span
                    class="block text-xs font-medium text-stone-700 dark:text-stone-300"
                >
                    Taille du texte
                </span>
                <div class="mt-1.5 flex items-center gap-2">
                    <button
                        type="button"
                        class="h-7 w-7 rounded border border-parchemin-200 text-sm text-stone-700 transition hover:bg-parchemin-100 disabled:opacity-40 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                        :disabled="confort.taille.value <= confort.tailleMin"
                        aria-label="Réduire le texte"
                        @click="confort.reduire()"
                    >
                        A−
                    </button>
                    <input
                        type="range"
                        class="flex-1 accent-amber-600"
                        :min="confort.tailleMin"
                        :max="confort.tailleMax"
                        step="1"
                        :value="confort.taille.value"
                        aria-label="Taille du texte en pixels"
                        @input="
                            confort.taille.value = Number($event.target.value)
                        "
                    />
                    <button
                        type="button"
                        class="h-7 w-7 rounded border border-parchemin-200 text-base text-stone-700 transition hover:bg-parchemin-100 disabled:opacity-40 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                        :disabled="confort.taille.value >= confort.tailleMax"
                        aria-label="Agrandir le texte"
                        @click="confort.agrandir()"
                    >
                        A+
                    </button>
                    <span
                        class="w-10 text-right font-mono text-xs text-stone-500 dark:text-stone-400"
                    >
                        {{ confort.taille.value }}px
                    </span>
                </div>
            </div>

            <!-- Deux familles, parce que les deux colonnes ne font pas le
                 même travail : l'une porte un récit qu'on lit longtemps,
                 l'autre des chiffres qu'on consulte d'un coup d'œil. -->
            <div class="mt-4">
                <label
                    for="police-recit"
                    class="block text-xs font-medium text-stone-700 dark:text-stone-300"
                >
                    Police du récit
                </label>
                <select
                    id="police-recit"
                    class="mt-1 block w-full rounded-md border-parchemin-200 text-xs focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    :value="confort.policeRecit.value"
                    @change="confort.policeRecit.value = $event.target.value"
                >
                    <option v-for="p in POLICES" :key="p.id" :value="p.id">
                        {{ p.libelle }}
                    </option>
                </select>
                <p class="mt-1 text-[11px] text-stone-400 dark:text-stone-500">
                    La narration, les dialogues et les actions des joueurs.
                </p>
            </div>

            <div class="mt-3">
                <label
                    for="police-panneau"
                    class="block text-xs font-medium text-stone-700 dark:text-stone-300"
                >
                    Police du panneau
                </label>
                <select
                    id="police-panneau"
                    class="mt-1 block w-full rounded-md border-parchemin-200 text-xs focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    :value="confort.policePanneau.value"
                    @change="confort.policePanneau.value = $event.target.value"
                >
                    <option v-for="p in POLICES" :key="p.id" :value="p.id">
                        {{ p.libelle }}
                    </option>
                </select>
                <p class="mt-1 text-[11px] text-stone-400 dark:text-stone-500">
                    La fiche, le journal, le carnet, le hors-jeu et la table.
                    Aucune police n'est téléchargée : elles sont déjà sur votre
                    machine.
                </p>
            </div>

            <div class="mt-4">
                <span
                    class="block text-xs font-medium text-stone-700 dark:text-stone-300"
                >
                    Largeur du récit
                </span>
                <div class="mt-1.5 grid grid-cols-4 gap-1">
                    <button
                        v-for="largeur in LARGEURS_FIL"
                        :key="largeur.valeur"
                        type="button"
                        class="rounded border px-1 py-1 text-[11px] transition"
                        :class="
                            confort.largeurFil.value === largeur.valeur
                                ? 'border-amber-500 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200'
                                : 'border-parchemin-200 text-stone-600 hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-400 dark:hover:bg-encre-700'
                        "
                        @click="confort.largeurFil.value = largeur.valeur"
                    >
                        {{ largeur.libelle }}
                    </button>
                </div>
                <p class="mt-1 text-[11px] text-stone-400 dark:text-stone-500">
                    Au-delà d'une centaine de caractères par ligne, l'œil perd
                    sa ligne en revenant à gauche.
                </p>
            </div>

            <div class="mt-4">
                <span
                    class="block text-xs font-medium text-stone-700 dark:text-stone-300"
                >
                    Largeur du panneau
                </span>
                <p
                    class="mt-1 text-[11px] leading-relaxed text-stone-400 dark:text-stone-500"
                >
                    Glissez la barre entre le fil et le panneau, ou réglez-la
                    ici. Actuellement {{ confort.largeurPanneau.value }} px.
                </p>
                <input
                    type="range"
                    class="mt-1.5 w-full accent-amber-600"
                    :min="PANNEAU_MIN"
                    :max="PANNEAU_MAX"
                    step="8"
                    :value="confort.largeurPanneau.value"
                    aria-label="Largeur du panneau latéral en pixels"
                    @input="
                        confort.reglerLaLargeurDuPanneau(
                            Number($event.target.value),
                        )
                    "
                />
            </div>

            <!-- Les rappels quand la table vous attend. Rien ne sort du
                 navigateur, et rien ne se déclenche quand l'onglet est
                 sous vos yeux : prévenir quelqu'un qui regarde l'écran est
                 du bruit, et le bruit finit par être coupé. -->
            <div
                v-if="alertes"
                class="mt-4 border-t border-parchemin-200 pt-3 dark:border-encre-700"
            >
                <span
                    class="block text-xs font-medium text-stone-700 dark:text-stone-300"
                >
                    Quand c'est à vous
                </span>
                <p
                    class="mt-1 text-[11px] leading-relaxed text-stone-400 dark:text-stone-500"
                >
                    L'onglet clignote toujours. Le reste se règle ici.
                </p>

                <label
                    class="mt-2 flex items-center gap-2 text-xs text-stone-700 dark:text-stone-300"
                >
                    <input
                        type="checkbox"
                        class="rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900"
                        :checked="alertes.son.value"
                        @change="alertes.son.value = $event.target.checked"
                    />
                    Un son bref
                </label>

                <label
                    v-if="alertes.notificationsPossibles"
                    class="mt-1.5 flex items-center gap-2 text-xs text-stone-700 dark:text-stone-300"
                >
                    <input
                        type="checkbox"
                        class="rounded border-parchemin-200 text-amber-600 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900"
                        :checked="alertes.notification.value"
                        @change="alertes.basculerNotification()"
                    />
                    Une notification du système
                </label>
            </div>

            <div
                class="mt-4 border-t border-parchemin-200 pt-3 dark:border-encre-700"
            >
                <button
                    type="button"
                    class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 disabled:opacity-40 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    :disabled="confort.auxValeursParDefaut.value"
                    @click="confort.toutReinitialiser()"
                >
                    Revenir aux valeurs d'origine
                </button>
            </div>
        </div>
    </div>
</template>
