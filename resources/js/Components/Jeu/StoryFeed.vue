<script setup>
import { nextTick, ref, watch } from 'vue';

const props = defineProps({
    messages: { type: Array, default: () => [] },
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

watch(() => props.messages.length, auBas);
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
            v-if="messages.length === 0 && !mjEcrit"
            class="py-12 text-center text-sm text-stone-500"
        >
            La partie n'a pas encore commencé.
        </p>

        <article
            v-for="message in messages"
            :key="message.id"
            class="group"
            :class="{
                'rounded-md border-l-2 border-amber-500 bg-amber-50/60 py-2 pl-4 pr-3':
                    message.canal === 'prive_mj',
            }"
        >
            <header class="flex flex-wrap items-baseline gap-x-2">
                <span
                    class="text-sm font-medium"
                    :class="
                        message.auteurType === 'mj'
                            ? 'font-serif text-amber-800'
                            : 'text-stone-800'
                    "
                >
                    {{ message.personnage ?? message.auteur }}
                </span>

                <span
                    v-if="message.canal === 'prive_mj'"
                    class="rounded bg-amber-200 px-1.5 py-0.5 text-[11px] text-amber-900"
                >
                    {{ message.horsFiction ? 'Question de règle' : 'Privé au MJ' }}
                </span>

                <time
                    class="ml-auto text-xs text-stone-400 opacity-0 transition group-hover:opacity-100"
                    :datetime="message.date"
                >
                    {{ heure(message.date) }}
                </time>
            </header>

            <p
                class="mt-1 whitespace-pre-wrap text-[15px] leading-relaxed"
                :class="
                    message.auteurType === 'mj'
                        ? 'font-serif text-stone-800'
                        : 'text-stone-700'
                "
            >
                {{ message.contenu }}
            </p>
        </article>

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
