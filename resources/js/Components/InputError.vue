<script setup>
defineProps({
    message: {
        type: String,
    },
});
</script>

<template>
    <div v-show="message">
        <!-- La cire, pas le rouge du navigateur : une erreur de saisie
             parle la même langue que le reste de la page. -->
        <p class="text-sm text-cire-600 dark:text-cire-400">
            {{ message }}
        </p>
    </div>
</template>
