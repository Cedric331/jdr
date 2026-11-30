<script setup>
import BoutonEcoute from '@/Components/Jeu/BoutonEcoute.vue';
import DiceRollCard from '@/Components/Jeu/DiceRollCard.vue';
import SceneImage from '@/Components/Jeu/SceneImage.vue';
import { nextTick, ref, watch } from 'vue';

const props = defineProps({
    /**
     * Le fil complet : messages, jets de dés et illustrations déjà
     * fusionnés dans l'ordre chronologique. Chaque entrée porte son `type`.
     */
    entrees: { type: Array, default: () => [] },
    narrationEnCours: { type: String, default: '' },
    mjEcrit: { type: Boolean, default: false },
});

const fil = ref(null);

/**
 * On suit le fil, mais seulement si le lecteur y est déjà.
 *
 * Quelqu'un qui remonte pour relire une scène ne doit pas être ramené en
 * bas à chaque message : c'est la façon la plus sûre de rendre un fil
 * illisible à plusieurs.
 */
const auBas = async () => {
    const element = fil.value;
    if (!element) return;

    const proche =
        element.scrollHeight - element.scrollTop - element.clientHeight < 160;

    await nextTick();

    if (proche) {
        element.scrollTo({ top: element.scrollHeight, behavior: 'smooth' });
    }
};

watch(() => props.entrees.length, auBas);
watch(() => props.narrationEnCours, auBas);

const heure = (iso) =>
    new Date(iso).toLocaleTimeString('fr-FR', {
        hour: '2-digit',
        minute: '2-digit',
    });

const estMj = (m) => m.auteurType === 'mj';
const estSysteme = (m) => m.auteurType === 'systeme';
</script>

<template>
    <div
        ref="fil"
        class="defilement-discret flex-1 overflow-y-auto px-4 py-8 sm:px-6"
        role="log"
        aria-live="polite"
    >
        <div class="mx-auto w-full max-w-lecture space-y-6">
            <p
                v-if="entrees.length === 0 && !mjEcrit"
                class="py-16 text-center text-sm text-stone-500 dark:text-stone-400"
            >
                Le fil est encore vide. Il se remplira dès que le MJ aura ouvert
                la scène.
            </p>

            <template v-for="entree in entrees" :key="entree.cle">
                <!-- Un jet de dés, avec son détail : les règles l'exigent. -->
                <DiceRollCard
                    v-if="entree.type === 'jet'"
                    :jet="entree.donnee"
                />

                <SceneImage
                    v-else-if="entree.type === 'image'"
                    :image="entree.donnee"
                />

                <!-- Message de service : discret, il n'est pas du récit. -->
                <p
                    v-else-if="estSysteme(entree.donnee)"
                    class="text-center text-xs italic text-stone-500 dark:text-stone-400"
                >
                    {{ entree.donnee.contenu }}
                </p>

                <article
                    v-else
                    class="group animate-apparait"
                    :class="{
                        'dark:bg-amber-950/40/70 rounded-md border-l-2 border-amber-500 bg-amber-50 py-3 pl-4 pr-3':
                            entree.donnee.canal === 'prive_mj',
                    }"
                >
                    <header class="flex flex-wrap items-baseline gap-x-2">
                        <!-- La narration du MJ n'est pas signée : c'est le
                             récit lui-même, pas quelqu'un qui parle. -->
                        <span
                            v-if="!estMj(entree.donnee)"
                            class="text-sm font-medium text-stone-800 dark:text-stone-200"
                        >
                            {{
                                entree.donnee.personnage ?? entree.donnee.auteur
                            }}
                        </span>

                        <span
                            v-if="entree.donnee.canal === 'prive_mj'"
                            class="dark:bg-amber-800/60/80 rounded bg-amber-200 px-1.5 py-0.5 text-[11px] text-amber-900 dark:text-amber-200"
                        >
                            {{
                                entree.donnee.horsFiction
                                    ? 'Question de règle'
                                    : 'Privé au MJ'
                            }}
                        </span>

                        <time
                            class="ml-auto text-xs text-stone-400 opacity-0 transition group-hover:opacity-100 dark:text-stone-500"
                            :datetime="entree.donnee.date"
                        >
                            {{ heure(entree.donnee.date) }}
                        </time>
                    </header>

                    <!-- Deux régimes de lecture : le récit du MJ, posé et
                         en serif, et les actions des joueurs, plus compactes,
                         qui s'y intercalent. -->
                    <template v-if="estMj(entree.donnee)">
                        <p
                            class="whitespace-pre-wrap font-serif text-[17px] leading-[1.75] text-stone-800 dark:text-stone-200"
                        >
                            {{ entree.donnee.contenu }}
                        </p>

                        <!-- Un récit de jeu de rôle, ça se lit longtemps.
                             Pouvoir l'écouter n'est pas un agrément : c'est
                             ce qui permet de suivre une partie en gardant
                             les yeux ailleurs. -->
                        <BoutonEcoute
                            :texte="entree.donnee.contenu"
                            :cle="entree.cle"
                        />
                    </template>
                    <template v-else>
                        <p
                            class="mt-0.5 whitespace-pre-wrap text-[15px] leading-relaxed text-stone-600 dark:text-stone-400"
                        >
                            {{ entree.donnee.contenu }}
                        </p>

                        <!-- Une réponse privée du MJ est du récit elle
                             aussi : elle mérite le même bouton. -->
                        <BoutonEcoute
                            v-if="
                                entree.donnee.canal === 'prive_mj' &&
                                entree.donnee.auteurType === 'mj'
                            "
                            :texte="entree.donnee.contenu"
                            :cle="entree.cle"
                        />
                    </template>
                </article>
            </template>

            <!-- Narration diffusée au fil de l'écriture.

                 Seul le curseur clignote : faire pulser le paragraphe entier
                 rendait illisible le texte qu'on est en train de lire. -->
            <article v-if="mjEcrit">
                <p
                    class="whitespace-pre-wrap font-serif text-[17px] leading-[1.75] text-stone-800 dark:text-stone-200"
                >
                    {{ narrationEnCours
                    }}<span
                        class="ml-0.5 inline-block h-[1.1em] w-[2px] translate-y-[0.15em] animate-pulse-slow bg-amber-700 align-middle"
                        aria-hidden="true"
                    ></span>
                </p>
                <p
                    class="mt-2 text-xs italic text-stone-400 dark:text-stone-500"
                >
                    Le maître du jeu écrit…
                </p>
            </article>
        </div>
    </div>
</template>
