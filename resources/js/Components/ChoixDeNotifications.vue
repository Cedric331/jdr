<script setup>
/**
 * La liste des familles de courriels, à cocher.
 *
 * Elle sert DEUX écrans : les réglages du compte et la cloche d'une
 * partie, dans le registre. Un seul composant, parce que les deux ne
 * doivent pas pouvoir diverger : ce qu'on coche ici doit se lire pareil
 * là-bas. Les familles viennent du serveur, qui les nomme une fois.
 */
defineProps({
    /** `[{ cle, libelle, aide }]`, servi par le serveur. */
    familles: { type: Array, required: true },

    /** `{ cle: bool }`. Une famille absente vaut cochée. */
    modelValue: { type: Object, required: true },

    /** Désactive tout : le compte a coupé la famille pour toutes ses tables. */
    verrous: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <ul class="space-y-3">
        <li v-for="famille in familles" :key="famille.cle">
            <label
                class="flex cursor-pointer items-start gap-3"
                :class="verrous[famille.cle] ? 'opacity-50' : ''"
            >
                <input
                    type="checkbox"
                    class="dark:border-encre-600 mt-0.5 h-4 w-4 shrink-0 rounded border-parchemin-300 text-laiton-600 focus:ring-amber-500 dark:bg-encre-800"
                    :checked="modelValue[famille.cle] !== false"
                    :disabled="Boolean(verrous[famille.cle])"
                    @change="
                        emit('update:modelValue', {
                            ...modelValue,
                            [famille.cle]: $event.target.checked,
                        })
                    "
                />

                <span class="min-w-0">
                    <span
                        class="block text-sm font-medium text-stone-800 dark:text-stone-200"
                    >
                        {{ famille.libelle }}
                    </span>
                    <span
                        class="block text-xs leading-relaxed text-stone-500 dark:text-stone-400"
                    >
                        {{ famille.aide }}
                    </span>

                    <!-- Un réglage de table ne peut pas rallumer ce que le
                         compte a éteint : le dire, plutôt que de laisser
                         cocher une case sans effet. -->
                    <span
                        v-if="verrous[famille.cle]"
                        class="mt-0.5 block text-xs italic text-stone-400 dark:text-stone-500"
                    >
                        Coupé pour toutes vos parties, dans les réglages de
                        votre compte.
                    </span>
                </span>
            </label>
        </li>
    </ul>
</template>
