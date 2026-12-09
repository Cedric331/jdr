<script setup>
import { computed, onMounted, onUnmounted, provide, ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import BasculeTheme from '@/Components/BasculeTheme.vue';
import PremierePartie from '@/Components/Jeu/PremierePartie.vue';
import ReglagesPartie from '@/Components/Jeu/ReglagesPartie.vue';
import ReglagesVoix from '@/Components/Jeu/ReglagesVoix.vue';
import JournalPanel from '@/Components/Jeu/JournalPanel.vue';
import AvisAmbiance from '@/Components/Jeu/AvisAmbiance.vue';
import AvisJournal from '@/Components/Jeu/AvisJournal.vue';
import BlocNotes from '@/Components/Jeu/BlocNotes.vue';
import BandeauRecap from '@/Components/Jeu/BandeauRecap.vue';
import MessageriePrivee from '@/Components/Jeu/MessageriePrivee.vue';
import PlanDeCombat from '@/Components/Jeu/PlanDeCombat.vue';
import ColonneDeCombat from '@/Components/Jeu/ColonneDeCombat.vue';
import PoigneeDeRepli from '@/Components/Jeu/PoigneeDeRepli.vue';
import EtatDeLaTable from '@/Components/Jeu/EtatDeLaTable.vue';
import FinDePartie from '@/Components/Jeu/FinDePartie.vue';
import MiseEnPlace from '@/Components/Jeu/MiseEnPlace.vue';
import ModaleDeConfirmation from '@/Components/ModaleDeConfirmation.vue';
import { useConfirmation } from '@/Composables/useConfirmation';
import PoigneeDeColonne from '@/Components/Jeu/PoigneeDeColonne.vue';
import ReglagesAffichage from '@/Components/Jeu/ReglagesAffichage.vue';
import CarteDuMonde from '@/Components/Jeu/CarteDuMonde.vue';
import CarteEnPanneau from '@/Components/Jeu/CarteEnPanneau.vue';
import LecteurDAmbiance from '@/Components/Jeu/LecteurDAmbiance.vue';
import SommaireDeLaPartie from '@/Components/Jeu/SommaireDeLaPartie.vue';
import StoryFeed from '@/Components/Jeu/StoryFeed.vue';
import TurnBanner from '@/Components/Jeu/TurnBanner.vue';
import TurnComposer from '@/Components/Jeu/TurnComposer.vue';
import { ficheDuSysteme } from '@/Systemes/registre';
import { usePartieStore } from '@/Stores/partie';
import { useAlertesDeTour } from '@/Composables/useAlertesDeTour';
import { useLectureVocale } from '@/Composables/useLectureVocale';
import {
    COMBAT_DEFAUT,
    COMBAT_MAX,
    COMBAT_MIN,
    PANNEAU_DEFAUT,
    PANNEAU_MAX,
    PANNEAU_MIN,
    useConfortDeLecture,
} from '@/Composables/useConfortDeLecture';

const props = defineProps({
    partie: Object,
    tour: Object,
    joueurs: Array,
    messages: Array,
    maFiche: Object,
    journal: { type: Array, default: () => [] },
    notes: { type: String, default: '' },
    glossaire: { type: Object, default: () => ({}) },
    notices: { type: Object, default: () => ({}) },
    prochainPalierXp: { type: Number, default: null },
    jets: { type: Array, default: () => [] },

    /**
     * La fenêtre du fil : jusqu'où le serveur a servi, et s'il reste
     * quelque chose au-dessus. Le fil ne charge que les dix derniers
     * tours, et demande les précédents quand on remonte.
     */
    filPremierTour: { type: Number, default: null },
    filPlusAncien: { type: Boolean, default: false },

    /**
     * Le sommaire de toute la partie : des numéros de tour par scène, pas
     * une ligne de texte. La table en marge du fil ne connaît que les dix
     * derniers tours.
     */
    sommaire: { type: Array, default: () => [] },
    images: { type: Array, default: () => [] },

    // Compagnons, troupes et montures. Vide la plupart du temps : on ne
    // voyage pas toujours escorté.
    compagnons: { type: Array, default: () => [] },

    // Le « précédemment... », payé une fois et relu autant qu'on veut.
    recap: { type: Object, default: null },

    // Ce que le serveur tient à la place du MJ. `combat` est nul la
    // plupart du temps : on ne se bat que quelques tours par séance.
    combat: { type: Object, default: null },
    temps: { type: Object, default: null },
    ambiance: { type: String, default: null },

    // Ce que SON personnage laisserait au monde, à confirmer.
    chronique: { type: Object, default: null },

    // Qui paie les tours de cette table, et ce qu'elle peut encore jouer.
    // Null quand rien n'est facturé : l'écran n'a alors rien à montrer.
    paiement: { type: Object, default: null },
});

const page = usePage();
const store = usePartieStore();

/**
 * La fiche du JEU de cette table.
 *
 * Résolue une fois, au chargement de la salle : le jeu d'une partie ne
 * change pas en cours de séance, il est figé par la version de règles
 * qu'elle épingle.
 */
const ficheDuJeu = ficheDuSysteme(props.partie.systeme);

const etatInitial = () => ({
    partieId: props.partie.id,
    messages: props.messages,
    tour: props.tour,
    joueurs: props.joueurs,
    jets: props.jets,
    images: props.images,
    combat: props.combat,
    temps: props.temps,
    ambiance: props.ambiance,
    terminee: props.partie.terminee,
    filPremierTour: props.filPremierTour,
    filPlusAncien: props.filPlusAncien,
});

store.initialiser(etatInitial());

// Inertia remplace les props à chaque navigation : le store doit suivre,
// sinon l'écran affiche l'état du tour précédent.
watch(
    () => props.messages,
    () => store.initialiser(etatInitial()),
);
watch(
    () => props.tour,
    (tour) => store.majTour(tour),
);

onMounted(() => store.ecouter(page.props.auth.user.id));
onUnmounted(() => store.arreter());

/**
 * La mise en place se termine toute seule.
 *
 * `enMiseEnPlace`, `peutLancer` et `sansFiche` sont calculés côté serveur :
 * sans ce rafraîchissement, l'hôte ne verrait jamais apparaître le bouton
 * « Lancer la partie » quand le dernier joueur finit sa fiche, et le bandeau
 * de mise en place resterait affiché après l'ouverture de la scène. Il
 * faudrait recharger à la main, exactement ce qu'on veut éviter.
 *
 * On ne recharge que pendant la mise en place : une fois la partie lancée,
 * le temps réel suffit et aucune requête de plus n'est faite.
 */
/**
 * Ma fiche, dans sa version la plus fraîche.
 *
 * La prop vient du chargement de la page et n'en bouge plus ; la
 * diffusion, elle, arrive à chaque tour. Sans ce croisement, les points
 * de vie, les emplacements de sorts et jusqu'au statut restaient figés
 * tant qu'on ne rechargeait pas à la main, alors que le serveur les
 * avait déjà envoyés. Le panneau lisait un instantané.
 *
 * Les deux formes diffèrent, l'une vient du contrôleur et l'autre de
 * l'événement : on les recolle ici, à un seul endroit.
 */
const maFicheVive = computed(() => {
    const diffusee = props.maFiche && store.fiches[props.maFiche.id];

    if (!diffusee) {
        return props.maFiche;
    }

    return {
        ...props.maFiche,
        name: diffusee.nom ?? props.maFiche.name,
        sheet: diffusee.fiche ?? props.maFiche.sheet,
        compact_line: diffusee.ligne ?? props.maFiche.compact_line,
        statut: diffusee.statut ?? props.maFiche.statut,
    };
});

/**
 * Les infobulles suivent une fiche qui change EN DIRECT.
 *
 * Elles viennent des props, qui ne bougent plus après le rendu : un objet
 * ramassé en séance s'affichait aussitôt, mais sans son explication,
 * jusqu'au prochain chargement de la page.
 *
 * On ne redemande PAS à chaque modification de fiche : un point de vie
 * perdu n'ajoute aucune ligne à expliquer, et le MJ en retire à tous les
 * tours. On surveille la seule chose qui compte, la liste des noms qui
 * peuvent porter une notice.
 */
const nomsExplicables = computed(() => {
    const fiche = maFicheVive.value?.sheet ?? {};

    const noms = [
        ...(fiche.aptitudes ?? []).map((a) => a?.nom ?? a),
        ...(fiche.etats ?? []),
        ...(fiche.sorts?.mineurs ?? []),
        ...(fiche.sorts?.prepares ?? []),
        ...(fiche.inventaire ?? []).map((o) => o?.nom ?? o),
    ];

    return noms.filter(Boolean).join('|');
});

watch(nomsExplicables, (apres, avant) => {
    if (!avant || apres === avant) return;

    // Une seule prop redemandée : rien de l'IA, rien du fil, et la salle
    // n'est pas re-rendue.
    router.reload({ only: ['notices'], preserveScroll: true });
});

/**
 * L'hôte a-t-il quelque chose à commander ici ?
 *
 * Le filet qui sépare ses boutons des autres ne doit pas apparaître
 * devant un groupe vide : un joueur ordinaire ne verrait qu'un trait
 * suspendu au bout de la barre.
 */
const commandesDeLHote = computed(
    () =>
        Boolean(props.partie.reglages) ||
        props.partie.peutInviter ||
        (props.partie.peutTerminer && !props.partie.enMiseEnPlace),
);

/**
 * Les tours précédents, demandés en remontant le fil.
 *
 * En JSON et non par Inertia : une redirection rendrait la salle entière
 * et réinitialiserait le fil qu'on est justement en train de compléter,
 * au risque de couper une narration en cours de diffusion. C'est la même
 * raison que pour le carnet.
 */
const chargerLesToursPrecedents = async () => {
    if (store.filEnChargement || !store.filPlusAncien) return;
    if (store.filPremierTour == null) return;

    store.filEnChargement = true;

    try {
        const reponse = await fetch(
            route('parties.fil', props.partie.slug) +
                `?avant_tour=${store.filPremierTour}`,
            { headers: { Accept: 'application/json' } },
        );

        if (!reponse.ok) return;

        const page = await reponse.json();

        store.prefixerLeFil({
            messages: page.messages,
            jets: page.jets,
            images: page.images,
            premierTour: page.premierTour,
            plusAncien: page.plusAncien,
        });
    } catch {
        // Une page qui n'arrive pas ne casse rien : le fil garde ce qu'il
        // a, et le bouton reste là pour réessayer.
    } finally {
        store.filEnChargement = false;
    }
};

/**
 * Les tours SUIVANTS, quand on redescend après un saut du sommaire.
 *
 * Sans eux, le tour visé était un cul-de-sac : la fenêtre s'arrêtait sur
 * lui, il passait pour le dernier de la partie, et le lecteur restait
 * bloqué là sans que rien ne le dise.
 */
const chargerLesToursSuivants = async () => {
    if (store.filEnChargement || !store.filPlusRecent) return;
    if (store.filDernierTour == null) return;

    store.filEnChargement = true;

    try {
        const reponse = await fetch(
            route('parties.fil', props.partie.slug) +
                `?apres_tour=${store.filDernierTour}`,
            { headers: { Accept: 'application/json' } },
        );

        if (!reponse.ok) return;

        const page = await reponse.json();

        store.suffixerLeFil({
            messages: page.messages,
            jets: page.jets,
            images: page.images,
            dernierTour: page.dernierTour,
            plusRecent: page.plusRecent,
        });
    } catch {
        // Une page qui n'arrive pas ne casse rien : le bouton reste là.
    } finally {
        store.filEnChargement = false;
    }
};

/**
 * Revenir au présent, en UNE requête.
 *
 * Depuis le tour douze d'une partie qui en compte cent, redescendre page
 * par page ferait neuf allers-retours pour arriver là où la fenêtre par
 * défaut se trouve déjà.
 */
const revenirAuPresent = async () => {
    if (store.filEnChargement) return;

    store.filEnChargement = true;

    try {
        const reponse = await fetch(route('parties.fil', props.partie.slug), {
            headers: { Accept: 'application/json' },
        });

        if (!reponse.ok) return;

        store.remplacerLeFil(await reponse.json());

        // Une fenetre neuve, et le present est tout en bas : c'est lui
        // qu'on est venu retrouver.
        await leFil.value?.descendreEnBas();
    } catch {
        // Rien ne casse : le fil garde ce qu'il a.
    } finally {
        store.filEnChargement = false;
    }
};

/**
 * Sauter au tour choisi dans le sommaire.
 *
 * On REMPLACE la fenêtre au lieu de remonter jusqu'à lui : sauter au tour
 * 12 d'une partie qui en compte cent ne doit pas charger les
 * quatre-vingt-huit autres.
 */
/**
 * Le fil VISIBLE : la fenetre, et rien que la fenetre.
 *
 * Quand on lit le passe apres un saut du sommaire, une narration en direct
 * arrive quand meme par Reverb et, triee par date, s'affichait DIRECTEMENT
 * sous le tour 16 avec son filet « Tour 30 », comme si l'entre-deux
 * n'existait pas. On la retient donc hors de la fenetre ; le bandeau
 * « le recit continue » previent, et le retour au present la montre.
 */
const filFenetre = computed(() => {
    if (!store.filPlusRecent || store.filDernierTour == null) {
        return store.fil;
    }

    return store.fil.filter(
        (e) => (e.donnee?.tour ?? 0) <= store.filDernierTour,
    );
});

const recitContinue = computed(
    () => store.filPlusRecent && filFenetre.value.length < store.fil.length,
);

/** Le fil, pour le deposer au bon endroit apres un saut. */
const leFil = ref(null);

const sauterAuTour = async (numero) => {
    if (store.filEnChargement) return;

    store.filEnChargement = true;

    try {
        const reponse = await fetch(
            route('parties.fil', props.partie.slug) + `?autour_tour=${numero}`,
            { headers: { Accept: 'application/json' } },
        );

        if (!reponse.ok) return;

        store.remplacerLeFil(await reponse.json());

        // Remplacer la fenetre laisse le defilement a une position qui
        // n'a plus de sens : on DEPOSE le lecteur sur le tour demande, et
        // le fil le surligne deux secondes pour dire ou l'on est.
        await leFil.value?.allerAuTour(numero);
    } catch {
        // Une page qui n'arrive pas ne casse rien : le fil garde ce qu'il
        // a, et le sommaire reste ouvert pour réessayer.
    } finally {
        store.filEnChargement = false;
    }
};

const rafraichirLaMiseEnPlace = () => {
    if (!props.partie.enMiseEnPlace) return;

    router.reload({ only: ['partie', 'tour', 'joueurs', 'maFiche'] });
};

watch(() => store.fiches, rafraichirLaMiseEnPlace, { deep: true });
watch(() => store.tour?.id, rafraichirLaMiseEnPlace);

/**
 * La voix, partagée par toute la salle.
 *
 * Un seul moteur de synthèse pour tout le fil : sinon deux messages
 * pourraient parler en même temps. Chaque bouton « Écouter » et le panneau
 * de réglages y accèdent par `inject`.
 */
const voix = useLectureVocale({
    // En mode serveur, la cle d'une entree du fil (`m12`) designe le
    // message dont on veut le son. Le serveur applique la MEME regle de
    // visibilite que pour le texte : l'audio d'un message privé n'est pas
    // téléchargeable par les autres.
    audioServeur: props.partie.voixServeur
        ? (cle, timbre) => {
              const commun = {
                  partie: props.partie.slug,
                  // Omis plutôt que vide : une préférence absente laisse le
                  // serveur servir sa voix par défaut.
                  voix: timbre || undefined,
              };

              // L'extrait des réglages ne porte sur aucun message : il a sa
              // propre route, sinon il faudrait qu'une narration existe
              // déjà pour pouvoir choisir sa voix.
              if (cle === '__essai__') {
                  return route('parties.voix.essai', commun);
              }

              return typeof cle === 'string' && cle.startsWith('m')
                  ? route('parties.voix', {
                        ...commun,
                        message: cle.slice(1),
                    })
                  : null;
          }
        : null,
    voixServeur: props.partie.voixCatalogue ?? [],
    moteurServeur: props.partie.voixMoteur ?? '',
});
provide('voix', voix);

/**
 * Le confort de lecture, posé une fois sur la salle.
 *
 * Les composants ne savent pas qu'il existe : ils portent des classes qui
 * lisent les variables CSS. C'est ce qui permet de régler la taille du
 * texte sans qu'aucun d'eux ait à recevoir le réglage en propriété.
 */
const confort = useConfortDeLecture();
provide('confort', confort);

/**
 * Prévenir quand la table attend.
 *
 * Une séance de deux heures, chacun chez soi, se passe à moitié dans un
 * autre onglet. Rien ne sort du navigateur, et rien ne se déclenche quand
 * l'onglet est sous les yeux du joueur.
 */
const alertes = useAlertesDeTour({
    titre: props.partie.titre,
    estMonTour: computed(
        () =>
            store.tour?.statut === 'ouvert' &&
            store.tour?.monStatut === 'en_attente' &&
            !store.terminee,
    ),
    mjAEcrit: computed(() => {
        const dernier = store.messagesDuFil[store.messagesDuFil.length - 1];

        return dernier?.auteurType === 'mj' ? dernier.id : null;
    }),
});
provide('alertes', alertes);

/**
 * L'épilogue vient d'être écrit : la salle redemande la page.
 *
 * Tout ce qui change est décidé par le serveur, le composeur coupé, la
 * Chronique à confirmer, le bandeau de fin. Le deviner côté navigateur
 * reviendrait à écrire deux fois la même règle.
 */
watch(
    () => store.terminee,
    (finie) => {
        if (finie && !props.partie.terminee) router.reload();
    },
);

/**
 * Le temps réel revient après une coupure : tout ce qui a été diffusé
 * entre-temps est PERDU, pusher-js ne rejoue rien. On redemande donc l'état
 * complet au serveur, et le store se réinitialise par le watch des props.
 */
watch(
    () => store.connexionPerdue,
    (perdue, avant) => {
        if (!perdue && avant) {
            router.reload({ preserveScroll: true });
        }
    },
);

/**
 * L'ouverture se joue dans un job, pas dans la requête.
 *
 * Le bouton redevenait disponible dès que le POST rendait la main, c'est à
 * dire bien avant que le MJ ait écrit un mot : l'hôte cliquait et ne voyait
 * plus rien bouger. On redemande donc l'état tant que le travail court. Un
 * simple rafraîchissement suffit, comme à la création des fiches : cela ne
 * dure que quelques secondes et ne vaut pas un canal temps réel de plus.
 */
let veilleOuverture = null;

const surveillerLOuverture = () => {
    clearInterval(veilleOuverture);

    if (!props.partie.ouvertureEnCours) return;

    veilleOuverture = setInterval(() => {
        router.reload({ only: ['partie', 'tour', 'messages'] });
    }, 3000);
};

watch(() => props.partie.ouvertureEnCours, surveillerLOuverture, {
    immediate: true,
});

/**
 * Même veille pour l'épilogue : entre le clic sur « Terminer » et la fin
 * du job, il peut s'écouler une minute, et rien ne bougeait à l'écran.
 */
let veilleConclusion = null;

const surveillerLaConclusion = () => {
    clearInterval(veilleConclusion);

    if (!props.partie.conclusionEnCours) return;

    veilleConclusion = setInterval(() => {
        router.reload({ only: ['partie', 'messages', 'chronique'] });
    }, 3000);
};

watch(() => props.partie.conclusionEnCours, surveillerLaConclusion, {
    immediate: true,
});

onUnmounted(() => {
    clearInterval(veilleOuverture);
    clearInterval(veilleConclusion);
});

watch(
    () => store.messagesDuFil.length,
    () => {
        const dernier = store.messagesDuFil[store.messagesDuFil.length - 1];

        if (dernier?.auteurType !== 'mj') return;

        // Une réponse privée ne se dit JAMAIS à voix haute. La lecture
        // automatique l'aurait annoncée toute seule, et une voix de synthèse
        // ne choisit pas qui l'entend : deux joueurs dans la même pièce, et
        // le secret que la base, le canal Reverb et le prompt protègent se
        // perd par le haut-parleur.
        if (dernier.canal === 'prive_mj') return;

        if (voix.auto.value) {
            voix.lire(dernier.contenu, `m${dernier.id}`);

            return;
        }

        // Le service local ne coûte rien : on fabrique le son dès que la
        // narration arrive, pour qu'« Écouter » parte sans attente. Chez un
        // fournisseur facturé au caractère, on s'en garde bien : préparer
        // chaque narration pour chaque timbre de la table paierait plusieurs
        // fois un texte que personne n'écoutera peut-être. Là, c'est le
        // survol du bouton qui déclenche la synthèse.
        if (voix.gratuite.value) {
            voix.prechauffer(`m${dernier.id}`);
        }
    },
);

/**
 * Ma parole est-elle fermée pour ce tour ?
 *
 * Soit j'ai validé, soit le MJ résout déjà. Dans les deux cas, corriger ou
 * retirer un message n'a plus de sens : il est parti, et le MJ l'a peut-être
 * déjà lu.
 */
const paroleFermee = computed(
    () =>
        store.tour?.statut === 'en_resolution' ||
        store.tour?.monStatut === 'valide' ||
        store.tour?.monStatut === 'passe',
);

/**
 * J'ai fini, et le MJ n'a pas encore commencé à écrire.
 *
 * L'attente se joue en bas du fil, sous le dernier message, parce que c'est
 * là que le regard est resté : un signe dans le bandeau du haut se lit
 * comme un état de la partie, pas comme une réponse à ce qu'on vient
 * d'envoyer.
 */
const mjAttendu = computed(
    () => paroleFermee.value && !store.mjEcrit && !store.terminee,
);

const ongletActif = ref('fiche');

/**
 * Le privé non lu.
 *
 * Sortir ces messages du fil les rend lisibles, mais les rend aussi
 * ratables : une réponse du maître du jeu arrivait au milieu d'un combat
 * et personne ne la voyait. La pastille reste tant qu'on n'a pas ouvert
 * la page, et retombe dès qu'on l'ouvre.
 */
const priveLu = ref(0);

const privesNonLus = computed(() =>
    Math.max(0, store.filPrive.length - priveLu.value),
);

watch(
    [() => ongletActif.value, () => store.filPrive.length],
    ([onglet, total]) => {
        if (onglet === 'prive') priveLu.value = total;
    },
    { immediate: true },
);
const tiroirOuvert = ref(false);

/**
 * Les deux colonnes se replient, et le choix est GARDÉ.
 *
 * Comme la taille du texte ou le timbre de la voix : une préférence de
 * lecture propre à chacun, pas un état de la partie. Un joueur qui joue
 * sur un portable de treize pouces veut le récit en entier ; un autre
 * garde sa fiche sous les yeux. Ils jouent la même partie.
 *
 * Le combat s'ouvre par défaut : quand il apparaît, c'est qu'il se passe
 * quelque chose, et on ne replie pas ce qu'on vient de demander.
 */
const RANGEMENT_COLONNES = 'jdr.salle.colonnes';

const lireLesColonnes = () => {
    try {
        return JSON.parse(localStorage.getItem(RANGEMENT_COLONNES) ?? '{}');
    } catch {
        // Préférence illisible : on repart des deux colonnes ouvertes,
        // plutôt que d'empêcher d'entrer dans la salle.
        return {};
    }
};

const prefsColonnes = lireLesColonnes();

const combatOuvert = ref(prefsColonnes.combat !== false);

/** Ce que le rail annonce une fois la colonne repliée. */
const adversairesDebout = computed(
    () =>
        (store.combat?.adversaires ?? []).filter(
            (a) => a.pv == null || a.pv > 0,
        ).length,
);
const panneauOuvert = ref(prefsColonnes.panneau !== false);

watch([combatOuvert, panneauOuvert], ([combat, panneau]) => {
    try {
        localStorage.setItem(
            RANGEMENT_COLONNES,
            JSON.stringify({ combat, panneau }),
        );
    } catch {
        // Stockage refusé (navigation privée) : le pli vaut pour la
        // séance, et c'est déjà l'essentiel.
    }
});

// Le tiroir mobile se ferme aussi au clavier : un réglage de confort qui
// n'existe qu'au doigt exclut ceux qui en ont le plus besoin.
const surEchap = (e) => {
    if (e.key === 'Escape' && tiroirOuvert.value) {
        tiroirOuvert.value = false;
    }
};

onMounted(() => window.addEventListener('keydown', surEchap));
onUnmounted(() => window.removeEventListener('keydown', surEchap));

/**
 * Les onglets du panneau, qui dépendent du moment et de la table.
 *
 * Le journal est vide tant que la scène d'ouverture ne l'a pas rempli, et
 * la messagerie n'a personne à qui parler quand on joue seul. Un onglet
 * qu'on ouvre pour n'y rien trouver use la confiance plus vite qu'un
 * onglet absent.
 */
const ONGLETS = computed(() =>
    [
        { cle: 'fiche', libelle: 'Fiche', visible: true },
        {
            cle: 'journal',
            libelle: 'Journal',
            visible: !props.partie.enMiseEnPlace,
        },
        {
            cle: 'notes',
            libelle: 'Notes',
            visible: true,
        },
        // La carte est un objet du jeu : l'onglet existe pour tous (on
        // doit pouvoir découvrir qu'une carte s'achète), mais la toile ne
        // s'affiche qu'à qui en possède une dans son inventaire.
        {
            cle: 'carte',
            libelle: 'Carte',
            visible: !props.partie.enMiseEnPlace,
        },
        // Le privé a sa page : noyé dans le fil, il ne se distinguait que
        // par une bordure, et rien ne disait assez fort que personne
        // d'autre ne le lisait.
        {
            cle: 'prive',
            libelle: 'Privé',
            visible: store.filPrive.length > 0,
        },
        // « Hors-jeu » décrivait la règle, pas l'usage : ce canal sert à
        // écrire aux autres joueurs. Le nom le dit maintenant, et le
        // panneau rappelle la règle en dessous.
        {
            cle: 'horsjeu',
            libelle: 'Messagerie',
            visible: props.joueurs.length > 1,
        },
        { cle: 'table', libelle: 'Table', visible: true },
    ].filter((onglet) => onglet.visible),
);

// Un onglet peut disparaître sous les pieds : on retombe sur la fiche
// plutôt que sur un panneau vide.
watch(ONGLETS, (liste) => {
    if (!liste.some((onglet) => onglet.cle === ongletActif.value)) {
        ongletActif.value = 'fiche';
    }
});

const lienInvitation = ref(null);
const copie = ref(false);
const emailInvite = ref('');
const invitationEnvoyee = ref(null);

/**
 * Inviter : un lien à coller, ou un courriel qui part.
 *
 * Sans adresse, l'hôte récupère un lien partageable, bon pour cinq
 * entrées : c'est ce qu'on colle dans la conversation du groupe. Avec une
 * adresse, l'invitation part d'ici, personnelle et à usage unique, et le
 * courriel dit qui invite et à quoi, ce qu'un lien nu ne dit jamais.
 */
const inviter = (adresse = null) =>
    router.post(
        route('parties.invitations.store', props.partie.slug),
        adresse ? { email: adresse } : {},
        {
            preserveScroll: true,
            onSuccess: () => {
                const invitation = page.props.flash?.invitation ?? null;

                invitationEnvoyee.value = invitation?.envoyeeA ?? null;

                // Un lien personnel ne se colle pas dans un groupe : il ne
                // vaut qu'une entrée, et il est déjà parti chez son
                // destinataire.
                if (!invitation?.envoyeeA) {
                    lienInvitation.value = invitation?.lien ?? null;
                }

                if (invitation?.envoyeeA) {
                    emailInvite.value = '';
                }
            },
        },
    );

/**
 * Les deux actions qui DÉPENSENT. Elles annoncent ce qu'elles vont faire :
 * chacune déclenche un appel facturé.
 */
const confirmation = useConfirmation();

const terminer = async () => {
    const accorde = await confirmation.demander({
        titre: 'Mettre un terme à la partie ?',
        texte:
            'Le maître du jeu écrira un épilogue, puis plus aucun tour ne ' +
            'pourra être joué.',
        detail:
            'L’épilogue coûte un appel. Chaque joueur se verra ensuite ' +
            'proposer ce que son personnage laisse au monde.',
        action: 'Écrire l’épilogue',
        danger: true,
    });

    if (!accorde) return;

    router.post(
        route('parties.terminer', props.partie.slug),
        {},
        { preserveScroll: true },
    );
};

const demanderRecap = async () => {
    const accorde = await confirmation.demander({
        titre: 'Demander un rappel ?',
        texte:
            'Le maître du jeu résumera ce qui vient de se passer, en tête ' +
            'du fil.',
        detail:
            'Cela coûte un appel, bon marché : seuls les derniers tours ' +
            'sont envoyés, pas toute la partie.',
        action: 'Demander',
    });

    if (!accorde) return;

    router.post(
        route('parties.recap', props.partie.slug),
        {},
        { preserveScroll: true },
    );
};

const illustrer = () =>
    router.post(
        route('parties.illustrer', props.partie.slug),
        {},
        { preserveScroll: true },
    );

const copier = async () => {
    await navigator.clipboard.writeText(lienInvitation.value);
    copie.value = true;
    setTimeout(() => (copie.value = false), 2000);
};
</script>

<template>
    <Head :title="partie.titre" />

    <div
        class="grain-papier flex h-screen flex-col bg-parchemin-100 dark:bg-encre-950"
        :style="confort.variables.value"
    >
        <!-- Bandeau de partie : l'en-tete du document, pas une barre
             d'outils. Le titre y est le nom de l'histoire en cours. -->
        <!-- `flex-wrap` : sur un petit écran, un hôte cumule assez de
             boutons pour déborder ; ils passent à la ligne au lieu de
             sortir de l'écran. -->
        <header
            class="linteau relative flex flex-wrap items-center gap-3 border-b border-parchemin-200 bg-parchemin-50 px-4 py-2.5 dark:border-encre-700 dark:bg-encre-900 sm:px-6"
        >
            <span
                class="absolute inset-x-0 bottom-0 h-px bg-gradient-to-r from-transparent via-laiton-400/60 to-transparent dark:via-laiton-600/60"
                aria-hidden="true"
            ></span>

            <Link
                :href="route('parties.index')"
                class="rounded text-laiton-500 transition hover:text-laiton-400 dark:text-laiton-600 dark:hover:text-laiton-400"
                title="Mes parties"
                aria-label="Revenir à mes parties"
            >
                <svg
                    class="h-5 w-5"
                    viewBox="0 0 20 20"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.4"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M12 4 6 10l6 6" />
                </svg>
            </Link>

            <!-- La composition du linteau : le titre en serif, et sous son
                 rang, le tour en petites capitales de laiton. C'est la
                 page de garde de la séance, pas une barre d'outils. -->
            <div class="flex min-w-0 items-baseline gap-3">
                <h1 class="titre-ouvrage truncate text-lg">
                    {{ partie.titre }}
                </h1>

                <span
                    v-if="store.tour?.numero"
                    class="mention shrink-0 whitespace-nowrap"
                >
                    Tour {{ store.tour.numero }}
                </span>

                <span class="mention hidden shrink-0 lg:inline">
                    · {{ partie.regles }}
                </span>

                <!-- La transparence du règlement IA, en permanence et non
                     au seul écran d'accueil : qui rejoint une table en
                     cours doit pouvoir le lire sans chercher. -->
                <span
                    class="mention hidden shrink-0 sm:inline"
                    title="Le maître du jeu est une intelligence artificielle : ses récits sont de la fiction, les dés sont tirés par le serveur."
                >
                    · MJ&nbsp;: IA
                </span>
            </div>

            <!-- TROIS GROUPES, et non dix boutons alignés.
                 Ils n'ont ni le même maître ni la même fréquence : les
                 réglages personnels se touchent une fois et ne regardent
                 que soi, les commandes de la partie servent en séance, et
                 celles de l'hôte engagent toute la table. Mis au même
                 rang, le bouton qui termine la partie pesait autant que
                 celui qui change la taille du texte. -->
            <div class="ml-auto flex items-center gap-3">
                <!-- Ce que je règle pour MOI : icônes seules, groupées en
                     un seul bloc. Libellés, elles prenaient la largeur de
                     trois actions qu'on fait dix fois plus souvent. -->
                <div
                    class="flex items-center divide-x divide-parchemin-200 overflow-hidden rounded-md border border-parchemin-200 dark:divide-encre-700 dark:border-encre-700"
                >
                    <BasculeTheme compact />

                    <ReglagesAffichage compact />

                    <ReglagesVoix :imposee="partie.voixImposee" compact />

                    <LecteurDAmbiance />
                </div>

                <!-- Ce qui touche à la PARTIE qu'on est en train de jouer. -->
                <div class="flex items-center gap-1.5">
                    <SommaireDeLaPartie
                        :sommaire="sommaire"
                        :partie="partie.slug"
                        @sauter-au-tour="sauterAuTour"
                    />

                    <!-- La carte est un objet du jeu : le bouton de
                         l'en-tête suit la même règle que l'onglet, il ne
                         sert qu'à qui tient une carte. -->
                    <CarteDuMonde
                        :partie="partie.slug"
                        :disponible="
                            partie.carteDisponible && partie.carteEnMain
                        "
                        :mon-personnage="maFiche?.name"
                    />

                    <button
                        v-if="partie.imagesActivees"
                        type="button"
                        class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                        title="Demander une illustration de la scène"
                        @click="illustrer"
                    >
                        Illustrer
                    </button>

                    <button
                        v-if="partie.peutDemanderRecap"
                        type="button"
                        class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                        title="Un rappel de ce qui vient de se passer. Coûte un appel."
                        @click="demanderRecap"
                    >
                        Rappel
                    </button>
                </div>

                <!-- Ce qui appartient à L'HÔTE, derrière un filet : ces
                     gestes-là décident pour toute la table, et « Terminer »
                     met fin à l'histoire de tout le monde. -->
                <div v-if="commandesDeLHote" class="flex items-center gap-1.5">
                    <span
                        class="mr-1 h-5 w-px bg-parchemin-200 dark:bg-encre-700"
                        aria-hidden="true"
                    ></span>

                    <ReglagesPartie :partie="partie" />

                    <button
                        v-if="partie.peutInviter"
                        type="button"
                        class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700"
                        title="Possible tant que la partie n'est pas lancée."
                        @click="inviter"
                    >
                        Inviter
                    </button>

                    <!-- La table se ferme au lever de rideau : le bouton
                         disparaît au lieu de rester là et d'échouer en
                         silence. Teinté, parce qu'il ne se défait pas.
                         Pendant que le MJ rédige, il laisse place à un
                         indicateur : cliquer sans retour pendant une
                         minute ressemblait à une panne. -->
                    <span
                        v-if="partie.conclusionEnCours"
                        class="inline-flex items-center gap-1.5 rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-500 dark:border-encre-700 dark:text-stone-400"
                        role="status"
                    >
                        <span
                            class="inline-block h-1.5 w-1.5 animate-pulse rounded-full bg-laiton-500"
                            aria-hidden="true"
                        ></span>
                        Le MJ rédige l'épilogue…
                    </span>
                    <button
                        v-else-if="partie.peutTerminer && !partie.enMiseEnPlace"
                        type="button"
                        class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:border-red-300 hover:bg-red-50 hover:text-red-800 dark:border-encre-700 dark:text-stone-300 dark:hover:border-red-900 dark:hover:bg-red-950/40 dark:hover:text-red-300"
                        title="Le MJ écrira un épilogue, et la partie sera close. Coûte un appel."
                        @click="terminer"
                    >
                        Terminer
                    </button>
                </div>

                <button
                    type="button"
                    class="rounded border border-parchemin-200 px-2.5 py-1 text-xs text-stone-700 transition hover:bg-parchemin-100 dark:border-encre-700 dark:text-stone-300 dark:hover:bg-encre-700 lg:hidden"
                    @click="tiroirOuvert = !tiroirOuvert"
                >
                    Panneau
                </button>
            </div>
        </header>

        <!-- Coupure du temps réel : sans ce bandeau, le joueur resterait
             devant un écran figé et mensonger, sans savoir qu'il manque
             des événements. La resynchronisation se fait toute seule au
             retour de la connexion. -->
        <div
            v-if="store.connexionPerdue"
            class="flex flex-wrap items-center gap-2 border-b border-red-200 bg-red-50 px-4 py-2 text-sm text-red-900 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-200 sm:px-6"
            role="status"
        >
            <span
                class="inline-block h-2 w-2 animate-pulse rounded-full bg-red-500"
                aria-hidden="true"
            ></span>
            Connexion au serveur perdue. Reconnexion en cours, le fil se mettra
            à jour tout seul au retour.
        </div>

        <div
            v-if="(lienInvitation || invitationEnvoyee) && partie.peutInviter"
            class="flex flex-col gap-2 border-b border-amber-200 bg-amber-50 px-4 py-2 text-sm dark:border-amber-900/60 dark:bg-amber-950/40 sm:px-6"
        >
            <div
                v-if="lienInvitation"
                class="flex flex-wrap items-center gap-2"
            >
                <span class="text-amber-900 dark:text-amber-200"
                    >Lien d'invitation :</span
                >
                <code
                    class="flex-1 truncate rounded bg-parchemin-50 px-2 py-1 text-xs text-stone-700 dark:bg-encre-800 dark:text-stone-300"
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

            <!-- Ou l'envoyer soi-même : le courriel dit qui invite, à quoi,
                 et jusqu'à quand le lien vaut. -->
            <form
                class="flex flex-wrap items-center gap-2"
                @submit.prevent="inviter(emailInvite)"
            >
                <label
                    class="text-amber-900 dark:text-amber-200"
                    for="invitation-courriel"
                >
                    Par courriel :
                </label>
                <input
                    id="invitation-courriel"
                    v-model="emailInvite"
                    type="email"
                    placeholder="adresse@exemple.fr"
                    class="min-w-0 flex-1 rounded border-parchemin-300 bg-parchemin-50 px-2 py-1 text-xs text-stone-700 focus:border-laiton-400 focus:ring-laiton-400 dark:border-encre-700 dark:bg-encre-800 dark:text-stone-300"
                />
                <button
                    type="submit"
                    class="rounded bg-amber-600 px-2.5 py-1 text-xs text-white transition hover:bg-amber-500 disabled:opacity-50"
                    :disabled="!emailInvite"
                >
                    Envoyer
                </button>

                <span
                    v-if="invitationEnvoyee"
                    class="text-xs text-lierre-700 dark:text-lierre-400"
                >
                    Invitation envoyée à {{ invitationEnvoyee }}.
                </span>
            </form>
        </div>

        <div class="flex flex-1 overflow-hidden">
            <!-- Le combat, pendant un combat et pas une minute de plus.
                 Une colonne a part : superpose au fil, il pousserait la
                 narration hors de l'ecran a chaque round.

                 En dessous de 1280 px il n'y a pas la place d'une
                 troisieme colonne : le plan passe alors au-dessus du fil,
                 ou il reste consultable sans ecraser le recit. -->
            <aside
                v-if="store.combat && combatOuvert"
                class="hidden shrink-0 border-r border-parchemin-200 bg-parchemin-100/40 dark:border-encre-700 dark:bg-encre-950/30 xl:flex xl:w-[var(--jdr-largeur-combat)] xl:flex-col"
                aria-label="Combat en cours"
            >
                <ColonneDeCombat
                    :combat="store.combat"
                    :mon-personnage="maFicheVive?.name ?? null"
                />
            </aside>

            <!-- La gouttière de gauche : on y règle la largeur, et elle
                 porte la languette de repli. Elle n'existe que pendant un
                 combat, comme la colonne qu'elle borde. -->
            <PoigneeDeColonne
                v-if="store.combat && combatOuvert"
                v-model="confort.largeurCombat.value"
                sens="gauche"
                libelle="Largeur de la colonne de combat"
                :min="COMBAT_MIN"
                :max="COMBAT_MAX"
                :defaut="COMBAT_DEFAUT"
                class="!hidden xl:!block"
            >
                <PoigneeDeRepli
                    cote="droite"
                    :ouvert="true"
                    libelle="la colonne de combat"
                    @basculer="combatOuvert = false"
                />
            </PoigneeDeColonne>

            <!-- Repliée, il reste un RAIL, comme le menu latéral d'un site.
                 Assez large pour qu'on le voie et qu'on clique dessus, assez
                 étroit pour rendre sa place au récit. Sans lui, replier
                 serait sans retour : le bouton vit dans la colonne.

                 Il disparaît avec le combat : hors combat, rien. -->
            <button
                v-else-if="store.combat"
                type="button"
                class="group hidden w-9 shrink-0 flex-col items-center justify-center gap-3 border-r border-parchemin-200 bg-parchemin-100/40 py-3 transition hover:bg-parchemin-100 dark:border-encre-700 dark:bg-encre-950/30 dark:hover:bg-encre-800 xl:flex"
                title="Afficher la colonne de combat"
                aria-label="Afficher la colonne de combat"
                :aria-expanded="false"
                @click="combatOuvert = true"
            >
                <svg
                    class="h-4 w-4 shrink-0 text-stone-400 transition group-hover:text-stone-700 dark:text-stone-500 dark:group-hover:text-stone-200"
                    viewBox="0 0 20 20"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M8 4l5 6-5 6" />
                </svg>

                <span
                    class="mention whitespace-nowrap"
                    style="writing-mode: vertical-rl; text-orientation: mixed"
                >
                    Combat
                </span>

                <!-- Le nombre d'adversaires debout : replié, le rail doit
                     encore dire si quelque chose se passe. -->
                <span
                    v-if="adversairesDebout"
                    class="flex h-5 w-5 items-center justify-center rounded-full bg-red-700/90 font-mono text-[10px] text-white"
                    :aria-label="`${adversairesDebout} adversaire(s) debout`"
                >
                    {{ adversairesDebout }}
                </span>
            </button>

            <!-- Fil de l'aventure -->
            <main
                class="grain-papier flex flex-1 flex-col bg-parchemin-50 dark:bg-encre-800"
            >
                <PremierePartie />

                <!-- Le « précédemment... », payé une fois et relu autant
                     qu'on veut. Replié d'un clic. -->
                <BandeauRecap
                    v-if="store.recapRecu ?? recap"
                    :recap="store.recapRecu ?? recap"
                    :partie="partie.slug"
                    :est-hote="partie.estHote"
                />

                <TurnBanner
                    v-if="!partie.terminee && !partie.enMiseEnPlace"
                    :tour="store.tour"
                    :partie="partie"
                />

                <!-- Avant le lancement, il n'y a pas d'histoire à lire ni
                     de tour à jouer : la salle montre où en est la table
                     plutôt qu'un fil vide. -->
                <MiseEnPlace
                    v-if="partie.enMiseEnPlace"
                    :partie="partie"
                    :joueurs="joueurs"
                    :ma-fiche="maFicheVive"
                    :en-ligne="store.enLigne"
                />

                <template v-else>
                    <!-- Le combat et la date, tenus par le serveur. Le
                         bandeau disparaît entièrement quand il n'y a rien
                         à dire. -->
                    <EtatDeLaTable
                        :combat="store.combat"
                        :temps="store.temps"
                        :colonne-de-combat="combatOuvert"
                    />

                    <!-- Une illustration ratée : elle se dit une fois, et
                         se referme d'un clic. Sans elle, la table attend
                         une image qui ne viendra jamais. -->
                    <p
                        v-if="store.incidentImage"
                        class="flex items-baseline justify-between gap-3 rounded border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200"
                        role="status"
                    >
                        <span>{{ store.incidentImage }}</span>
                        <button
                            type="button"
                            class="shrink-0 underline"
                            @click="store.oublierIncidentImage()"
                        >
                            Fermer
                        </button>
                    </p>

                    <!-- Le meme plan, pour les ecrans trop etroits pour
                         une troisieme colonne, et pour la colonne
                         repliee. -->
                    <PlanDeCombat
                        v-if="store.combat?.plan"
                        :class="combatOuvert ? 'xl:hidden' : ''"
                        :combat="store.combat"
                        :mon-personnage="maFicheVive?.name ?? null"
                    />

                    <StoryFeed
                        ref="leFil"
                        :partie="partie.slug"
                        :entrees="filFenetre"
                        :narration-en-cours="store.narrationEnCours"
                        :mj-ecrit="store.mjEcrit"
                        :actions-verrouillees="paroleFermee"
                        :mj-attendu="mjAttendu"
                        :plus-ancien="store.filPlusAncien"
                        :en-chargement="store.filEnChargement"
                        :charger-anciens="chargerLesToursPrecedents"
                        :plus-recent="store.filPlusRecent"
                        :charger-recents="chargerLesToursSuivants"
                        :revenir-au-present="revenirAuPresent"
                        :recit-continue="recitContinue"
                    />
                </template>

                <!-- L'histoire est finie : plus de composeur, et chacun
                     décide de ce que son personnage laisse au monde. -->
                <FinDePartie
                    v-if="partie.terminee"
                    :partie="partie"
                    :chronique="chronique"
                />
                <!-- Entre le clic sur « Terminer » et l'épilogue rendu, le
                     composeur n'a plus de sens : on dit ce qui se passe au
                     lieu de laisser écrire dans le vide. -->
                <div
                    v-else-if="partie.conclusionEnCours"
                    class="border-t border-parchemin-200 bg-parchemin-50 px-4 py-6 text-center dark:border-encre-700 dark:bg-encre-900 sm:px-6"
                    role="status"
                >
                    <p class="font-serif text-stone-700 dark:text-stone-300">
                        Le maître du jeu rédige l'épilogue…
                    </p>
                    <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                        Cela prend parfois une minute. La page se mettra à jour
                        toute seule.
                    </p>
                </div>
                <TurnComposer
                    v-else
                    :partie="partie"
                    :tour="store.tour"
                    :a-une-fiche="!!maFicheVive"
                    :mon-statut="maFicheVive?.statut ?? null"
                    :joueurs="joueurs"
                />
            </main>

            <!-- La barre qui règle la largeur du panneau. Invisible sur
                 mobile, où le panneau est un tiroir plein écran, et
                 inutile quand le panneau est masqué : une poignée qui ne
                 tient rien se saisit quand même, et ne fait rien. -->
            <PoigneeDeColonne
                v-if="panneauOuvert"
                v-model="confort.largeurPanneau.value"
                :min="PANNEAU_MIN"
                :max="PANNEAU_MAX"
                :defaut="PANNEAU_DEFAUT"
            >
                <PoigneeDeRepli
                    cote="gauche"
                    :ouvert="true"
                    libelle="le panneau"
                    @basculer="panneauOuvert = false"
                />
            </PoigneeDeColonne>

            <!-- Masqué, le panneau laisse une tranche pour revenir. Sans
                 elle, le masquer serait sans retour : le bouton des
                 onglets vit DANS le panneau. -->
            <button
                v-if="!panneauOuvert"
                type="button"
                class="group hidden w-9 shrink-0 flex-col items-center justify-center gap-3 border-l border-parchemin-200 bg-parchemin-100/40 py-3 transition hover:bg-parchemin-100 dark:border-encre-700 dark:bg-encre-950/30 dark:hover:bg-encre-800 lg:flex"
                title="Afficher le panneau"
                aria-label="Afficher le panneau"
                :aria-expanded="false"
                @click="panneauOuvert = true"
            >
                <svg
                    class="h-4 w-4 shrink-0 text-stone-400 transition group-hover:text-stone-700 dark:text-stone-500 dark:group-hover:text-stone-200"
                    viewBox="0 0 20 20"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                    aria-hidden="true"
                >
                    <path d="M12 4l-5 6 5 6" />
                </svg>

                <span
                    class="mention whitespace-nowrap"
                    style="writing-mode: vertical-rl; text-orientation: mixed"
                >
                    Fiche
                </span>
            </button>

            <!-- Fond assombri du tiroir mobile : cliquer à côté ferme,
                 comme Escape. Sans lui, le tiroir semblait faire partie de
                 la page et rien n'indiquait comment en sortir. -->
            <div
                v-if="tiroirOuvert"
                class="fixed inset-0 z-10 bg-encre-950/40 lg:hidden"
                aria-hidden="true"
                @click="tiroirOuvert = false"
            ></div>

            <!-- Panneau latéral : tiroir sur mobile, colonne sur grand écran.

                 Colonne en `flex` : la barre d'onglets reste en place et
                 seul le contenu défile, sinon on perd les onglets dès qu'on
                 descend dans une fiche un peu fournie. -->
            <!-- Masqué sur grand écran uniquement : sur mobile il EST le
                 tiroir, et le masquer reviendrait à supprimer la fiche. -->
            <aside
                class="police-panneau grain-papier exlibris fixed inset-y-0 right-0 z-20 flex w-80 transform flex-col border-l border-parchemin-200 bg-parchemin-50 transition-transform dark:border-encre-700 dark:bg-encre-900 lg:static lg:z-auto lg:w-[var(--jdr-largeur-panneau)] lg:translate-x-0"
                :class="[
                    tiroirOuvert ? 'translate-x-0' : 'translate-x-full',
                    panneauOuvert ? '' : 'lg:hidden',
                ]"
            >
                <div
                    class="defilement-discret flex shrink-0 items-center gap-0.5 overflow-x-auto border-b border-parchemin-200 bg-parchemin-100/70 px-2 dark:border-encre-700 dark:bg-encre-950/50"
                >
                    <button
                        v-for="onglet in ONGLETS"
                        :key="onglet.cle"
                        type="button"
                        class="mention shrink-0 border-b-2 px-2.5 py-2.5 transition"
                        :class="
                            ongletActif === onglet.cle
                                ? 'border-laiton-500 text-stone-900 dark:border-laiton-400 dark:text-stone-100'
                                : 'border-transparent text-stone-400 hover:text-stone-700 dark:text-stone-600 dark:hover:text-stone-300'
                        "
                        @click="ongletActif = onglet.cle"
                    >
                        {{ onglet.libelle }}
                        <span
                            v-if="onglet.cle === 'prive' && privesNonLus > 0"
                            class="ml-1 inline-flex min-w-[1.1rem] justify-center rounded-full bg-amber-600 px-1 text-[10px] font-semibold text-white"
                            :aria-label="`${privesNonLus} message(s) privé(s) non lu(s)`"
                        >
                            {{ privesNonLus }}
                        </span>
                    </button>

                    <button
                        type="button"
                        class="sticky right-0 ml-auto rounded px-2 py-1 text-stone-400 transition hover:text-stone-700 dark:text-stone-600 dark:hover:text-stone-300 lg:hidden"
                        aria-label="Fermer le panneau"
                        @click="tiroirOuvert = false"
                    >
                        <svg
                            class="h-4 w-4"
                            viewBox="0 0 20 20"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.5"
                            stroke-linecap="round"
                            aria-hidden="true"
                        >
                            <path d="M5 5l10 10M15 5L5 15" />
                        </svg>
                    </button>
                </div>

                <div class="defilement-discret min-h-0 flex-1 overflow-y-auto">
                    <!-- La fiche sur papier : une page d'impression dédiée,
                         en nouvel onglet, qui ne touche pas à la salle. -->
                    <div
                        v-if="ongletActif === 'fiche' && maFicheVive"
                        class="flex justify-end px-3 pt-2"
                    >
                        <a
                            :href="
                                route(
                                    'parties.personnage.imprimer',
                                    partie.slug,
                                )
                            "
                            target="_blank"
                            rel="noopener"
                            class="texte-fiche text-stone-400 underline decoration-dotted underline-offset-2 transition hover:text-laiton-600 dark:text-stone-500 dark:hover:text-laiton-400"
                        >
                            Imprimer la fiche
                        </a>
                    </div>
                    <component
                        :is="ficheDuJeu"
                        v-if="ongletActif === 'fiche'"
                        :compagnons="compagnons"
                        :fiche="maFicheVive"
                        :lien-creation="partie.lienPersonnage"
                        :glossaire="glossaire"
                        :notices="notices"
                        :prochain-palier-xp="prochainPalierXp"
                    />

                    <JournalPanel
                        v-else-if="ongletActif === 'journal'"
                        :entrees="journal"
                    />

                    <!-- Le carnet personnel : ni les autres joueurs, ni le MJ,
                     ni l'IA ne le lisent. -->
                    <BlocNotes
                        v-else-if="ongletActif === 'notes'"
                        :partie="partie.slug"
                        :contenu="notes"
                    />

                    <!-- La carte, pour qui en tient une : montée à
                         l'ouverture de l'onglet, elle recharge l'état du
                         moment à chaque visite. -->
                    <CarteEnPanneau
                        v-else-if="ongletActif === 'carte'"
                        :partie="partie.slug"
                        :en-main="partie.carteEnMain"
                        :mon-personnage="maFiche?.name"
                    />

                    <!-- Le hors-jeu a son propre fil : il n'est jamais envoyé au MJ
                     et n'avance pas le temps du jeu. -->
                    <MessageriePrivee
                        v-else-if="ongletActif === 'prive'"
                        :messages="store.filPrive"
                    />

                    <div v-else-if="ongletActif === 'horsjeu'" class="p-4">
                        <!-- Ce canal n'allait pas de soi, et l'ignorer coûte
                             cher : c'est ici que tombent les avertissements
                             du serveur quand quelque chose échoue. -->
                        <p
                            class="mb-4 rounded border border-parchemin-200 bg-parchemin-50 p-3 text-xs leading-relaxed text-stone-600 dark:border-encre-700 dark:bg-encre-900/40 dark:text-stone-400"
                        >
                            La discussion entre joueurs, à côté de la fiction :
                            s'organiser, commenter, poser une question à la
                            table. Le maître du jeu ne la lit
                            <strong class="font-medium">jamais</strong>, elle
                            n'entre dans aucun prompt et ne coûte rien. Le temps
                            du jeu n'avance pas.
                            <span class="mt-1 block">
                                Pour y écrire, choisissez « Messagerie » dans le
                                sélecteur au-dessus de la zone de saisie. C'est
                                aussi ici que le serveur signale les pannes
                                d'ouverture et de fin de partie ; un tour qui
                                échoue, lui, s'annonce dans le fil.
                            </span>
                        </p>

                        <p
                            v-if="store.horsJeu.length === 0"
                            class="text-sm text-stone-500 dark:text-stone-400"
                        >
                            Rien ici pour l'instant.
                        </p>
                        <ul v-else class="space-y-3">
                            <li v-for="m in store.horsJeu" :key="m.id">
                                <p
                                    class="text-xs font-medium text-stone-700 dark:text-stone-300"
                                >
                                    {{ m.auteur }}
                                </p>
                                <p
                                    class="whitespace-pre-wrap text-sm text-stone-600 dark:text-stone-400"
                                >
                                    {{ m.contenu }}
                                </p>
                            </li>
                        </ul>
                    </div>

                    <div v-else class="p-4">
                        <ul class="space-y-1">
                            <li
                                v-for="joueur in joueurs"
                                :key="joueur.id"
                                class="flex items-center gap-2 text-sm"
                            >
                                <span
                                    class="h-2 w-2 shrink-0 rounded-full"
                                    :class="
                                        store.estEnLigne(joueur.id)
                                            ? 'bg-emerald-500'
                                            : 'bg-stone-300'
                                    "
                                    :title="
                                        store.estEnLigne(joueur.id)
                                            ? 'En ligne'
                                            : 'Hors ligne'
                                    "
                                ></span>
                                <span
                                    class="text-stone-800 dark:text-stone-200"
                                    >{{ joueur.nom }}</span
                                >
                                <span
                                    v-if="joueur.role === 'hote'"
                                    class="text-xs text-stone-400 dark:text-stone-500"
                                >
                                    hôte
                                </span>

                                <!-- La bourse de chacun, en tours. Au tour
                                     de rôle, la table joue sur une cagnotte
                                     commune : savoir qui est à sec est ce
                                     qui permet de décider de recharger. -->
                                <template v-if="joueur.tours !== null">
                                    <span
                                        v-if="paiement?.prochain === joueur.id"
                                        class="ml-auto shrink-0 rounded border border-laiton-400/60 px-1.5 text-[10px] uppercase tracking-wide text-laiton-700 dark:border-laiton-600/60 dark:text-laiton-400"
                                        title="C'est lui qui paie le prochain tour"
                                    >
                                        paie
                                    </span>
                                    <span
                                        class="shrink-0 font-mono text-xs tabular-nums"
                                        :class="[
                                            paiement?.prochain === joueur.id
                                                ? ''
                                                : 'ml-auto',
                                            joueur.tours > 0
                                                ? 'text-stone-500 dark:text-stone-400'
                                                : 'text-cire-600 dark:text-cire-400',
                                        ]"
                                        :title="`${joueur.tours} tour(s) dans sa bourse`"
                                    >
                                        {{ joueur.tours }}
                                    </span>
                                </template>
                            </li>
                        </ul>

                        <!-- Ce que la table peut encore jouer, et qui le
                             paie. Sans cette ligne, le tour de rôle serait
                             une mécanique invisible. -->
                        <p
                            v-if="paiement"
                            class="mt-3 border-t border-parchemin-200 pt-2 text-xs leading-relaxed text-stone-500 dark:border-encre-700 dark:text-stone-400"
                        >
                            <template v-if="paiement.mode === 'hote'">
                                L'hôte assume le coût de la table.
                            </template>
                            <template v-else>
                                Le coût passe d'un joueur à l'autre, en sautant
                                ceux qui n'ont plus de tours.
                            </template>
                            <span class="mt-1 block">
                                Un tour coûte
                                {{ paiement.prix }}
                                {{ paiement.prix > 1 ? 'tours' : 'tour' }} ; la
                                table en a
                                <strong class="font-medium">{{
                                    paiement.total
                                }}</strong>
                                devant elle.
                            </span>
                        </p>
                    </div>
                </div>
            </aside>
        </div>

        <!-- Le journal s'enrichit sans rien dire : le MJ y inscrit les PNJ,
             les lieux et les quêtes pendant qu'on lit le récit. -->
        <AvisJournal :avis="store.journalRecu" @vu="store.journalRecu = null" />

        <!-- Et le décor sonore change sans rien dire : muet par défaut, il
             passerait inaperçu chez qui ne l'a jamais allumé. -->
        <AvisAmbiance />

        <ModaleDeConfirmation
            :ouverte="confirmation.ouverte.value"
            v-bind="confirmation.options.value"
            @repondre="confirmation.repondre"
        />
    </div>
</template>
