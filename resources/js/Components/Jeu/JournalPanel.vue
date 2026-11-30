<script setup>
defineProps({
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

        <div v-else class="space-y-5">
            <section
                v-for="(groupe, type) in entrees.reduce((acc, e) => {
                    (acc[e.type] ??= []).push(e);
                    return acc;
                }, {})"
                :key="type"
            >
                <h4
                    class="mb-1 text-xs font-medium uppercase tracking-wide text-stone-500 dark:text-stone-400"
                >
                    {{ LIBELLES[type] ?? type }}
                </h4>
                <ul class="space-y-2">
                    <li v-for="entree in groupe" :key="entree.id">
                        <p
                            class="text-sm font-medium text-stone-800 dark:text-stone-200"
                        >
                            {{ entree.title }}
                        </p>
                        <p
                            class="text-xs leading-relaxed text-stone-600 dark:text-stone-400"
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
                                · {{ entree.statut }}</span
                            >
                        </p>
                    </li>
                </ul>
            </section>
        </div>
    </div>
</template>
