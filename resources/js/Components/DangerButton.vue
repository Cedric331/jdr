<template>
    <!-- Le sceau de cire : la couleur de ce qui ne se défait pas, la même
         que la tranche des modales de confirmation. Le rouge générique du
         système disait « erreur » ; la cire dit « engagement ». -->
    <button
        class="inline-flex items-center justify-center rounded-md border border-cire-700 bg-gradient-to-b from-cire-500 to-cire-600 px-4 py-2 text-sm font-semibold text-parchemin-50 shadow-sm transition hover:from-cire-400 hover:to-cire-500 focus:outline-none focus-visible:ring-2 focus-visible:ring-cire-500 focus-visible:ring-offset-2 active:from-cire-600 active:to-cire-700 disabled:cursor-not-allowed disabled:opacity-50"
    >
        <slot />
    </button>
</template>
