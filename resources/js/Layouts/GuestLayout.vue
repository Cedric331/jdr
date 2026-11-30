<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div
        class="flex min-h-screen flex-col items-center justify-center bg-parchemin-100 px-6 py-12 dark:bg-encre-900"
    >
        <Link href="/" class="flex items-center gap-2">
            <span
                class="inline-block h-2 w-2 rounded-full bg-amber-600"
                aria-hidden="true"
            ></span>
            <span
                class="font-serif text-xl tracking-tight text-stone-900 dark:text-stone-100"
            >
                La table
            </span>
        </Link>

        <div
            class="mt-8 w-full rounded-lg border border-parchemin-200 bg-parchemin-50 px-6 py-8 shadow-sm dark:border-encre-700 dark:bg-encre-800 sm:max-w-md sm:px-8"
        >
            <slot />
        </div>
    </div>
</template>
