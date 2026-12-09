<script setup>
import { Head } from '@inertiajs/vue3';
import DocumentPublic from '@/Layouts/DocumentPublic.vue';

/**
 * Les conditions de vente : le contrat des abonnements et des recharges.
 * Les prix viennent de la configuration, jamais d'un texte recopié : une
 * grille qui divergerait de la boutique serait un litige assuré. Le
 * vendeur et le médiateur viennent aussi de la configuration : tant que
 * l'identité professionnelle n'est pas remplie, la page le dit, et la
 * boutique ne devrait pas vendre.
 */
defineProps({
    contact: { type: String, required: true },
    editeur: { type: Object, default: () => ({}) },
    paliers: { type: Array, default: () => [] },
    recharges: { type: Array, default: () => [] },
});
</script>

<template>
    <Head title="Conditions de vente" />

    <DocumentPublic titre="Conditions de vente">
        <p class="text-sm text-stone-500 dark:text-stone-400">
            Version du 9 décembre 2026. Elles complètent les conditions
            d'utilisation et s'appliquent aux achats faits sur le site.
        </p>

        <h2>Le vendeur</h2>
        <p v-if="editeur.nom">
            {{ editeur.nom
            }}<template v-if="editeur.statut">, {{ editeur.statut }}</template
            ><template v-if="editeur.siren">
                , SIREN {{ editeur.siren }}</template
            ><template v-if="editeur.adresse"> , {{ editeur.adresse }}</template
            >. Contact :
            <a
                :href="`mailto:${contact}`"
                class="text-laiton-600 underline underline-offset-2 dark:text-laiton-400"
                >{{ contact }}</a>. TVA non applicable, article 293 B du Code
            général des impôts : les prix affichés sont ceux que vous payez.
        </p>
        <p v-else>
            L'identité du vendeur sera publiée ici à l'ouverture de la boutique.
            Tant qu'elle n'y figure pas, rien n'est en vente.
        </p>

        <h2>Ce que vous achetez</h2>
        <p>
            Des <strong>tours de jeu</strong> : chaque tour de table mené par le
            maître du jeu en dépense un, la création d'un personnage,
            l'ouverture d'une partie et son épilogue aussi. Les tours n'ont pas
            de valeur monétaire, ne se revendent pas et ne s'échangent pas ; ils
            ne servent qu'à jouer ici.
        </p>
        <ul>
            <li v-for="palier in paliers" :key="palier.cle">
                <strong>{{ palier.nom }}</strong> : {{ palier.prix }} € par
                mois, {{ palier.tours }} tours chaque mois. L'enveloppe se
                renouvelle à la date anniversaire et ne se reporte pas d'un mois
                sur l'autre.
            </li>
            <li>
                <strong>Les recharges</strong> :
                <template v-for="(recharge, i) in recharges" :key="i"
                    >{{ recharge.prix }} € pour
                    {{ recharge.tours }} tours<template
                        v-if="i < recharges.length - 1"
                        >,
                    </template></template
                >. Les tours de recharge restent d'un mois sur l'autre et se
                dépensent après l'enveloppe du mois.
            </li>
        </ul>
        <p>
            L'abonnement se paie par carte, via Stripe ; nous ne voyons ni ne
            conservons jamais votre numéro de carte. Il se
            <strong>résilie à tout moment</strong> depuis la boutique (« gérer
            mon abonnement »), sans justification ni préavis : il court alors
            jusqu'à la fin du mois déjà payé, et ne se renouvelle pas.
        </p>

        <h2>Le droit de rétractation</h2>
        <p>
            Le service est un contenu numérique fourni immédiatement : au moment
            de payer, vous demandez expressément l'exécution immédiate et
            renoncez à votre droit de rétractation de quatorze jours (article
            L221-28 du code de la consommation). C'est la case à cocher avant
            chaque paiement. Si quelque chose se passe mal de notre côté (tours
            payés jamais crédités, service indisponible de façon prolongée),
            écrivez-nous : rembourser un client lésé ne demande pas d'article de
            loi.
        </p>

        <h2>Si le service évolue ou ferme</h2>
        <p>
            Le prix d'un abonnement ne change jamais en cours de mois payé. Si
            un tarif ou une enveloppe évolue, vous êtes prévenu par courriel au
            moins un mois avant, et vous pouvez résilier avant l'échéance. Si le
            service devait fermer, les abonnements seraient arrêtés, la période
            déjà payée remboursée au prorata, et vous auriez un délai
            raisonnable pour exporter vos données.
        </p>

        <h2>Réclamations et médiation</h2>
        <p>
            Écrivez d'abord à
            <a
                :href="`mailto:${contact}`"
                class="text-laiton-600 underline underline-offset-2 dark:text-laiton-400"
                >{{ contact }}</a
            >
            : la plupart des différends se règlent là.
            <template v-if="editeur.mediateurNom">
                À défaut d'accord, vous pouvez saisir gratuitement le médiateur
                de la consommation :
                {{ editeur.mediateurNom
                }}<template v-if="editeur.mediateurSite">
                    ({{ editeur.mediateurSite }})</template
                >.
            </template>
            <template v-else>
                À défaut d'accord, vous pourrez saisir gratuitement le médiateur
                de la consommation dont les coordonnées seront publiées ici à
                l'ouverture de la boutique.
            </template>
            La plateforme européenne de règlement en ligne des litiges reste
            accessible (ec.europa.eu/consumers/odr). Le droit français
            s'applique, sans priver un consommateur des protections de son droit
            national.
        </p>
    </DocumentPublic>
</template>
