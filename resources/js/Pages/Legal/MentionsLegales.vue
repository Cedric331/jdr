<script setup>
import { Head } from '@inertiajs/vue3';
import DocumentPublic from '@/Layouts/DocumentPublic.vue';

defineProps({
    contact: { type: String, required: true },
});
</script>

<template>
    <Head title="Mentions légales" />

    <DocumentPublic titre="Mentions légales">
        <h2>Éditeur</h2>
        <p>
            Ce site est édité à titre personnel et non professionnel. En
            application de l'article 6, III-2 de la loi n° 2004-575 du 21 juin
            2004 pour la confiance dans l'économie numérique, l'éditeur a choisi
            de ne pas publier son identité ; l'hébergeur ci-dessous en est
            dépositaire. Pour toute demande, écrivez à
            <a
                :href="`mailto:${contact}`"
                class="text-laiton-600 underline underline-offset-2 dark:text-laiton-400"
                >{{ contact }}</a>.
        </p>

        <h2>Hébergeur</h2>
        <p>
            OVH SAS, 2 rue Kellermann, 59100 Roubaix, France —
            +33&nbsp;9&nbsp;72&nbsp;10&nbsp;10&nbsp;07 — ovhcloud.com.
        </p>

        <h2>Propriété intellectuelle</h2>
        <p>
            L'interface, les textes et les illustrations du site sont la
            propriété de son éditeur. Certains contenus de jeu proviennent du
            <em>System Reference Document&nbsp;5.1</em> de Wizards of the Coast,
            utilisé sous licence Creative Commons CC-BY-4.0. Les récits produits
            à une table appartiennent à cette table.
        </p>

        <h2>Signalement</h2>
        <p>
            Pour signaler un contenu ou un abus, écrivez à l'adresse de contact
            ci-dessus en décrivant la partie ou la page concernée.
        </p>
    </DocumentPublic>
</template>
