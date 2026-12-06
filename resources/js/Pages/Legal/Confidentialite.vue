<script setup>
import { Head } from '@inertiajs/vue3';
import DocumentPublic from '@/Layouts/DocumentPublic.vue';

/**
 * La politique de confidentialité dit ce que le produit FAIT, pas ce qu'un
 * modèle de page dit d'habitude : pas d'analytique ici, pas de cookies
 * tiers, mais des textes de jeu qui partent à une API d'IA, et cela doit
 * être écrit noir sur blanc.
 */
defineProps({
    contact: { type: String, required: true },
});
</script>

<template>
    <Head title="Confidentialité" />

    <DocumentPublic titre="Confidentialité">
        <p>
            Ce site est un jeu de rôle en ligne où un modèle d'intelligence
            artificielle tient le rôle du maître du jeu. Cette page décrit les
            données traitées, pourquoi, et ce que vous pouvez en faire. Le
            responsable du traitement est l'éditeur du site, joignable à
            <a
                :href="`mailto:${contact}`"
                class="text-laiton-600 underline underline-offset-2 dark:text-laiton-400"
                >{{ contact }}</a>.
        </p>

        <h2>Ce qui est collecté</h2>
        <ul>
            <li>
                <strong>Votre compte</strong> : un nom d'affichage, une adresse
                électronique, un mot de passe (conservé haché, jamais lisible).
            </li>
            <li>
                <strong>Le contenu de jeu</strong> : vos personnages, vos
                messages aux tables où vous jouez, votre carnet personnel, les
                récits du maître du jeu.
            </li>
            <li>
                <strong>Des journaux techniques</strong> : adresses IP et
                événements serveur, conservés brièvement pour la sécurité.
            </li>
        </ul>
        <p>
            Vos préférences d'affichage (thème, taille du texte, voix) vivent
            dans votre navigateur, et une copie suit votre compte pour vous
            éviter de les refaire sur un autre appareil. Le seul cookie posé est
            celui de votre session de connexion. Il n'y a ni cookie tiers, ni
            publicité, ni outil de mesure d'audience.
        </p>

        <h2>Ce qui part à des tiers, et pourquoi</h2>
        <ul>
            <li>
                <strong>Hébergement</strong> : les données sont hébergées en
                France (OVH, Roubaix).
            </li>
            <li>
                <strong>Le maître du jeu</strong> : pour produire le récit, les
                textes de jeu (vos actions, les messages publics et privés
                adressés au MJ, les fiches des personnages) sont transmis à
                l'API Claude d'Anthropic (États-Unis). Vos discussions hors-jeu
                entre joueurs et votre carnet personnel ne lui sont
                <strong>jamais</strong> transmis.
            </li>
            <li>
                <strong>Voix et illustrations</strong> : si l'hôte de la table
                les active, le texte des narrations et les descriptions de scène
                sont transmis à OpenAI (États-Unis) pour produire l'audio ou
                l'image.
            </li>
        </ul>
        <p>
            Selon leurs conditions d'utilisation applicables aux API, ces
            fournisseurs n'utilisent pas ces contenus pour entraîner leurs
            modèles.
        </p>

        <h2>Combien de temps</h2>
        <ul>
            <li>Votre compte et vos contenus : tant que le compte existe.</li>
            <li>
                L'audio des narrations : purgé automatiquement après sept jours.
            </li>
            <li>
                Les mesures d'usage de l'IA : des compteurs chiffrés (tokens,
                coûts), sans le texte des parties.
            </li>
            <li>
                Les sauvegardes techniques de la base : quelques jours, le temps
                de pouvoir restaurer.
            </li>
        </ul>

        <h2>Vos droits</h2>
        <p>
            Vous pouvez corriger votre nom et votre adresse depuis « Mon compte
            », et y supprimer votre compte : votre nom, votre adresse, votre
            carnet et vos parties jouées en solitaire disparaissent avec lui, et
            vos personnages sortent de l'histoire. Ce que les autres tables ont
            déjà lu de vous (messages, récits) est conservé anonymisé,
            l'histoire commune ne se troue pas, et les parties que vous
            hébergiez passent à un autre joueur. Les entrées de la Chronique du
            monde portent le nom d'un <em>personnage</em>, jamais le vôtre. Pour
            toute autre demande (accès, portabilité, opposition, y compris
            l'effacement de messages conservés), écrivez à l'adresse de contact
            ; vous pouvez aussi saisir la CNIL (cnil.fr).
        </p>
    </DocumentPublic>
</template>
