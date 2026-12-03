<script setup>
/**
 * La fiche, une fois prête : ce que le MJ propose, ce que le joueur peut
 * encore corriger, et la seule sortie de la création.
 */
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { router, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    partie: Object,
    personnage: Object,
    retouchesRestantes: Number,
});

const CARACS = [
    ['force', 'Force'],
    ['endurance', 'Endurance'],
    ['dexterite', 'Dextérité'],
    ['intelligence', 'Intelligence'],
    ['perception', 'Perception'],
    ['charisme', 'Charisme'],
];

const fiche = computed(() => props.personnage?.fiche ?? null);

const retouche = useForm({ precisions: '' });

const demanderAutreVersion = () => {
    if (retouche.precisions.trim() === '') return;

    retouche.post(route('parties.personnage.retoucher', props.partie.slug), {
        preserveScroll: true,
        onSuccess: () => retouche.reset(),
    });
};

/**
 * Le joueur accepte sa fiche.
 *
 * Il repart directement à la table : c'est la seule sortie de la création,
 * et elle ne doit pas demander de chercher un lien de retour.
 */
const validerLaFiche = () =>
    router.post(route('parties.personnage.valider', props.partie.slug));
</script>

<template>
    <div class="space-y-6">
        <div
            class="rounded-lg bg-parchemin-50 p-6 shadow-sm dark:bg-encre-800 sm:p-8"
        >
            <h3 class="font-serif text-2xl text-stone-900 dark:text-stone-100">
                {{ personnage.nom }}
            </h3>
            <p class="mt-1 text-sm text-stone-500 dark:text-stone-400">
                {{ fiche.peuple }} · {{ fiche.role }}
                <span v-if="fiche.origine"> · {{ fiche.origine }}</span>
            </p>

            <p
                v-if="fiche.resume"
                class="mt-4 text-stone-700 dark:text-stone-300"
            >
                {{ fiche.resume }}
            </p>

            <dl
                class="mt-6 grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3"
            >
                <template v-for="[cle, libelle] in CARACS" :key="cle">
                    <div
                        class="flex justify-between border-b border-stone-100 pb-1 dark:border-encre-700"
                    >
                        <dt class="text-stone-600 dark:text-stone-400">
                            {{ libelle }}
                        </dt>
                        <dd
                            class="font-mono text-stone-900 dark:text-stone-100"
                        >
                            {{ fiche.caracteristiques?.[cle] ?? ' ' }}
                        </dd>
                    </div>
                </template>
            </dl>

            <dl
                class="mt-4 grid grid-cols-2 gap-x-6 gap-y-2 text-sm sm:grid-cols-3"
            >
                <div class="flex justify-between">
                    <dt class="text-stone-600 dark:text-stone-400">
                        Points de vie
                    </dt>
                    <dd class="font-mono">
                        {{ fiche.pv?.actuels }} /
                        {{ fiche.pv?.max }}
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-stone-600 dark:text-stone-400">Défense</dt>
                    <dd class="font-mono">{{ fiche.defense }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-stone-600 dark:text-stone-400">Argent</dt>
                    <dd class="font-mono">{{ fiche.argent_pa }} pa</dd>
                </div>
            </dl>

            <div v-if="fiche.inventaire?.length" class="mt-6">
                <h4
                    class="mb-2 flex items-baseline justify-between gap-2 text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
                >
                    <span>Équipement</span>
                    <span
                        v-if="fiche.charge"
                        class="font-mono normal-case tracking-normal"
                        :class="
                            fiche.charge.surcharge
                                ? 'text-amber-700 dark:text-amber-400'
                                : ''
                        "
                    >
                        {{ fiche.charge.occupes }}/{{ fiche.charge.max }}
                        emplacements
                    </span>
                </h4>
                <ul
                    class="space-y-1 text-sm text-stone-700 dark:text-stone-300"
                >
                    <li
                        v-for="(objet, i) in fiche.inventaire"
                        :key="i"
                        class="flex justify-between gap-2 border-b border-stone-100 pb-1 dark:border-encre-700"
                    >
                        <span>{{ objet.nom }}</span>
                        <span
                            class="font-mono text-xs text-stone-500 dark:text-stone-400"
                        >
                            <template v-if="objet.quantite"
                                >×{{ objet.quantite }}</template
                            >
                            <template v-else-if="objet.degats">{{
                                objet.degats
                            }}</template>
                            <template v-else-if="objet.protection"
                                >−{{ objet.protection }}</template
                            >
                        </span>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Corriger : on reparle au MJ, sur les mêmes dés. -->
        <form
            v-if="retouchesRestantes > 0"
            class="rounded-lg border border-parchemin-200 bg-parchemin-50 p-5 dark:border-encre-700 dark:bg-encre-800"
            @submit.prevent="demanderAutreVersion"
        >
            <h4 class="text-sm font-medium text-stone-800 dark:text-stone-200">
                Quelque chose à corriger ?
            </h4>
            <p
                class="mt-1 text-xs leading-relaxed text-stone-500 dark:text-stone-400"
            >
                Répondez au maître du jeu : il reprendra la fiche sur les mêmes
                dés, qui ne changeront pas.
                {{ retouchesRestantes }} échange(s) restant(s), chacun coûte un
                appel.
            </p>
            <TextInput
                v-model="retouche.precisions"
                class="mt-2 block w-full"
                placeholder="Plutôt un archer qu'un bretteur, et un nom sindarin."
            />
            <InputError class="mt-2" :message="retouche.errors.precisions" />
            <SecondaryButton
                class="mt-3"
                :disabled="
                    retouche.processing || retouche.precisions.trim() === ''
                "
                @click="demanderAutreVersion"
            >
                Envoyer au maître du jeu
            </SecondaryButton>
        </form>

        <p v-else class="text-xs text-stone-500 dark:text-stone-400">
            Vous avez utilisé tous vos échanges. L'hôte de la partie peut encore
            corriger la fiche depuis l'administration.
        </p>

        <div class="flex justify-end">
            <PrimaryButton @click="validerLaFiche">
                Ce personnage me va, rejoindre la table
            </PrimaryButton>
        </div>
    </div>
</template>
