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
    <input
        class="rounded-md border-stone-300 bg-white text-stone-800 shadow-sm transition placeholder:text-stone-400 focus:border-amber-500 focus:ring-amber-500 disabled:bg-stone-100 disabled:text-stone-500 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-200"
        v-model="model"
        ref="input"
    />
</template>
