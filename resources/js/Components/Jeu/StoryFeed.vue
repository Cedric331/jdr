<script setup>
import BoutonEcoute from '@/Components/Jeu/BoutonEcoute.vue';
import RecitDuMj from '@/Components/Jeu/RecitDuMj.vue';
import DiceRollCard from '@/Components/Jeu/DiceRollCard.vue';
import SceneImage from '@/Components/Jeu/SceneImage.vue';
import DeQuiRoule from '@/Components/Jeu/DeQuiRoule.vue';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import { useConfirmation } from '@/Composables/useConfirmation';
import { router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';

/**
 * Les récits repliés, par identifiant de message.
 *
 * Une séance de deux heures empile vingt narrations longues, et retrouver
 * ce qui vient d'arriver demande de remonter tout le reste. Replier un
 * récit lu le réduit à son titre : le fil redevient une table des
 * matières, et rien n'est perdu.
 *
 * L'état vit dans la page et pas sur le serveur : c'est un confort de
 * lecture, propre à chacun, comme la taille du texte.
 */
const replies = ref(new Set());

const basculerLeRecit = (id) => {
    const copie = new Set(replies.value);

    copie.has(id) ? copie.delete(id) : copie.add(id);
    replies.value = copie;
};

/**
 * Copier un récit.
 *
 * Un joueur tient ses notes ailleurs, veut garder une description de lieu,
 * relire un passage hors de la salle. Sélectionner à la souris dans un fil
 * qui défile et qui reçoit des messages en direct ne marche pas : la
 * sélection saute au premier message qui arrive.
 *
 * L'identifiant du dernier copié sert à montrer que ça a marché : sans
 * retour, on reclique, et on ne sait jamais si le presse-papiers a pris.
 */
const copie = ref(null);
let minuterieCopie = null;

const copier = async (id, texte) => {
    try {
        await navigator.clipboard.writeText(texte);
    } catch {
        // Presse-papiers refusé (page non sécurisée, permission) : on se
        // rabat sur le vieux chemin, qui marche partout.
        const champ = document.createElement('textarea');

        champ.value = texte;
        champ.setAttribute('readonly', '');
        champ.style.position = 'fixed';
        champ.style.opacity = '0';
        document.body.appendChild(champ);
        champ.select();

        try {
            document.execCommand('copy');
        } catch {
            // Rien n'a marché : mieux vaut ne rien promettre.
            document.body.removeChild(champ);

            return;
        }

        document.body.removeChild(champ);
    }

    copie.value = id;
    clearTimeout(minuterieCopie);
    minuterieCopie = setTimeout(() => (copie.value = null), 1600);
};

const props = defineProps({
    /**
     * Le fil complet : messages, jets de dés et illustrations déjà
     * fusionnés dans l'ordre chronologique. Chaque entrée porte son `type`.
     */
    entrees: { type: Array, default: () => [] },

    /**
     * La parole est fermee : tour valide, ou en cours de resolution.
     *
     * La policy refuse deja la correction cote serveur, mais le fil garde
     * sa copie des messages et continuait d'afficher « Corriger » apres la
     * validation. Proposer un geste qui sera refuse est pire que de ne rien
     * proposer : le joueur croit pouvoir se reprendre.
     */
    actionsVerrouillees: { type: Boolean, default: false },

    /**
     * J'ai valide, le MJ n'a pas encore commence a ecrire.
     *
     * L'attente se montre EN BAS DU FIL, sous le dernier message : c'est la
     * que le regard est reste. Un signe dans le bandeau du haut se lit comme
     * un etat de la partie, pas comme une reponse a ce qu'on vient
     * d'envoyer.
     */
    mjAttendu: { type: Boolean, default: false },
    narrationEnCours: { type: String, default: '' },
    mjEcrit: { type: Boolean, default: false },
    /** Slug de la partie, pour corriger ou retirer un message. */
    partie: { type: String, default: null },

    /**
     * Y a-t-il des tours plus anciens à charger ? Le serveur ne sert que
     * les dix derniers, et le fil demande la suite en remontant.
     */
    plusAncien: { type: Boolean, default: false },
    enChargement: { type: Boolean, default: false },

    /**
     * Charge la page de tours précédente, et rend une promesse.
     *
     * Une FONCTION et non un événement : « Intro » doit remonter jusqu'au
     * début, donc enchaîner les pages, et un événement ne dit pas quand il
     * a fini.
     */
    chargerAnciens: { type: Function, default: null },

    /**
     * La fenêtre s'arrête-t-elle AVANT le présent, et comment la
     * compléter ? Vrai seulement après un saut du sommaire.
     */
    plusRecent: { type: Boolean, default: false },
    chargerRecents: { type: Function, default: null },

    /** Et le retour direct au présent, en une requête au lieu de dix. */
    revenirAuPresent: { type: Function, default: null },

    /**
     * Le MJ a écrit PENDANT qu'on lisait le passé : la fenêtre retient la
     * suite, et ce drapeau le dit au lieu de la coller sous le mauvais tour.
     */
    recitContinue: { type: Boolean, default: false },
});

/**
 * Corriger ce qu'on vient d'écrire.
 *
 * Possible tant que le tour n'est pas validé : le MJ n'a encore rien lu,
 * donc rien de ce qui est ici n'a servi à bâtir quoi que ce soit. Une fois
 * le tour résolu, le serveur refuse, et c'est voulu.
 */
const enEdition = ref(null);
const brouillon = ref('');

const commencerLEdition = (message) => {
    enEdition.value = message.id;
    brouillon.value = message.contenu;
};

const annulerLEdition = () => {
    enEdition.value = null;
    brouillon.value = '';
};

const enregistrer = (message) => {
    const texte = brouillon.value.trim();

    if (texte === '' || texte === message.contenu) {
        annulerLEdition();

        return;
    }

    router.patch(
        route('parties.messages.update', [props.partie, message.id]),
        { contenu: texte },
        { preserveScroll: true, onSuccess: annulerLEdition },
    );
};

const confirmation = useConfirmation();

const retirer = async (message) => {
    const accorde = await confirmation.demander({
        titre: 'Retirer ce message du fil ?',
        texte:
            'Il disparaîtra pour toute la table. Ce que le maître du jeu en ' +
            'a déjà fait, lui, reste écrit.',
        action: 'Retirer',
        danger: true,
    });

    if (!accorde) return;

    router.delete(
        route('parties.messages.destroy', [props.partie, message.id]),
        { preserveScroll: true },
    );
};

/**
 * Les TOURS du fil, et où chacun commence.
 *
 * Une séance de trois heures empile vingt-neuf narrations, et rien ne
 * disait où finissait l'une et où commençait l'autre : le fil était un
 * seul bloc de texte qu'il fallait relire pour s'y retrouver.
 *
 * Le numéro voyage avec chaque entrée. On marque la première entrée de
 * chaque tour, et seulement elle : un trait par message ferait du fil une
 * grille.
 *
 * Le tout premier tour ne reçoit PAS de trait. Un séparateur ouvre une
 * section, il ne précède pas le début d'un texte, et la scène d'ouverture
 * n'a rien avant elle dont on devrait la séparer.
 */
const debutsDeTour = computed(() => {
    const debuts = {};
    let precedent = null;

    for (const entree of props.entrees) {
        const tour = entree.donnee?.tour ?? null;

        if (tour != null && tour !== precedent) {
            // Tous les tours reçoivent leur ANCRE, le premier compris :
            // c'est elle que le rattrapage de position retrouve après un
            // ajout en tête. Seul le FILET lui est refusé : un séparateur
            // ouvre une section, il ne précède pas le début d'un texte.
            debuts[entree.cle] = { tour, premier: precedent === null };
            precedent = tour;
        }
    }

    return debuts;
});

const fil = ref(null);

/**
 * L'entrée brièvement SURLIGNÉE après un saut : sans elle, remplacer la
 * fenêtre dépose le lecteur dans une page neuve sans lui dire où il est.
 */
const cleSurlignee = ref(null);

/**
 * Aller au tour demandé, une fois la fenêtre en place.
 *
 * Appelée par la salle APRÈS le remplacement du fil : le composant ne sait
 * pas qu'un saut a eu lieu, c'est l'appelant qui le sait. Le défilement se
 * calcule sur le conteneur (`scrollTo`), jamais par `scrollIntoView`, qui
 * choisit lui-même quel ancêtre déplacer.
 */
const MARGE_ANCRE = 24;

const allerAuTour = async (numero) => {
    await nextTick();

    const element = fil.value;
    const entree = props.entrees.find((e) => e.donnee?.tour === numero);
    const ancrage = entree
        ? element?.querySelector(`[data-tour-ancre="${entree.cle}"]`)
        : null;

    if (!element || !ancrage) return;

    const haut =
        ancrage.getBoundingClientRect().top -
        element.getBoundingClientRect().top +
        element.scrollTop;

    element.scrollTop = Math.max(0, haut - MARGE_ANCRE);

    cleSurlignee.value = entree.cle;
    setTimeout(() => {
        if (cleSurlignee.value === entree.cle) cleSurlignee.value = null;
    }, 2000);
};

/** Et redescendre tout en bas, pour le retour au présent. */
const descendreEnBas = async () => {
    await nextTick();

    const element = fil.value;

    if (element) element.scrollTop = element.scrollHeight;
};

defineExpose({ allerAuTour, descendreEnBas });

/**
 * CHARGER LES TOURS PRÉCÉDENTS, en remontant.
 *
 * Le fil ne reçoit que les dix derniers tours : trois heures de récit
 * arrivaient pour qu'on en lise le dernier quart, et la charge ne faisait
 * que grossir de séance en séance.
 *
 * Le seuil est généreux : on demande AVANT d'atteindre le haut, pour que
 * la suite soit là quand le regard y arrive. Demander une fois le bord
 * touché donne un à-coup à chaque remontée.
 */
const SEUIL_HAUT = 400;

const auHaut = () => {
    const element = fil.value;

    if (!element || props.enChargement) return;

    if (props.plusAncien && element.scrollTop < SEUIL_HAUT) {
        props.chargerAnciens?.();

        return;
    }

    // Et dans l'autre sens, après un saut du sommaire : la fenêtre
    // s'arrête alors au tour visé, et sans ce second guetteur le lecteur
    // butait sur un bas de page qui n'était pas la fin de la partie.
    if (!props.plusRecent) return;

    const reste =
        element.scrollHeight - element.scrollTop - element.clientHeight;

    if (reste < SEUIL_HAUT) props.chargerRecents?.();
};

/**
 * Après un ajout en tête, on RECULE d'autant.
 *
 * Préfixer des entrées pousse tout le reste vers le bas : sans cette
 * correction, le lecteur se retrouve propulsé en arrière au milieu d'une
 * phrase, et il remonte à nouveau, ce qui recharge encore.
 */
watch(
    // La CLÉ d'avant autant que la longueur : au moment où ce guetteur
    // s'exécute, le rendu n'a pas encore eu lieu, donc le repère qu'on
    // cherche dans le DOM est celui de l'ancienne liste. Viser la
    // nouvelle première entrée ne trouve rien, et la correction ne part
    // jamais.
    () => [props.entrees.length, props.entrees[0]?.cle],
    async ([apres], [avant, cleAncienne]) => {
        const element = fil.value;

        if (!element || apres <= avant) return;

        // Seules les entrées ajoutées EN TÊTE déplacent le contenu. On le
        // reconnaît à la hauteur qui a grandi pendant qu'on était près du
        // haut, cas où `auBas` ne fait rien de toute façon.
        if (element.scrollTop > SEUIL_HAUT) return;

        // On garde un ÉLÉMENT fixe, et non la hauteur totale. Mesuré sur
        // un rendu réel : corriger par la différence de `scrollHeight`
        // laissait 48 pixels de dérive, parce que la hauteur change aussi
        // pour des raisons qui ne sont pas « du contenu ajouté au-dessus ».
        // Le bouton « charger les tours précédents » disparaît quand il
        // n'y a plus rien à charger, et l'entrée qui ouvrait le fil gagne
        // son filet de séparation en cessant d'être la première. Deux
        // mouvements que le total additionne et que l'œil ne pardonne pas.
        //
        // La première entrée du fil ouvre toujours un tour, donc elle
        // porte toujours son ancre : c'est elle qu'on tient.
        const repere = cleAncienne
            ? element.querySelector(`[data-tour-ancre="${cleAncienne}"]`)
            : null;

        if (!repere) return;

        const avantHaut = repere.getBoundingClientRect().top;

        await nextTick();

        element.scrollTop += repere.getBoundingClientRect().top - avantHaut;
    },
);

/**
 * On suit le fil, mais seulement si le lecteur y est déjà.
 *
 * Quelqu'un qui remonte pour relire une scène ne doit pas être ramené en
 * bas à chaque message : c'est la façon la plus sûre de rendre un fil
 * illisible à plusieurs.
 */
const auBas = async () => {
    const element = fil.value;
    if (!element) return;

    const proche =
        element.scrollHeight - element.scrollTop - element.clientHeight < 160;

    await nextTick();

    if (proche) {
        element.scrollTo({ top: element.scrollHeight, behavior: 'smooth' });
    }
};

watch(() => props.entrees.length, auBas);
watch(() => props.narrationEnCours, auBas);

/**
 * Au chargement, on arrive EN BAS.
 *
 * Le fil s'ouvrait en haut, sur l'ouverture de la scène, et il fallait
 * faire défiler deux heures de partie pour retrouver le tour en cours.
 * Recharger la page au milieu d'une séance est pourtant le geste le plus
 * courant quand quelque chose coince.
 *
 * Saut sec et non `smooth` : animer la descente de vingt narrations ne
 * montre rien d'utile, et laisse le fil défiler sous les yeux pendant une
 * seconde.
 */
onMounted(async () => {
    await nextTick();

    const element = fil.value;

    if (element) element.scrollTop = element.scrollHeight;
});

const heure = (iso) =>
    new Date(iso).toLocaleTimeString('fr-FR', {
        hour: '2-digit',
        minute: '2-digit',
    });

const estMj = (m) => m.auteurType === 'mj';
const estSysteme = (m) => m.auteurType === 'systeme';
</script>

<template>
    <div
        ref="fil"
        class="defilement-discret relative flex-1 overflow-y-auto px-4 py-8 sm:px-6"
        role="log"
        aria-live="polite"
        @scroll.passive="auHaut"
    >
        <div class="largeur-lecture mx-auto w-full space-y-6">
            <!-- Ce qui précède, et comment y accéder. Le bouton existe
                 même si le chargement se déclenche tout seul en
                 remontant : un défilement qui charge sans rien annoncer
                 laisse croire que l'histoire commence là. -->
            <div v-if="plusAncien" class="pb-2 text-center">
                <button
                    type="button"
                    class="mention rounded px-3 py-1.5 text-stone-400 transition hover:bg-parchemin-100 hover:text-stone-800 disabled:opacity-50 dark:text-stone-500 dark:hover:bg-encre-700 dark:hover:text-stone-200"
                    :disabled="enChargement"
                    @click="chargerAnciens?.()"
                >
                    {{
                        enChargement
                            ? 'Chargement…'
                            : 'Charger les tours précédents'
                    }}
                </button>
            </div>

            <p
                v-if="entrees.length === 0 && !mjEcrit"
                class="py-16 text-center text-sm text-stone-500 dark:text-stone-400"
            >
                Le fil est encore vide. Il se remplira dès que le MJ aura ouvert
                la scène.
            </p>

            <template v-for="entree in entrees" :key="entree.cle">
                <!-- LA SÉPARATION DE TOUR.

                     Un filet et un numéro, posés sur la PREMIÈRE entrée
                     d'un tour et sur elle seule : un trait par message
                     ferait du fil une grille. Le premier tour n'en reçoit
                     pas, un séparateur ouvre une section et ne précède pas
                     le début d'un texte.

                     L'ancre vit ici : c'est elle que vise la table des
                     tours, et elle tombe donc juste au-dessus du récit
                     qu'on vient chercher. -->
                <div
                    v-if="debutsDeTour[entree.cle]"
                    :data-tour-ancre="entree.cle"
                    class="scroll-mt-6 rounded transition-colors duration-1000"
                    :class="[
                        debutsDeTour[entree.cle].premier
                            ? ''
                            : 'flex items-center gap-3 pt-2',
                        cleSurlignee === entree.cle
                            ? 'bg-laiton-400/20 duration-0'
                            : '',
                    ]"
                >
                    <!-- Le fleuron entre les tours : un filet de laiton et
                         une marque, le seuil d'un chapitre plutôt qu'une
                         ligne grise. -->
                    <template v-if="!debutsDeTour[entree.cle].premier">
                        <span
                            class="h-px flex-1 bg-gradient-to-r from-transparent to-laiton-500/40"
                            aria-hidden="true"
                        ></span>
                        <span
                            class="mention flex shrink-0 items-center gap-1.5"
                        >
                            <svg
                                viewBox="0 0 24 24"
                                class="h-3 w-3 fill-laiton-500/70"
                                aria-hidden="true"
                            >
                                <path
                                    d="M12 2l2.2 5.2L19 9l-4 3.3L16.2 18 12 15l-4.2 3L9 12.3 5 9l4.8-1.8z"
                                />
                            </svg>
                            Tour {{ debutsDeTour[entree.cle].tour }}
                        </span>
                        <span
                            class="h-px flex-1 bg-gradient-to-l from-transparent to-laiton-500/40"
                            aria-hidden="true"
                        ></span>
                    </template>
                </div>

                <!-- Un jet de dés, avec son détail : les règles l'exigent. -->
                <DiceRollCard
                    v-if="entree.type === 'jet'"
                    :jet="entree.donnee"
                />

                <SceneImage
                    v-else-if="entree.type === 'image'"
                    :image="entree.donnee"
                />

                <!-- Message de service : discret, il n'est pas du récit. -->
                <p
                    v-else-if="estSysteme(entree.donnee)"
                    class="text-center text-xs italic text-stone-500 dark:text-stone-400"
                >
                    {{ entree.donnee.contenu }}
                </p>

                <article
                    v-else
                    class="group animate-apparait"
                    :class="{
                        'rounded-md border-l-[3px] border-amber-600/80 bg-amber-50/80 py-3 pl-4 pr-3 text-stone-800 dark:border-amber-600/70 dark:bg-amber-950/30 dark:text-stone-200':
                            entree.donnee.canal === 'prive_mj',
                    }"
                >
                    <header class="flex flex-wrap items-baseline gap-x-2">
                        <!-- La narration du MJ n'est pas signée : c'est le
                             récit lui-même, pas quelqu'un qui parle. -->
                        <span
                            v-if="!estMj(entree.donnee)"
                            class="text-sm font-medium text-stone-800 dark:text-stone-200"
                        >
                            {{
                                entree.donnee.personnage ?? entree.donnee.auteur
                            }}
                        </span>

                        <span
                            v-if="entree.donnee.canal === 'prive_mj'"
                            class="rounded bg-amber-200/70 px-1.5 py-0.5 text-[11px] font-medium text-amber-900 dark:bg-amber-900/50 dark:text-amber-100"
                        >
                            {{
                                entree.donnee.horsFiction
                                    ? 'Question de règle'
                                    : 'Privé au MJ'
                            }}
                        </span>

                        <time
                            class="ml-auto text-xs text-stone-400 opacity-0 transition group-hover:opacity-100 dark:text-stone-500"
                            :datetime="entree.donnee.date"
                        >
                            {{ heure(entree.donnee.date) }}
                        </time>
                    </header>

                    <!-- Deux régimes de lecture : le récit du MJ, posé et
                         en serif, et les actions des joueurs, plus compactes,
                         qui s'y intercalent. -->
                    <template v-if="estMj(entree.donnee)">
                        <!-- La lettrine n'orne que l'OUVERTURE, le seul
                             récit hors tour : sur chaque narration, elle
                             deviendrait un tic. -->
                        <RecitDuMj
                            v-if="!replies.has(entree.donnee.id)"
                            :texte="entree.donnee.contenu"
                            :segments="entree.donnee.segments"
                            :lettrine="(entree.donnee.tour ?? null) === null"
                        />
                        <!-- Replié, le récit garde sa première ligne : sans
                             elle, le fil deviendrait une suite de boutons
                             identiques et on ne saurait plus lequel ouvrir. -->
                        <p
                            v-else
                            class="texte-recit mt-1 cursor-pointer truncate italic text-stone-400 dark:text-stone-500"
                            @click="basculerLeRecit(entree.donnee.id)"
                        >
                            {{ entree.donnee.contenu }}
                        </p>

                        <!-- Un récit de jeu de rôle, ça se lit longtemps.
                             Pouvoir l'écouter n'est pas un agrément : c'est
                             ce qui permet de suivre une partie en gardant
                             les yeux ailleurs.

                             Mais JAMAIS sur une réponse privée, et c'est le
                             fond du sujet : une voix de synthèse PARLE. Deux
                             joueurs dans la même pièce, ou un salon vocal
                             avec l'audio partagé, et le secret que la base,
                             le canal Reverb et le prompt protègent se perd
                             par le haut-parleur. Une réponse privée se lit,
                             elle ne s'écoute pas. -->
                        <!-- LA BARRE D'ACTIONS DU RÉCIT.

                             Les trois gestes au même endroit, sous le
                             texte qu'ils concernent. « Copier » et
                             « Replier » vivaient dans l'en-tête, à
                             l'opposé de « Écouter » : trois actions sur un
                             même récit, à deux endroits de l'écran. -->
                        <div
                            class="mt-2.5 flex flex-wrap items-center gap-x-2.5 gap-y-1"
                        >
                            <BoutonEcoute
                                v-if="entree.donnee.canal !== 'prive_mj'"
                                :texte="entree.donnee.contenu"
                                :cle="entree.cle"
                            />

                            <!-- Le losange de la maison en séparateur : il
                                 sépare sans découper, et disparaît quand il
                                 n'y a rien à séparer. -->
                            <span
                                v-if="entree.donnee.canal !== 'prive_mj'"
                                class="separateur-de-gestes select-none"
                                aria-hidden="true"
                            ></span>

                            <button
                                type="button"
                                class="action-du-recit"
                                :class="
                                    copie === entree.donnee.id
                                        ? 'text-lierre-600 dark:text-lierre-400'
                                        : ''
                                "
                                :title="
                                    copie === entree.donnee.id
                                        ? 'Récit copié'
                                        : 'Copier ce récit'
                                "
                                @click="
                                    copier(
                                        entree.donnee.id,
                                        entree.donnee.contenu,
                                    )
                                "
                            >
                                <!-- Copié : la coche remplace les feuillets,
                                     le geste a répondu. -->
                                <svg
                                    v-if="copie === entree.donnee.id"
                                    class="h-3.5 w-3.5"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <path d="m5 12 5 5 9-10" />
                                </svg>
                                <svg
                                    v-else
                                    class="h-3.5 w-3.5"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.6"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <rect
                                        x="9"
                                        y="9"
                                        width="11"
                                        height="12"
                                        rx="1.5"
                                    />
                                    <path
                                        d="M5 15H4.5A1.5 1.5 0 0 1 3 13.5v-9A1.5 1.5 0 0 1 4.5 3h8A1.5 1.5 0 0 1 14 4.5V5"
                                    />
                                </svg>
                                {{
                                    copie === entree.donnee.id
                                        ? 'Copié'
                                        : 'Copier'
                                }}
                            </button>

                            <span
                                class="separateur-de-gestes select-none"
                                aria-hidden="true"
                            ></span>

                            <button
                                type="button"
                                class="action-du-recit"
                                :aria-expanded="!replies.has(entree.donnee.id)"
                                :title="
                                    replies.has(entree.donnee.id)
                                        ? 'Déplier ce récit'
                                        : 'Replier ce récit'
                                "
                                @click="basculerLeRecit(entree.donnee.id)"
                            >
                                <!-- Le chevron pointe là où le texte ira :
                                     vers le haut pour se replier, vers le
                                     bas pour se redéployer. -->
                                <svg
                                    class="h-3.5 w-3.5"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.8"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    aria-hidden="true"
                                >
                                    <path
                                        v-if="replies.has(entree.donnee.id)"
                                        d="m6 9 6 6 6-6"
                                    />
                                    <path v-else d="m6 15 6-6 6 6" />
                                </svg>
                                {{
                                    replies.has(entree.donnee.id)
                                        ? 'Déplier'
                                        : 'Replier'
                                }}
                            </button>
                        </div>
                    </template>
                    <template v-else>
                        <div v-if="enEdition === entree.donnee.id" class="mt-1">
                            <textarea
                                v-model="brouillon"
                                rows="3"
                                class="texte-action block w-full rounded-md border-parchemin-200 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
                                @keydown.escape="annulerLEdition"
                                @keydown.enter.exact.prevent="
                                    enregistrer(entree.donnee)
                                "
                            ></textarea>
                            <div class="mt-1 flex gap-2">
                                <button
                                    type="button"
                                    class="rounded bg-stone-800 px-2 py-1 text-xs text-white transition hover:bg-stone-700 dark:bg-parchemin-100 dark:text-encre-900 dark:hover:bg-parchemin-50"
                                    @click="enregistrer(entree.donnee)"
                                >
                                    Enregistrer
                                </button>
                                <button
                                    type="button"
                                    class="rounded px-2 py-1 text-xs text-stone-500 transition hover:bg-parchemin-100 dark:text-stone-400 dark:hover:bg-encre-700"
                                    @click="annulerLEdition"
                                >
                                    Annuler
                                </button>
                            </div>
                        </div>

                        <!-- Le filet de laiton : la voix d'un joueur se
                             reconnaît à son bord avant de se lire, comme
                             dans un manuscrit annoté en marge. -->
                        <p
                            v-else
                            class="texte-action mt-0.5 whitespace-pre-wrap border-l-2 border-laiton-500/50 pl-3 text-stone-600 dark:border-laiton-400/40 dark:text-stone-400"
                        >
                            {{ entree.donnee.contenu }}
                        </p>

                        <!-- Se corriger, tant que le tour n'est pas validé.
                             Le retrait est plus étroit (`retirable`) : le
                             privé au MJ seulement, que personne n'a encore
                             lu. Un public est déjà parti à toute la table. -->
                        <div
                            v-if="
                                (entree.donnee.modifiable ||
                                    entree.donnee.retirable) &&
                                partie &&
                                !actionsVerrouillees
                            "
                            class="mt-1 flex gap-2 opacity-0 transition focus-within:opacity-100 group-hover:opacity-100"
                        >
                            <button
                                v-if="entree.donnee.modifiable"
                                type="button"
                                class="rounded px-1.5 py-0.5 text-xs text-stone-400 transition hover:bg-parchemin-100 hover:text-stone-700 dark:text-stone-500 dark:hover:bg-encre-700 dark:hover:text-stone-300"
                                @click="commencerLEdition(entree.donnee)"
                            >
                                Corriger
                            </button>
                            <button
                                v-if="entree.donnee.retirable"
                                type="button"
                                class="rounded px-1.5 py-0.5 text-xs text-stone-400 transition hover:bg-cire-100 hover:text-cire-700 dark:text-stone-500 dark:hover:bg-cire-700/40 dark:hover:text-cire-300"
                                @click="retirer(entree.donnee)"
                            >
                                Retirer
                            </button>
                        </div>
                    </template>
                </article>
            </template>

            <!-- Narration diffusée au fil de l'écriture.

                 Seul le curseur clignote : faire pulser le paragraphe entier
                 rendait illisible le texte qu'on est en train de lire. -->
            <!-- Le MJ n'a pas encore ecrit un mot : on ne montre pas un
                 paragraphe vide, seulement le signe que ca travaille. -->
            <p
                v-if="mjAttendu && !mjEcrit"
                class="flex animate-apparait items-center gap-2 py-2 text-sm text-stone-500 dark:text-stone-500"
                aria-live="polite"
            >
                <DeQuiRoule class="h-5 w-5" />
                <span class="italic">Le maître du jeu réfléchit…</span>
            </p>

            <article v-if="mjEcrit">
                <RecitDuMj :texte="narrationEnCours">
                    <span
                        class="ml-0.5 inline-block h-[1.1em] w-[2px] translate-y-[0.15em] animate-pulse-slow bg-amber-700 align-middle"
                        aria-hidden="true"
                    ></span>
                </RecitDuMj>
                <p
                    class="mt-2 text-xs italic text-stone-400 dark:text-stone-500"
                >
                    Le maître du jeu écrit…
                </p>
            </article>

            <!-- La suite, après un saut du sommaire. Même raison que le
                 bouton du haut : un défilement qui charge sans rien
                 annoncer laisse croire que l'histoire s'arrête là, et
                 c'est exactement ce qui se passait.

                 « Revenir au présent » l'accompagne, parce que descendre
                 page par page depuis le tour 12 d'une partie qui en
                 compte cent ferait neuf allers-retours pour rejoindre la
                 fenêtre par défaut. -->
            <div
                v-if="plusRecent"
                class="flex flex-wrap items-center justify-center gap-2 pt-2"
            >
                <button
                    type="button"
                    class="mention rounded px-3 py-1.5 text-stone-400 transition hover:bg-parchemin-100 hover:text-stone-800 disabled:opacity-50 dark:text-stone-500 dark:hover:bg-encre-700 dark:hover:text-stone-200"
                    :disabled="enChargement"
                    @click="chargerRecents?.()"
                >
                    {{
                        enChargement
                            ? 'Chargement…'
                            : 'Charger les tours suivants'
                    }}
                </button>

                <button
                    type="button"
                    class="mention rounded border border-laiton-300/70 px-3 py-1.5 text-laiton-600 transition hover:bg-parchemin-100 hover:text-laiton-500 disabled:opacity-50 dark:border-laiton-700/70 dark:text-laiton-400 dark:hover:bg-encre-700 dark:hover:text-laiton-300"
                    title="Rejoindre le tour en cours"
                    :disabled="enChargement"
                    @click="revenirAuPresent?.()"
                >
                    ↓ Revenir au présent
                </button>

                <p
                    v-if="recitContinue"
                    class="w-full text-center text-xs italic text-laiton-600 dark:text-laiton-400"
                    aria-live="polite"
                >
                    Le récit a continué pendant votre lecture.
                </p>
            </div>
        </div>

        <ModaleDeConfirmation
            :ouverte="confirmation.ouverte.value"
            v-bind="confirmation.options.value"
            @repondre="confirmation.repondre"
        />
    </div>
</template>
