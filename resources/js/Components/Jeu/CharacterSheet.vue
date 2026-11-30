<script setup>
import { computed } from 'vue';

const props = defineProps({
    fiche: Object,
    lienCreation: String,
});

const sheet = computed(() => props.fiche?.sheet ?? {});

const CARACS = [
    ['force', 'Force'],
    ['endurance', 'Endurance'],
    ['dexterite', 'Dextérité'],
    ['intelligence', 'Intelligence'],
    ['perception', 'Perception'],
    ['charisme', 'Charisme'],
];

const pv = computed(() => sheet.value.pv ?? { actuels: 0, max: 0 });

/** À un quart des PV ou moins : −3 à tous les jets (règles, section 5). */
const gravementBlesse = computed(
    () => pv.value.max > 0 && pv.value.actuels <= Math.floor(pv.value.max / 4),
);
</script>

<template>
    <div v-if="fiche" class="space-y-5 p-4">
        <div>
            <h3 class="font-serif text-lg text-stone-900 dark:text-stone-100">
                {{ fiche.name }}
            </h3>
            <p class="text-xs text-stone-500 dark:text-stone-400">
                {{ sheet.peuple }} · {{ sheet.role }}
                <span v-if="sheet.statut"> · {{ sheet.statut }}</span>
            </p>
        </div>

        <div>
            <div class="flex items-baseline justify-between text-sm">
                <span class="text-stone-600 dark:text-stone-400"
                    >Points de vie</span
                >
                <span
                    class="font-mono"
                    :class="
                        gravementBlesse
                            ? 'text-red-700 dark:text-red-300'
                            : 'text-stone-800 dark:text-stone-200'
                    "
                >
                    {{ pv.actuels }} / {{ pv.max }}
                </span>
            </div>
            <div
                class="mt-1 h-2 overflow-hidden rounded-full bg-stone-200 dark:bg-encre-700"
            >
                <div
                    class="h-full rounded-full transition-all"
                    :class="gravementBlesse ? 'bg-red-600' : 'bg-emerald-600'"
                    :style="{
                        width: (pv.max ? (pv.actuels / pv.max) * 100 : 0) + '%',
                    }"
                ></div>
            </div>
            <p
                v-if="gravementBlesse"
                class="mt-1 text-xs text-red-700 dark:text-red-300"
            >
                Blessure grave : −3 à tous les jets.
            </p>
        </div>

        <dl class="grid grid-cols-2 gap-x-4 gap-y-1.5 text-sm">
            <template v-for="[cle, libelle] in CARACS" :key="cle">
                <dt class="text-stone-600 dark:text-stone-400">
                    {{ libelle }}
                </dt>
                <dd
                    class="text-right font-mono text-stone-800 dark:text-stone-200"
                >
                    {{ sheet.caracteristiques?.[cle] ?? ' ' }}
                </dd>
            </template>
        </dl>

        <dl
            class="grid grid-cols-2 gap-x-4 gap-y-1.5 border-t border-stone-200 pt-3 text-sm dark:border-encre-700"
        >
            <dt class="text-stone-600 dark:text-stone-400">Défense</dt>
            <dd class="text-right font-mono">{{ sheet.defense ?? ' ' }}</dd>
            <dt class="text-stone-600 dark:text-stone-400">Niveau</dt>
            <dd class="text-right font-mono">{{ sheet.niveau ?? 1 }}</dd>
            <dt class="text-stone-600 dark:text-stone-400">XP</dt>
            <dd class="text-right font-mono">{{ sheet.xp ?? 0 }}</dd>
            <dt class="text-stone-600 dark:text-stone-400">Argent</dt>
            <dd class="text-right font-mono">{{ sheet.argent_pa ?? 0 }} pa</dd>
        </dl>

        <div v-if="sheet.inventaire?.length">
            <h4
                class="mb-1 text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
            >
                Inventaire
            </h4>
            <ul class="space-y-1 text-sm text-stone-700 dark:text-stone-300">
                <li
                    v-for="(objet, i) in sheet.inventaire"
                    :key="i"
                    class="flex justify-between gap-2"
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

        <div v-if="sheet.sequelles?.length">
            <h4
                class="mb-1 text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
            >
                Séquelles
            </h4>
            <ul
                class="list-inside list-disc text-sm text-stone-700 dark:text-stone-300"
            >
                <li v-for="(s, i) in sheet.sequelles" :key="i">{{ s }}</li>
            </ul>
        </div>
    </div>

    <div
        v-else
        class="space-y-3 p-4 text-sm text-stone-500 dark:text-stone-400"
    >
        <p>Vous n'avez pas encore de personnage dans cette partie.</p>
        <a
            v-if="lienCreation"
            :href="lienCreation"
            class="inline-block rounded-md bg-stone-800 px-3 py-1.5 text-sm font-semibold text-white hover:bg-stone-700 dark:bg-stone-100 dark:text-encre-900 dark:hover:bg-white"
        >
            Créer mon personnage
        </a>
    </div>
</template>
