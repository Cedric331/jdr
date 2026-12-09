<script setup>
import { Head } from '@inertiajs/vue3';
import DocumentPublic from '@/Layouts/DocumentPublic.vue';

/**
 * Les conditions d'utilisation : le contrat que l'inscription fait accepter.
 * Écrites pour être lues, pas pour impressionner : chaque section dit ce que
 * le joueur peut attendre du site, et ce que le site attend de lui. Le jour
 * où une offre payante existera, les conditions de vente seront un document
 * à part : ici ne vit que l'usage du jeu.
 */
defineProps({
    contact: { type: String, required: true },
});
</script>

<template>
    <Head title="Conditions d'utilisation" />

    <DocumentPublic titre="Conditions d'utilisation">
        <p class="text-sm text-stone-500 dark:text-stone-400">
            Version du 9 décembre 2026.
        </p>

        <h2>Ce que vous acceptez</h2>
        <p>
            Ce site est un jeu de rôle en ligne : plusieurs joueurs, chacun chez
            soi, jouent la même partie, et le rôle du maître du jeu est tenu par
            un modèle d'intelligence artificielle. Créer un compte vaut
            acceptation des présentes conditions et de la
            <a
                :href="route('confidentialite')"
                class="text-laiton-600 underline underline-offset-2 dark:text-laiton-400"
                >politique de confidentialité</a
            >. Si elles évoluent, la nouvelle version est publiée ici avec sa
            date, et les changements qui comptent vous sont annoncés.
        </p>

        <h2>Votre compte</h2>
        <ul>
            <li>Le jeu est ouvert à partir de <strong>quinze ans</strong>.</li>
            <li>
                Vous répondez de ce qui se fait depuis votre compte : gardez
                votre mot de passe pour vous, et prévenez-nous à l'adresse de
                contact si vous pensez qu'il a fuité.
            </li>
            <li>
                Vous pouvez supprimer votre compte à tout moment depuis « Mon
                compte » ; ce qu'il advient de vos données est décrit dans la
                politique de confidentialité.
            </li>
        </ul>

        <h2>Le maître du jeu est une intelligence artificielle</h2>
        <p>
            Les récits, les arbitrages et les réponses du maître du jeu sont
            produits par un modèle d'intelligence artificielle. C'est de la
            <strong>fiction</strong> : rien de ce que le maître du jeu écrit ne
            constitue une information fiable sur le monde réel, ni un conseil
            d'aucune sorte. Comme tout système de ce genre, il peut se tromper,
            inventer, ou produire un texte maladroit ; les dés, eux, sont
            toujours tirés par le serveur, jamais par le modèle.
        </p>

        <h2>Vos contenus, vos récits</h2>
        <p>
            Ce que vous écrivez vous appartient. En jouant, vous autorisez le
            site à afficher vos messages et vos personnages aux joueurs de votre
            table, et à transmettre les textes de jeu aux fournisseurs
            d'intelligence artificielle qui font fonctionner le maître du jeu,
            dans les limites décrites par la politique de confidentialité. Les
            récits produits à une table appartiennent à cette table.
        </p>

        <h2>La conduite à la table</h2>
        <p>
            Le jeu met en scène des combats, des menaces et des personnages
            sombres : c'est la fiction du jeu de rôle, et elle est la bienvenue.
            Ne sont en revanche pas admis : les contenus illicites, le
            harcèlement d'un autre joueur réel, l'usurpation d'identité, et les
            tentatives de détourner le maître du jeu de son rôle ou de
            contourner les protections du site. Un compte qui enfreint ces
            règles peut être suspendu ou fermé, après avertissement sauf urgence
            ; un contenu peut être masqué. Pour signaler un abus, écrivez à
            l'adresse de contact.
        </p>

        <h2>Ce que le site promet, et ce qu'il ne promet pas</h2>
        <p>
            Nous faisons le nécessaire pour que le service soit disponible et
            que les parties soient conservées, sans pouvoir garantir une
            disponibilité continue : une interruption de maintenance ou une
            panne restent possibles. Le site peut évoluer ; si une évolution
            devait retirer une fonction importante ou fermer le service, vous
            seriez prévenus avec un délai raisonnable pour exporter vos données,
            comme la politique de confidentialité le prévoit.
        </p>
        <p>
            Le jeu s'essaie gratuitement ; jouer davantage passe par un
            abonnement ou des recharges de tours, régis par les
            <a
                :href="route('conditions-de-vente')"
                class="text-laiton-600 underline underline-offset-2 dark:text-laiton-400"
                >conditions de vente</a
            >, qui disent les prix, la résiliation et le droit de rétractation.
        </p>

        <h2>Droit applicable</h2>
        <p>
            Les présentes conditions sont soumises au droit français. Pour toute
            question ou réclamation, écrivez d'abord à
            <a
                :href="`mailto:${contact}`"
                class="text-laiton-600 underline underline-offset-2 dark:text-laiton-400"
                >{{ contact }}</a
            >
            : la plupart des différends se règlent là. À défaut, les
            juridictions françaises sont compétentes, sans priver un
            consommateur des protections de son droit national.
        </p>
    </DocumentPublic>
</template>
