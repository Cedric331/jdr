<script setup>
import { nextTick, ref, watch } from 'vue';
import DiceRollCard from '@/Components/Jeu/DiceRollCard.vue';
import SceneImage from '@/Components/Jeu/SceneImage.vue';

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

// On suit le fil : un nouveau message doit être visible sans avoir à
// faire défiler soi-même.
const auBas = async () => {
    await nextTick();
    fil.value?.scrollTo({ top: fil.value.scrollHeight, behavior: 'smooth' });
};

watch(() => props.entrees.length, auBas);
watch(() => props.narrationEnCours, auBas);

const heure = (iso) =>
    new Date(iso).toLocaleTimeString('fr-FR', {
        hour: '2-digit',
        minute: '2-digit',
    });
</script>

<template>
    <div
        ref="fil"
        class="flex-1 space-y-4 overflow-y-auto px-4 py-6 sm:px-6"
        role="log"
        aria-live="polite"
    >
        <p
            v-if="entrees.length === 0 && !mjEcrit"
            class="py-12 text-center text-sm text-stone-500"
        >
            La partie n'a pas encore commencé.
        </p>

        <template v-for="entree in entrees" :key="entree.cle">
            <!-- Un jet de dés, avec son détail : les règles l'exigent. -->
            <DiceRollCard v-if="entree.type === 'jet'" :jet="entree.donnee" />

            <SceneImage
                v-else-if="entree.type === 'image'"
                :image="entree.donnee"
            />

            <article
                v-else
                class="group"
                :class="{
                    'rounded-md border-l-2 border-amber-500 bg-amber-50/60 py-2 pl-4 pr-3':
                        entree.donnee.canal === 'prive_mj',
                }"
            >
                <header class="flex flex-wrap items-baseline gap-x-2">
                    <span
                        class="text-sm font-medium"
                        :class="
                            entree.donnee.auteurType === 'mj'
                                ? 'font-serif text-amber-800'
                                : 'text-stone-800'
                        "
                    >
                        {{ entree.donnee.personnage ?? entree.donnee.auteur }}
                    </span>

                    <span
                        v-if="entree.donnee.canal === 'prive_mj'"
                        class="rounded bg-amber-200 px-1.5 py-0.5 text-[11px] text-amber-900"
                    >
                        {{
                            entree.donnee.horsFiction
                                ? 'Question de règle'
                                : 'Privé au MJ'
                        }}
                    </span>

                    <time
                        class="ml-auto text-xs text-stone-400 opacity-0 transition group-hover:opacity-100"
                        :datetime="entree.donnee.date"
                    >
                        {{ heure(entree.donnee.date) }}
                    </time>
                </header>

                <p
                    class="mt-1 whitespace-pre-wrap text-[15px] leading-relaxed"
                    :class="
                        entree.donnee.auteurType === 'mj'
                            ? 'font-serif text-stone-800'
                            : 'text-stone-700'
                    "
                >
                    {{ entree.donnee.contenu }}
                </p>
            </article>
        </template>

        <!-- Narration diffusée au fil de l'écriture (phase 2). -->
        <article v-if="mjEcrit" class="animate-pulse-slow">
            <header class="text-sm font-medium text-amber-800">
                Maître du jeu
            </header>
            <p
                class="mt-1 whitespace-pre-wrap font-serif text-[15px] leading-relaxed text-stone-800"
            >
                {{ narrationEnCours
                }}<span class="ml-0.5 inline-block h-4 w-1 bg-amber-700"></span>
            </p>
        </article>
    </div>
</template>
