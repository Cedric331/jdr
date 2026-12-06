<script setup>
/**
 * Le capital de points, placé par le joueur.
 *
 * Les dés sont tirés et ne bougeront plus : leur somme fait un capital, et
 * c'est lui qu'on dépense, caractéristique par caractéristique, entre les
 * bornes du tirage. Le bonus de race s'affiche à côté de chaque ligne,
 * pour qu'on place ses points en voyant où la race ajoute les siens.
 *
 * Rien n'est encore parti au MJ : cet écran est la dernière marche avant
 * l'appel, et celui qui préfère l'ancienne manière lui délègue le placement.
 */
import { computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';

const props = defineProps({
    partie: Object,
    /** Le tirage affiché : capital, bonus par caractéristique, répartition déjà envoyée. */
    tirage: Object,
    /** Les bornes et les libellés, donnés par le jeu. */
    reglage: Object,
});

const emit = defineEmits(['modifier']);

const min = computed(() => props.reglage?.min ?? 3);
const max = computed(() => props.reglage?.max ?? 18);
const capital = computed(() => props.tirage?.capital ?? 0);
const libelles = computed(() => props.reglage?.caracteristiques ?? {});

/** Chaque ligne part à la borne basse : tout le capital reste à dépenser. */
const depart = () => {
    const valeurs = {};

    for (const carac of Object.keys(libelles.value)) {
        valeurs[carac] = props.tirage?.repartition?.[carac] ?? min.value;
    }

    return valeurs;
};

const form = useForm({ caracteristiques: depart() });

const depense = computed(() =>
    Object.values(form.caracteristiques).reduce((somme, v) => somme + v, 0),
);

const reste = computed(() => capital.value - depense.value);

const bonus = (carac) => props.tirage?.bonusParCarac?.[carac] ?? 0;

const borner = (carac) => {
    const brut = Math.round(Number(form.caracteristiques[carac]) || min.value);

    form.caracteristiques[carac] = Math.max(
        min.value,
        Math.min(max.value, brut),
    );
};

const ajouter = (carac, pas) => {
    form.caracteristiques[carac] += pas;
    borner(carac);
};

const envoyer = () =>
    form.post(route('parties.personnage.repartir', props.partie.slug), {
        preserveScroll: true,
    });

const deleguer = () =>
    router.post(
        route('parties.personnage.repartir', props.partie.slug),
        { deleguer: true },
        { preserveScroll: true },
    );
</script>

<template>
    <div
        class="animate-apparait rounded-lg border border-parchemin-200 bg-parchemin-50 p-6 shadow-sm dark:border-encre-700 dark:bg-encre-900"
    >
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h3 class="titre-ouvrage text-lg">Placez vos points</h3>
            <p class="text-sm text-stone-500 dark:text-stone-400">
                Capital tiré :
                <strong
                    class="tabular-nums text-stone-800 dark:text-stone-200"
                    >{{ capital }}</strong
                >
                points
            </p>
        </div>

        <p class="mt-1 text-stone-600 dark:text-stone-400">
            Les dés sont tirés, leur somme est à vous : répartissez-la entre
            {{ min }} et {{ max }} par caractéristique. Le bonus de race
            s'ajoutera par-dessus, il est affiché à côté.
        </p>

        <!-- Le solde, toujours sous les yeux : c'est lui qu'on dépense. -->
        <p
            class="mt-4 rounded-md border px-3 py-2 text-sm font-medium tabular-nums"
            :class="
                reste === 0
                    ? 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200'
                    : 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200'
            "
            role="status"
        >
            <template v-if="reste > 0">
                Reste à placer : {{ reste }} point(s).
            </template>
            <template v-else-if="reste < 0">
                {{ -reste }} point(s) de trop : retirez-en.
            </template>
            <template v-else>
                Tout est placé : vous pouvez envoyer au maître du jeu.
            </template>
        </p>

        <ul class="mt-4 space-y-2">
            <li
                v-for="(libelle, carac) in libelles"
                :key="carac"
                class="flex items-center gap-3"
            >
                <span
                    class="w-28 shrink-0 text-stone-700 dark:text-stone-300"
                    >{{ libelle }}</span
                >

                <button
                    type="button"
                    class="h-8 w-8 shrink-0 rounded-md border border-parchemin-200 text-lg leading-none text-stone-700 transition hover:bg-parchemin-50 disabled:opacity-30 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-800"
                    :disabled="form.caracteristiques[carac] <= min"
                    :aria-label="`Retirer un point de ${libelle}`"
                    @click="ajouter(carac, -1)"
                >
                    −
                </button>

                <input
                    v-model.number="form.caracteristiques[carac]"
                    type="number"
                    :min="min"
                    :max="max"
                    :aria-label="libelle"
                    class="w-16 rounded-md border-parchemin-200 text-center tabular-nums shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                    @change="borner(carac)"
                />

                <button
                    type="button"
                    class="h-8 w-8 shrink-0 rounded-md border border-parchemin-200 text-lg leading-none text-stone-700 transition hover:bg-parchemin-50 disabled:opacity-30 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-800"
                    :disabled="
                        form.caracteristiques[carac] >= max || reste <= 0
                    "
                    :aria-label="`Ajouter un point à ${libelle}`"
                    @click="ajouter(carac, 1)"
                >
                    +
                </button>

                <!-- Le bonus de race et le total : on place en connaissance. -->
                <span
                    class="ml-auto text-sm tabular-nums text-stone-500 dark:text-stone-400"
                >
                    <template v-if="bonus(carac)">
                        +{{ bonus(carac) }} race ·
                    </template>
                    <strong class="text-stone-800 dark:text-stone-200">
                        {{ form.caracteristiques[carac] + bonus(carac) }}
                    </strong>
                </span>
            </li>
        </ul>

        <InputError class="mt-3" :message="form.errors.caracteristiques" />

        <div class="mt-5 flex flex-wrap items-center justify-end gap-3">
            <button
                type="button"
                class="mr-auto text-sm text-stone-500 underline hover:text-stone-800 dark:text-stone-400 dark:hover:text-stone-200"
                @click="emit('modifier')"
            >
                Modifier mes réponses
            </button>

            <SecondaryButton :disabled="form.processing" @click="deleguer">
                Laisser le maître du jeu placer
            </SecondaryButton>

            <PrimaryButton
                :disabled="reste !== 0 || form.processing"
                @click="envoyer"
            >
                Envoyer au maître du jeu
            </PrimaryButton>
        </div>
    </div>
</template>
