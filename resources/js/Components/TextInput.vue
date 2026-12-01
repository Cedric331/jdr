<script setup>
import { onMounted, ref } from 'vue';

const model = defineModel({
    type: String,
    required: true,
});

const input = ref(null);

onMounted(() => {
    if (input.value.hasAttribute('autofocus')) {
        input.value.focus();
    }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <!-- Fond de parchemin et non blanc pur : le champ appartient à la
         feuille, il n'est pas posé dessus. Le trait s'assombrit au survol,
         comme une ligne qu'on repasse à l'encre. -->
    <input
        class="rounded-md border-parchemin-200 bg-parchemin-50 text-stone-800 shadow-sm transition placeholder:text-stone-400 hover:border-laiton-300 focus:border-amber-500 focus:ring-amber-500 disabled:bg-parchemin-100 disabled:text-stone-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200 dark:placeholder:text-stone-600 dark:hover:border-laiton-700"
        v-model="model"
        ref="input"
    />
</template>
