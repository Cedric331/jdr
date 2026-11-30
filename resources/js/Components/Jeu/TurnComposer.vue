<script setup>
import { computed, ref } from 'vue';
import { useForm, router } from '@inertiajs/vue3';

const props = defineProps({
    partie: Object,
    tour: Object,
});

const CANAUX = [
    {
        valeur: 'public',
        libelle: 'Public',
        aide: 'Vu de toute la table.',
    },
    {
        valeur: 'prive_mj',
        libelle: 'Privé au MJ',
        aide: 'Seul le MJ le lit. Pour une action discrète ou une question de règle.',
    },
    {
        valeur: 'hors_jeu',
        libelle: 'Hors-jeu',
        aide: "Entre joueurs. N'est jamais envoyé au MJ, et le temps du jeu ne bouge pas.",
    },
];

const form = useForm({
    contenu: '',
    canal: 'public',
    hors_fiction: false,
});

const canalActif = computed(() =>
    CANAUX.find((c) => c.valeur === form.canal),
);

const peutEcrire = computed(
    () => props.tour?.statut === 'ouvert' || form.canal === 'hors_jeu',
);

const envoyer = () => {
    if (form.contenu.trim() === '') return;

    form.post(route('parties.messages.store', props.partie.slug), {
        preserveScroll: true,
        onSuccess: () => form.reset('contenu'),
    });
};

const action = (nom) =>
    router.post(route(`parties.tour.${nom}`, props.partie.slug), {}, {
        preserveScroll: true,
    });

const jAiJoue = computed(
    () => props.tour?.monStatut === 'valide' || props.tour?.monStatut === 'passe',
);
</script>

<template>
    <div class="border-t border-stone-200 bg-white px-4 py-3 sm:px-6">
        <div class="mb-2 flex flex-wrap items-center gap-2">
            <button
                v-for="canal in CANAUX"
                :key="canal.valeur"
                type="button"
                class="rounded-full px-3 py-1 text-xs transition"
                :class="
                    form.canal === canal.valeur
                        ? 'bg-stone-800 text-white'
                        : 'bg-stone-100 text-stone-600 hover:bg-stone-200'
                "
                @click="form.canal = canal.valeur"
            >
                {{ canal.libelle }}
            </button>

            <label
                v-if="form.canal === 'prive_mj'"
                class="ml-1 flex items-center gap-1.5 text-xs text-stone-600"
            >
                <input
                    v-model="form.hors_fiction"
                    type="checkbox"
                    class="rounded border-stone-300 text-amber-600 focus:ring-amber-500"
                />
                Question de règle (hors-fiction)
            </label>
        </div>

        <p class="mb-2 text-xs text-stone-500">{{ canalActif.aide }}</p>

        <form @submit.prevent="envoyer">
            <textarea
                v-model="form.contenu"
                rows="3"
                :disabled="!peutEcrire"
                class="block w-full resize-none rounded-md border-stone-300 text-[15px] shadow-sm focus:border-amber-500 focus:ring-amber-500 disabled:bg-stone-50 disabled:text-stone-400"
                :placeholder="
                    peutEcrire
                        ? 'Que fais-tu ?'
                        : 'Le tour est en cours de résolution.'
                "
                @keydown.enter.exact.prevent="envoyer"
            ></textarea>

            <p v-if="form.errors.contenu" class="mt-1 text-xs text-red-600">
                {{ form.errors.contenu }}
            </p>

            <div class="mt-2 flex flex-wrap items-center gap-2">
                <button
                    type="submit"
                    :disabled="form.processing || !peutEcrire"
                    class="rounded-md bg-stone-800 px-4 py-2 text-sm text-white transition hover:bg-stone-700 disabled:opacity-40"
                >
                    Envoyer
                </button>

                <div class="ml-auto flex items-center gap-2">
                    <button
                        v-if="!jAiJoue"
                        type="button"
                        class="rounded-md border border-stone-300 px-3 py-2 text-sm text-stone-700 transition hover:bg-stone-100"
                        @click="action('passer')"
                    >
                        Je passe
                    </button>

                    <button
                        v-if="!jAiJoue"
                        type="button"
                        class="rounded-md bg-amber-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-amber-500"
                        @click="action('valider')"
                    >
                        Valider mon tour
                    </button>

                    <button
                        v-else
                        type="button"
                        class="rounded-md border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 transition hover:bg-emerald-100"
                        @click="action('devalider')"
                    >
                        {{ tour?.monStatut === 'passe' ? 'J\'ai passé' : 'Validé' }}
                        — revenir
                    </button>
                </div>
            </div>
        </form>
    </div>
</template>
