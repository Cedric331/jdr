<script setup>
defineProps({
    type: {
        type: String,
        default: 'button',
    },
});
</script>

<template>
    <button
        :type="type"
        class="inline-flex items-center justify-center rounded-md border border-parchemin-200 bg-parchemin-50 px-4 py-2 text-sm font-medium text-stone-700 shadow-sm transition hover:bg-parchemin-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-300 dark:hover:bg-encre-700"
    >
        <slot />
    </button>
</template>
