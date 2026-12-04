<script setup>
import { computed, inject, onMounted, onUnmounted, ref } from 'vue';

const voix = inject('voix', null);

const ouvert = ref(false);

// Escape referme, comme le clic à côté : un panneau qui ne se ferme qu'à
// la souris exclut le clavier.
const surEchap = (e) => {
    if (e.key === 'Escape' && ouvert.value) ouvert.value = false;
};

onMounted(() => window.addEventListener('keydown', surEchap));
onUnmounted(() => window.removeEventListener('keydown', surEchap));

const props = defineProps({
    /** Le timbre fixé par l'hôte, ou null si chacun choisit le sien. */
    imposee: { type: String, default: null },

    /** Icône seule, pour le groupe des réglages personnels de l'en-tête. */
    compact: { type: Boolean, default: false },
});

const aucuneVoix = computed(() => (voix?.voix.value.length ?? 0) === 0);

/**
 * Le niveau d'une voix, écrit à côté de son nom.
 *
 * Sans lui, le joueur essaie, trouve le résultat médiocre et met en cause
 * le service. L'écart vient de la voix : le catalogue d'OpenAI mélange
 * deux générations, et une seule prend vraiment la direction de jeu.
 */
const NIVEAUX = {
    superieure: ' — qualité supérieure',
    moyenne: ' — qualité moyenne',
    gratuite: ' — gratuite',
};

const niveau = (qualite) => NIVEAUX[qualite] ?? '';

/**
 * Une voix distante ne peut pas promettre ce qu'une voix locale promet.
 *
 * Le texte du récit sort alors de la machine, et chaque timbre écouté est
 * une synthèse facturée de plus : le panneau le dit, plutôt que de laisser
 * croire à la gratuité de la voix locale. Tout moteur serveur qui n'est pas
 * le conteneur local est distant : la promesse ne dépend pas du nom du
 * fournisseur.
 */
const distante = computed(
    () =>
        !!voix?.moteur.value &&
        !['piper', 'navigateur', ''].includes(voix.moteur.value),
);
</script>

<template>
    <div v-if="voix?.supportee.value" class="relative">
        <button
            type="button"
            class="inline-flex items-center justify-center transition"
            :class="[
                compact
                    ? 'h-7 w-7'
                    : 'gap-1.5 rounded border px-2.5 py-1 text-xs',
                voix.auto.value || voix.enLecture.value
                    ? compact
                        ? 'text-amber-600 dark:text-amber-300'
                        : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200'
                    : compact
                      ? 'text-stone-500 hover:bg-parchemin-100 hover:text-stone-800 dark:text-stone-400 dark:hover:bg-encre-700 dark:hover:text-stone-200'
                      : 'border-parchemin-200 text-stone-700 hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700',
            ]"
            :aria-expanded="ouvert"
            aria-label="Réglages de la voix"
            title="Réglages de la voix"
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
                <path d="M11 5 6 9H3v6h3l5 4V5z" />
                <path v-if="voix.auto.value" d="M15.5 8.5a5 5 0 0 1 0 7" />
                <path v-if="voix.auto.value" d="M18.5 5.5a9 9 0 0 1 0 13" />
                <path v-else d="m16 9 4 6M20 9l-4 6" />
            </svg>
            <template v-if="!compact">Voix</template>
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
                Lecture à voix haute
            </h3>
            <p
                v-if="distante"
                class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
            >
                Voix synthétisée par le serveur, qui <em>joue</em> le texte au
                lieu de le lire : le récit et les répliques ne sont pas dits du
                même ton. La narration part chez le service de synthèse, une
                seule fois pour toute la table.
            </p>
            <p
                v-else-if="voix.serveur.value"
                class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
            >
                Voix synthétisée par le serveur, gratuitement, et sans qu'un mot
                du récit quitte votre machine. Le texte reste le même pour toute
                la table : seul le timbre vous appartient.
            </p>
            <p
                v-else
                class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
            >
                Elle utilise la voix de votre navigateur, dont la qualité dépend
                de votre système. Gratuite, et aucun texte ne quitte votre
                machine.
            </p>

            <label class="mt-4 flex items-start gap-2">
                <input
                    type="checkbox"
                    class="mt-0.5 rounded border-parchemin-200 text-stone-800 focus:ring-amber-500 dark:border-encre-700 dark:text-stone-200"
                    :checked="voix.auto.value"
                    @change="voix.basculerAuto()"
                />
                <span class="text-xs text-stone-700 dark:text-stone-300">
                    Lire automatiquement chaque nouvelle narration
                    <span class="block text-stone-500 dark:text-stone-400">
                        Sinon, le bouton « Écouter » sous chaque message.
                    </span>
                </span>
            </label>

            <!-- L'hôte a fixé le timbre : on le DIT, au lieu de proposer
                 un choix qui n'aurait aucun effet. La raison est de
                 facture, pas de goût, et elle se comprend mieux écrite. -->
            <p
                v-if="imposee"
                class="mt-4 rounded border border-parchemin-200 px-2 py-1.5 text-xs text-stone-600 dark:border-encre-700 dark:text-stone-400"
            >
                L'hôte a fixé la voix pour toute la table. Le son est gardé sous
                l'empreinte du texte et du timbre : un seul timbre, une seule
                synthèse payée pour tous.
            </p>

            <div v-else-if="voix.voix.value.length" class="mt-4">
                <label
                    for="choix-voix"
                    class="block text-xs font-medium text-stone-700 dark:text-stone-300"
                >
                    Voix
                </label>
                <select
                    id="choix-voix"
                    class="mt-1 block w-full rounded-md border-parchemin-200 text-xs focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    :value="voix.nomVoix.value"
                    @change="voix.choisirLaVoix($event.target.value)"
                >
                    <option value="">Voix par défaut</option>
                    <option
                        v-for="v in voix.voix.value"
                        :key="v.name"
                        :value="v.name"
                    >
                        {{ v.libelle }}{{ niveau(v.qualite) }}
                    </option>
                </select>
            </div>

            <p v-else class="mt-4 text-xs text-amber-800 dark:text-amber-300">
                Aucune voix française installée sur ce système. La lecture
                utilisera la voix par défaut du navigateur.
            </p>

            <p
                v-if="distante"
                class="mt-1 text-xs text-stone-500 dark:text-stone-400"
            >
                Quatre voix sur treize : le catalogue mélange deux générations,
                et seules les voix supérieures jouent vraiment le récit, les
                autres le récitent. Chaque timbre écouté est en outre une
                synthèse de plus à payer pour le même texte.
            </p>
            <p
                v-else-if="voix.serveur.value"
                class="mt-1 text-xs text-stone-500 dark:text-stone-400"
            >
                Le catalogue français de Piper s'arrête à la qualité moyenne :
                aucune de ces voix n'égale une synthèse payante, elles ne
                coûtent simplement rien.
            </p>

            <div class="mt-4">
                <label
                    for="vitesse-voix"
                    class="flex items-center justify-between text-xs font-medium text-stone-700 dark:text-stone-300"
                >
                    Vitesse
                    <span class="font-mono text-stone-500 dark:text-stone-400">
                        {{ voix.vitesse.value.toFixed(2) }}×
                    </span>
                </label>
                <input
                    id="vitesse-voix"
                    type="range"
                    min="0.5"
                    max="1.6"
                    step="0.05"
                    class="mt-1 w-full accent-amber-600"
                    :value="voix.vitesse.value"
                    @input="voix.reglerLaVitesse($event.target.value)"
                />
            </div>

            <p
                v-if="voix.erreur.value"
                class="mt-3 rounded border border-amber-200 bg-amber-50 px-2 py-1.5 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
            >
                {{ voix.erreur.value }}
            </p>

            <p
                v-else-if="aucuneVoix && !voix.serveur.value"
                class="mt-3 rounded border border-amber-200 bg-amber-50 px-2 py-1.5 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
            >
                Aucune voix française sur ce système. Sous Windows, Edge en
                propose de bien meilleures que Chrome.
            </p>

            <div
                class="mt-4 flex items-center gap-2 border-t border-parchemin-200 pt-3 dark:border-encre-700"
            >
                <button
                    type="button"
                    class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    @click="voix.essayer()"
                >
                    Essayer
                </button>
                <button
                    v-if="voix.enLecture.value"
                    type="button"
                    class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    @click="voix.taire()"
                >
                    Arrêter
                </button>
            </div>
        </div>
    </div>
</template>
