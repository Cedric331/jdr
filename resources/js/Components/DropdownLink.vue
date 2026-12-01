<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    href: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <Link
        :href="href"
        class="block w-full px-4 py-2 text-start text-sm leading-5 text-stone-700 transition hover:bg-parchemin-100 focus:bg-parchemin-100 focus:outline-none dark:text-stone-300 dark:hover:bg-encre-700"
    >
        <slot />
    </Link>
</template>
