<template>
    <!-- Le sceau de laiton : l'action principale porte la couleur du jeu,
         pas celle du texte. Un seul composant, et tous les « Envoyer »,
         « Créer », « Enregistrer » de l'application prennent l'identite. -->
    <button
        class="inline-flex items-center justify-center rounded-md border border-laiton-600 bg-gradient-to-b from-laiton-500 to-laiton-600 px-4 py-2 text-sm font-semibold text-parchemin-50 shadow-sm transition hover:from-laiton-400 hover:to-laiton-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2 active:from-laiton-600 active:to-laiton-700 disabled:cursor-not-allowed disabled:opacity-50 dark:border-laiton-500 dark:from-laiton-400 dark:to-laiton-500 dark:text-encre-950 dark:hover:from-laiton-300 dark:hover:to-laiton-400 dark:active:from-laiton-500 dark:active:to-laiton-600"
    >
        <slot />
    </button>
</template>
