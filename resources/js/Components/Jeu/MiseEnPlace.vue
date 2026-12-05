<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import IndicateurAttente from '@/Components/Jeu/IndicateurAttente.vue';

/**
 * La salle, avant que l'histoire commence.
 *
 * Une partie naît en brouillon, sans scène ni tour : les joueurs créent
 * d'abord leurs personnages. Jusqu'ici la salle affichait quand même le fil
 * de l'aventure, vide, et le composeur de tour complet, avec « Envoyer »,
 * « Valider mon tour » et les trois canaux. Rien de tout cela n'avait de
 * sens : il n'y a pas de tour à valider, pas de MJ qui écoute, et pas même
 * de personnage pour agir. Un nouveau venu se retrouvait devant une
 * interface qui lui proposait des gestes sans effet.
 *
 * Cet écran répond aux trois seules questions de ce moment : où en suis-je,
 * où en sont les autres, et que se passe-t-il ensuite.
 */
const props = defineProps({
    partie: { type: Object, required: true },
    joueurs: { type: Array, default: () => [] },
    maFiche: { type: Object, default: null },

    /** Identifiants des joueurs connectés, pour les pastilles. */
    enLigne: { type: Array, default: () => [] },
});

const lancementEnCours = ref(false);
const lienInvitation = ref(null);
const copie = ref(false);

/**
 * Qui attend encore son personnage.
 *
 * Le serveur rend des NOMS de joueurs : on les compare à la liste de la
 * table pour savoir, pour chacun, s'il est prêt. Le recalculer ici évite
 * une deuxième source de vérité.
 */
const sansFiche = computed(() => new Set(props.partie.sansFiche ?? []));

const table = computed(() =>
    props.joueurs.map((joueur) => ({
        ...joueur,
        pret: !sansFiche.value.has(joueur.nom),
        connecte: props.enLigne.includes(joueur.id),
    })),
);

const prets = computed(() => table.value.filter((j) => j.pret).length);

/** Mon propre état, qui décide du seul geste qu'on me propose. */
const monEtat = computed(() => {
    if (props.maFiche) return 'pret';
    if (props.partie.ficheARepartir) return 'a_repartir';

    return props.partie.ficheEnAttente ? 'en_cours' : 'aucun';
});

const lancer = () =>
    router.post(
        route('parties.lancer', props.partie.slug),
        {},
        {
            preserveScroll: true,
            onStart: () => (lancementEnCours.value = true),
            onFinish: () => (lancementEnCours.value = false),
        },
    );

const inviter = () =>
    router.post(
        route('parties.invitations.store', props.partie.slug),
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => {
                lienInvitation.value =
                    page.props.flash?.invitation?.lien ?? null;
            },
        },
    );

const copier = async () => {
    await navigator.clipboard.writeText(lienInvitation.value);
    copie.value = true;
    setTimeout(() => (copie.value = false), 2000);
};
</script>

<template>
    <div class="defilement-discret flex-1 overflow-y-auto px-4 py-8 sm:px-6">
        <div class="largeur-lecture mx-auto">
            <p
                class="police-panneau text-xs font-semibold uppercase tracking-[0.14em] text-stone-400 dark:text-stone-500"
            >
                Mise en place
            </p>

            <h1
                class="mt-2 font-serif text-2xl text-stone-900 dark:text-stone-100"
            >
                {{ partie.titre }}
            </h1>

            <!-- Pas d'extrait du `world_prompt` ici : il porte aussi la
                 Chronique recopiee a la creation, qui est du texte pour le
                 MJ et non pour la table. -->
            <p class="texte-fiche mt-3 text-stone-500 dark:text-stone-400">
                L'aventure n'a pas encore commencé. Chacun prépare son
                personnage ; le maître du jeu écrira la première scène quand la
                table sera au complet.
            </p>

            <!-- Mon personnage. C'est le seul geste qu'on attend de moi,
                 donc il passe avant tout le reste. -->
            <section
                class="mt-8 rounded-lg border border-parchemin-200 bg-parchemin-50 p-5 dark:border-encre-700 dark:bg-encre-800"
            >
                <h2
                    class="font-serif text-base text-stone-900 dark:text-stone-100"
                >
                    Votre personnage
                </h2>

                <template v-if="monEtat === 'pret'">
                    <p
                        class="texte-fiche mt-1 text-stone-600 dark:text-stone-400"
                    >
                        <strong class="text-stone-800 dark:text-stone-200">{{
                            maFiche.name
                        }}</strong>
                        est prêt. Sa fiche est dans le panneau de droite.
                    </p>
                    <a
                        :href="partie.lienPersonnage"
                        class="mt-3 inline-block rounded-md border border-parchemin-200 px-3 py-1.5 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                    >
                        Relire sa fiche
                    </a>
                </template>

                <template v-else-if="monEtat === 'a_repartir'">
                    <p
                        class="texte-fiche mt-1 text-stone-600 dark:text-stone-400"
                    >
                        Vos dés sont tirés : il reste à placer vos points, ou à
                        les confier au maître du jeu.
                    </p>
                    <a
                        :href="partie.lienPersonnage"
                        class="mt-3 inline-block rounded-md bg-stone-800 px-4 py-2 text-sm font-semibold text-white transition hover:bg-stone-700 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
                    >
                        Placer mes points
                    </a>
                </template>

                <template v-else-if="monEtat === 'en_cours'">
                    <IndicateurAttente
                        class="mt-3"
                        titre="Le maître du jeu prépare votre fiche"
                        detail="Les dés sont déjà lancés, ils ne changeront plus. Il répartit les valeurs et choisit votre équipement."
                    />
                </template>

                <template v-else>
                    <p
                        class="texte-fiche mt-1 text-stone-600 dark:text-stone-400"
                    >
                        Sept questions, puis le maître du jeu en fait une fiche
                        complète. Les dés sont lancés une seule fois et ne se
                        relancent jamais.
                    </p>
                    <a
                        :href="partie.lienPersonnage"
                        class="mt-3 inline-block rounded-md bg-stone-800 px-4 py-2 text-sm font-semibold text-white transition hover:bg-stone-700 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
                    >
                        Créer mon personnage
                    </a>
                </template>
            </section>

            <!-- La table. Savoir qui manque évite de demander. -->
            <section class="mt-6">
                <h2
                    class="font-serif text-base text-stone-900 dark:text-stone-100"
                >
                    À la table
                    <span class="text-stone-400 dark:text-stone-500">
                        {{ prets }} / {{ table.length }}
                    </span>
                </h2>

                <ul
                    class="mt-2 divide-y divide-parchemin-200 dark:divide-encre-700"
                >
                    <li
                        v-for="joueur in table"
                        :key="joueur.id"
                        class="flex items-center gap-2.5 py-2"
                    >
                        <span
                            class="h-2 w-2 shrink-0 rounded-full"
                            :class="
                                joueur.connecte
                                    ? 'bg-emerald-500'
                                    : 'bg-stone-300 dark:bg-encre-700'
                            "
                            :title="joueur.connecte ? 'En ligne' : 'Hors ligne'"
                        ></span>

                        <span
                            class="texte-fiche text-stone-800 dark:text-stone-200"
                        >
                            {{ joueur.nom }}
                        </span>

                        <span
                            v-if="joueur.role === 'hote'"
                            class="texte-fiche text-stone-400 dark:text-stone-500"
                        >
                            hôte
                        </span>

                        <span
                            class="texte-fiche ml-auto"
                            :class="
                                joueur.pret
                                    ? 'text-emerald-700 dark:text-emerald-400'
                                    : 'text-stone-400 dark:text-stone-500'
                            "
                        >
                            {{ joueur.pret ? 'personnage prêt' : 'en attente' }}
                        </span>
                    </li>
                </ul>
            </section>

            <!-- L'hôte, et lui seul, ouvre la porte puis la referme. -->
            <section
                v-if="partie.estHote"
                class="mt-6 rounded-lg border border-parchemin-200 p-5 dark:border-encre-700"
            >
                <h2
                    class="font-serif text-base text-stone-900 dark:text-stone-100"
                >
                    Vous recevez
                </h2>

                <p class="texte-fiche mt-1 text-stone-600 dark:text-stone-400">
                    Invitez qui vous voulez tant que la partie n'a pas commencé.
                    Lancer la partie écrit la scène d'ouverture et
                    <strong
                        class="font-medium text-stone-800 dark:text-stone-200"
                        >ferme la table</strong
                    >
                    : plus aucune invitation ensuite, et les liens déjà envoyés
                    cessent de fonctionner.
                </p>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        class="rounded-md border border-parchemin-200 px-3 py-1.5 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                        @click="inviter"
                    >
                        Créer un lien d'invitation
                    </button>

                    <button
                        v-if="partie.peutLancer && !partie.ouvertureEnCours"
                        type="button"
                        class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-600 disabled:opacity-50"
                        :disabled="lancementEnCours"
                        @click="lancer"
                    >
                        {{ lancementEnCours ? 'Envoi…' : 'Lancer la partie' }}
                    </button>

                    <p
                        v-else-if="!partie.ouvertureEnCours"
                        class="texte-fiche text-stone-500 dark:text-stone-400"
                    >
                        En attente d'un personnage :
                        {{ partie.sansFiche.join(', ') }}.
                    </p>
                </div>

                <div
                    v-if="lienInvitation"
                    class="mt-3 flex flex-wrap items-center gap-2"
                >
                    <code
                        class="flex-1 truncate rounded bg-parchemin-50 px-2 py-1 text-xs text-stone-700 dark:bg-encre-900 dark:text-stone-300"
                    >
                        {{ lienInvitation }}
                    </code>
                    <button
                        type="button"
                        class="rounded bg-amber-600 px-2.5 py-1 text-xs text-white transition hover:bg-amber-500"
                        @click="copier"
                    >
                        {{ copie ? 'Copié' : 'Copier' }}
                    </button>
                </div>

                <!-- Ce que le MJ est en train de faire, ou ce qui l'en a
                     empêché. Posé sous le bouton : c'est là que l'hôte
                     regarde après avoir cliqué. -->
                <IndicateurAttente
                    v-if="partie.ouvertureEnCours || partie.ouvertureErreur"
                    class="mt-4"
                    titre="Le maître du jeu prépare la scène d'ouverture"
                    detail="Il pose le lieu, les personnages présents et l'accroche, puis ouvre le premier tour. Comptez une poignée de secondes."
                    :erreur="partie.ouvertureErreur"
                />
            </section>

            <!-- Ce qui se passera ensuite. Le tour de table ne se devine
                 pas, et l'expliquer maintenant évite de le découvrir
                 devant un écran immobile. -->
            <section
                class="mt-8 border-t border-parchemin-200 pt-5 dark:border-encre-700"
            >
                <h2
                    class="police-panneau text-xs font-semibold uppercase tracking-[0.14em] text-stone-400 dark:text-stone-500"
                >
                    Ensuite
                </h2>

                <ol
                    class="texte-fiche mt-2 space-y-1.5 text-stone-600 dark:text-stone-400"
                >
                    <li>
                        Le maître du jeu écrit la scène d'ouverture et ouvre le
                        premier tour.
                    </li>
                    <li>
                        Chacun décrit ce que fait son personnage, puis valide
                        son tour.
                    </li>
                    <li>
                        Le maître du jeu répond une seule fois, pour toute la
                        table, en tenant compte de toutes les actions.
                    </li>
                </ol>
            </section>
        </div>
    </div>
</template>
