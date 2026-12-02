<script setup>
import { computed, ref } from 'vue';

/**
 * Le journal de la partie.
 *
 * Il était rangé par type, ce qui est un classement d'archive : bien
 * ordonné, mais il perdait ce qui fait un journal, la suite des
 * événements. On le rend donc dans l'ordre où l'histoire les a produits,
 * et le tri par type devient un FILTRE, qui se défait d'un clic.
 *
 * Le filtre est tenu ici et non envoyé au serveur : les entrées sont déjà
 * toutes là, les redemander ferait un aller-retour pour masquer des lignes
 * qu'on a sous les yeux, et couperait le fil pendant la requête.
 */
const props = defineProps({
    entrees: { type: Array, default: () => [] },
});

const LIBELLES = {
    pnj: 'PNJ',
    lieu: 'Lieux',
    objet: 'Objets',
    quete: 'Quêtes',
    evenement: 'Événements',
    faction: 'Factions',
};

/** Au singulier, pour l'étiquette d'une entrée. */
const SINGULIERS = {
    pnj: 'PNJ',
    lieu: 'Lieu',
    objet: 'Objet',
    quete: 'Quête',
    evenement: 'Événement',
    faction: 'Faction',
};

const typeChoisi = ref(null);

/**
 * Les filtres proposés : seulement les types réellement présents.
 *
 * Offrir « Factions » à une table qui n'en a rencontré aucune donnerait un
 * bouton qui ne fait rien, et laisserait croire qu'il manque quelque chose.
 */
const typesPresents = computed(() => {
    const comptes = new Map();

    for (const e of props.entrees) {
        comptes.set(e.type, (comptes.get(e.type) ?? 0) + 1);
    }

    return [...comptes.entries()].map(([type, nombre]) => ({
        type,
        nombre,
        libelle: LIBELLES[type] ?? type,
    }));
});

/** Du plus récent au plus ancien : c'est ce qu'on vient de vivre. */
const visibles = computed(() => {
    const filtrees = typeChoisi.value
        ? props.entrees.filter((e) => e.type === typeChoisi.value)
        : props.entrees;

    return [...filtrees].reverse();
});

const basculer = (type) => {
    typeChoisi.value = typeChoisi.value === type ? null : type;
};
</script>

<template>
    <div class="p-4">
        <p
            v-if="entrees.length === 0"
            class="text-sm text-stone-500 dark:text-stone-400"
        >
            Le journal se remplira au fil de l'aventure : PNJ rencontrés, lieux
            traversés, objets trouvés, quêtes en cours.
        </p>

        <template v-else>
            <!-- Le filtre. Un second clic sur le même bouton le relâche :
                 pas de bouton « tout » qui prendrait une place de plus. -->
            <div class="mb-3 flex flex-wrap gap-1">
                <button
                    v-for="t in typesPresents"
                    :key="t.type"
                    type="button"
                    class="mention rounded border px-2 py-1 transition"
                    :class="
                        typeChoisi === t.type
                            ? 'border-laiton-400 bg-parchemin-50 text-stone-900 dark:border-laiton-600 dark:bg-encre-800 dark:text-stone-100'
                            : 'border-transparent text-stone-400 hover:text-stone-700 dark:text-stone-600 dark:hover:text-stone-300'
                    "
                    :aria-pressed="typeChoisi === t.type"
                    @click="basculer(t.type)"
                >
                    {{ t.libelle }}
                    <span class="opacity-60">{{ t.nombre }}</span>
                </button>
            </div>

            <ul class="space-y-3">
                <li
                    v-for="entree in visibles"
                    :key="entree.id"
                    class="border-l-2 border-parchemin-200 pl-3 dark:border-encre-700"
                >
                    <div class="flex items-baseline justify-between gap-2">
                        <p
                            class="text-sm font-medium text-stone-800 dark:text-stone-200"
                        >
                            {{ entree.title }}
                        </p>
                        <!-- Le type reste lisible même sans filtre actif :
                             sans lui, une liste chronologique mélange un PNJ
                             et une quête sans qu'on sache lequel est quoi. -->
                        <span class="mention shrink-0">
                            {{ SINGULIERS[entree.type] ?? entree.type }}
                        </span>
                    </div>

                    <p
                        v-if="entree.dateDeJeu"
                        class="text-[11px] italic text-laiton-600 dark:text-laiton-400"
                    >
                        {{ entree.dateDeJeu }}
                    </p>

                    <p
                        class="mt-0.5 text-xs leading-relaxed text-stone-600 dark:text-stone-400"
                    >
                        {{ entree.content }}
                    </p>

                    <p
                        v-if="entree.attitude || entree.statut"
                        class="mt-0.5 text-[11px] text-stone-500 dark:text-stone-400"
                    >
                        <span v-if="entree.attitude">
                            Attitude : {{ entree.attitude }}
                        </span>
                        <span v-if="entree.statut">
                            <span v-if="entree.attitude"> · </span
                            >{{ entree.statut }}
                        </span>
                    </p>
                </li>
            </ul>
        </template>
    </div>
</template>
