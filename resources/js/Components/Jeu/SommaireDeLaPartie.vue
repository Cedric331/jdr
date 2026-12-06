<script setup>
import axios from 'axios';
import { ref, watch } from 'vue';

/**
 * Le sommaire de TOUTE la partie, scène par scène.
 *
 * Il vivait en tête de la table des tours, dans la marge du récit, et il y
 * était mal : cette marge appartient à la lecture en cours, elle liste les
 * dix derniers tours et sert à faire un pas en arrière. Le sommaire, lui,
 * est une commande de la partie entière, au même titre que les réglages ou
 * le rappel. Sa place est dans l'en-tête, avec les autres.
 *
 * Il ne porte que des numéros et des titres, jamais une ligne de texte :
 * mille tours tiennent ainsi dans quelques kilooctets, là où leur contenu
 * ferait des mégaoctets. La RECHERCHE vit ici aussi : « comment s'appelait
 * le forgeron ? » est une question de navigation, et le sommaire sait déjà
 * sauter au tour trouvé.
 */
const props = defineProps({
    /** Les scènes et leurs numéros de tour, servis par le serveur. */
    sommaire: { type: Array, default: () => [] },

    /** Le slug de la partie, pour la route de recherche. */
    partie: { type: String, default: null },
});

const emit = defineEmits(['sauter-au-tour']);

const ouvert = ref(false);

const allerAuTour = (numero) => {
    ouvert.value = false;
    emit('sauter-au-tour', numero);
};

/*
 * La recherche interroge le serveur : le fil du navigateur ne porte que
 * dix tours, chercher dedans raterait tout le reste de la campagne. À la
 * pause de frappe, jamais à la touche : chaque requête a un quota.
 */
const recherche = ref('');
const resultats = ref(null);
const chercheEnCours = ref(false);

let debat = null;

watch(recherche, (valeur) => {
    clearTimeout(debat);

    if (valeur.trim().length < 2) {
        resultats.value = null;
        return;
    }

    debat = setTimeout(async () => {
        chercheEnCours.value = true;

        try {
            const reponse = await axios.get(
                route('parties.recherche', props.partie),
                { params: { q: valeur.trim() } },
            );
            resultats.value = reponse.data.resultats;
        } catch {
            // Quota atteint ou réseau coupé : on retombe sur le sommaire,
            // la recherche est un confort, pas une porte.
            resultats.value = null;
        } finally {
            chercheEnCours.value = false;
        }
    }, 450);
});
</script>

<template>
    <button
        v-if="sommaire.length"
        type="button"
        class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
        title="Toute la partie, scène par scène"
        @click="ouvert = true"
    >
        Sommaire
    </button>

    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            leave-active-class="transition duration-150 ease-in"
            leave-to-class="opacity-0"
        >
            <div
                v-if="ouvert"
                class="police-panneau fixed inset-0 z-50 flex items-center justify-center p-4"
                role="dialog"
                aria-modal="true"
                aria-label="Sommaire de la partie"
                @keydown.esc="ouvert = false"
            >
                <div
                    class="absolute inset-0 bg-encre-950/70 backdrop-blur-[2px]"
                    @click="ouvert = false"
                ></div>

                <div
                    class="feuille grain-papier defilement-discret relative max-h-[80vh] w-full max-w-lg overflow-y-auto p-6"
                >
                    <span
                        class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-transparent via-laiton-400 to-transparent"
                        aria-hidden="true"
                    ></span>

                    <button
                        type="button"
                        class="absolute right-4 top-4 rounded p-1 text-stone-400 transition hover:text-stone-800 dark:text-stone-500 dark:hover:text-stone-200"
                        aria-label="Fermer le sommaire"
                        @click="ouvert = false"
                    >
                        <svg
                            class="h-4 w-4"
                            viewBox="0 0 20 20"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.5"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <path d="M5 5l10 10M15 5L5 15" />
                        </svg>
                    </button>

                    <h2 class="titre-ouvrage text-xl">Sommaire</h2>
                    <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">
                        Toute la partie, scène par scène. Le fil n'en charge que
                        dix tours à la fois : un saut remplace la fenêtre au
                        lieu de tout remonter, et on redescend ensuite jusqu'au
                        présent.
                    </p>

                    <!-- La recherche : elle interroge toute la partie, pas
                         seulement les dix tours chargés par le fil. -->
                    <input
                        v-if="partie"
                        v-model="recherche"
                        type="search"
                        placeholder="Chercher un nom, un lieu, une réplique…"
                        aria-label="Chercher dans le récit"
                        class="mt-4 w-full rounded border border-parchemin-200 bg-parchemin-50/60 px-2.5 py-1.5 text-sm text-stone-800 placeholder:text-stone-400 focus:border-laiton-400 focus:outline-none dark:border-encre-700 dark:bg-encre-800/60 dark:text-stone-200 dark:placeholder:text-stone-500 dark:focus:border-laiton-600"
                    />

                    <div v-if="resultats !== null" class="mt-3">
                        <p
                            v-if="resultats.length === 0 && !chercheEnCours"
                            class="text-sm italic text-stone-500 dark:text-stone-400"
                        >
                            Rien dans le récit pour «&nbsp;{{
                                recherche.trim()
                            }}&nbsp;».
                        </p>

                        <ul v-else class="space-y-2">
                            <li
                                v-for="(r, i) in resultats"
                                :key="i"
                            >
                                <button
                                    type="button"
                                    class="w-full rounded border border-parchemin-200 px-3 py-2 text-left transition hover:border-laiton-400 dark:border-encre-700 dark:hover:border-laiton-600"
                                    :disabled="r.tour === null"
                                    :title="
                                        r.tour === null
                                            ? 'Avant le premier tour'
                                            : `Aller au tour ${r.tour}`
                                    "
                                    @click="r.tour !== null && allerAuTour(r.tour)"
                                >
                                    <span
                                        class="mention block text-laiton-600 dark:text-laiton-400"
                                    >
                                        {{
                                            r.tour === null
                                                ? 'Ouverture'
                                                : `Tour ${r.tour}`
                                        }}
                                        ·
                                        {{ r.personnage || r.auteur }}
                                    </span>
                                    <span
                                        class="mt-0.5 block text-xs leading-relaxed text-stone-600 dark:text-stone-400"
                                    >
                                        {{ r.extrait }}
                                    </span>
                                </button>
                            </li>
                        </ul>
                    </div>

                    <section
                        v-show="resultats === null"
                        v-for="scene in sommaire"
                        :key="scene.numero"
                        class="mt-5"
                    >
                        <h3 class="mention">
                            Scène {{ scene.numero
                            }}<template v-if="scene.titre">
                                · {{ scene.titre }}</template
                            >
                        </h3>

                        <div class="mt-1.5 flex flex-wrap gap-1">
                            <button
                                v-for="t in scene.tours"
                                :key="t"
                                type="button"
                                class="rounded border border-parchemin-200 px-2 py-1 font-mono text-xs text-stone-600 transition hover:border-laiton-400 hover:text-stone-900 dark:border-encre-700 dark:text-stone-400 dark:hover:border-laiton-600 dark:hover:text-stone-100"
                                :title="`Aller au tour ${t}`"
                                @click="allerAuTour(t)"
                            >
                                {{ t }}
                            </button>
                        </div>
                    </section>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
