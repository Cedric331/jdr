import { computed, ref, watch } from 'vue';
import { sauvegarderAuCompte } from '@/Composables/reglagesDuCompte';

/**
 * Le confort de lecture d'une partie.
 *
 * Une séance dure deux heures et se lit en continu. La taille qui convient
 * dépend de l'écran, de la distance et des yeux : il n'existe pas de bon
 * réglage pour tout le monde, seulement un bon réglage pour chacun.
 *
 * Tout est gardé dans le navigateur du joueur, comme le timbre de la voix :
 * c'est une préférence d'affichage, pas une donnée de jeu. Le texte, lui,
 * reste le même pour toute la table.
 */
const CLE_TAILLE = 'jdr.lecture.taille';
const CLE_LARGEUR_FIL = 'jdr.lecture.largeurFil';
const CLE_LARGEUR_PANNEAU = 'jdr.lecture.largeurPanneau';
const CLE_LARGEUR_COMBAT = 'jdr.lecture.largeurCombat';
const CLE_POLICE_RECIT = 'jdr.lecture.policeRecit';
const CLE_POLICE_PANNEAU = 'jdr.lecture.policePanneau';

export const TAILLE_DEFAUT = 17;
const TAILLE_MIN = 14;
const TAILLE_MAX = 26;
const PAS = 1;

// Assez large pour que la barre d'onglets tienne sans defiler, « Messagerie »
// comprise, et pour qu'un inventaire groupe se lise sans se replier. En
// dessous du minimum, les onglets disparaissent derriere un defilement
// horizontal que personne ne pense a utiliser.
export const PANNEAU_DEFAUT = 380;
export const PANNEAU_MIN = 320;
export const PANNEAU_MAX = 680;

/**
 * La colonne de combat, réglable comme l'autre.
 *
 * Plus étroite de nature : elle porte des noms, des barres et une grille,
 * pas des listes à deux colonnes. Mais un combat à douze adversaires aux
 * noms longs demande de la place, et la largeur figée obligeait à lire
 * « Creuseur 1… » tronqué.
 */
export const COMBAT_DEFAUT = 288;
export const COMBAT_MIN = 220;
export const COMBAT_MAX = 520;

/**
 * Les largeurs proposées, en `ch` : la mesure suit la police et sa taille,
 * là où un nombre de pixels se décalerait dès qu'on agrandit le texte.
 *
 * Au-delà d'une petite centaine de caractères, l'œil perd sa ligne en
 * revenant à gauche. « Pleine » existe quand même : sur un écran partagé
 * ou très large, c'est parfois ce qu'on veut.
 */
export const LARGEURS_FIL = [
    { valeur: '54ch', libelle: 'Étroite' },
    { valeur: '68ch', libelle: 'Normale' },
    { valeur: '86ch', libelle: 'Large' },
    { valeur: 'none', libelle: 'Pleine' },
];

/**
 * Les polices proposées. Toutes présentes sur la machine, aucune à charger.
 *
 * Le projet ne télécharge aucune police : une partie doit pouvoir se jouer
 * sans accès à Internet côté navigateur, et une police distante ferait
 * sauter la mise en page le temps de son arrivée. Chaque entrée est donc
 * une PILE : le premier nom disponible gagne, et il en reste toujours un.
 */
export const POLICES = [
    {
        id: 'serif',
        libelle: 'Serif de lecture',
        pile: "'Iowan Old Style', 'Palatino Linotype', Palatino, 'Book Antiqua', Georgia, Cambria, serif",
    },
    {
        id: 'sans',
        libelle: 'Sans du système',
        pile: "ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif",
    },
    {
        id: 'verdana',
        libelle: 'Verdana, large',
        pile: "Verdana, Geneva, 'DejaVu Sans', sans-serif",
    },
    {
        id: 'classique',
        libelle: 'Serif classique',
        pile: "'Times New Roman', Times, 'Liberation Serif', serif",
    },
    {
        id: 'mono',
        libelle: 'Chasse fixe',
        pile: "ui-monospace, 'Cascadia Mono', Menlo, Consolas, 'DejaVu Sans Mono', monospace",
    },
];

const POLICE_RECIT_DEFAUT = 'serif';
const POLICE_PANNEAU_DEFAUT = 'sans';

const pileDe = (identifiant) =>
    (POLICES.find((p) => p.id === identifiant) ?? POLICES[0]).pile;

const policeGardee = (cle, defaut) => {
    const stockee = localStorage.getItem(cle);

    return POLICES.some((p) => p.id === stockee) ? stockee : defaut;
};

const borner = (valeur, min, max) => Math.min(max, Math.max(min, valeur));

/** Une valeur illisible dans le stockage ne doit pas casser l'affichage. */
const nombreGarde = (cle, defaut, min, max) => {
    const brut = Number(localStorage.getItem(cle));

    return Number.isFinite(brut) && brut > 0 ? borner(brut, min, max) : defaut;
};

export function useConfortDeLecture() {
    const taille = ref(
        nombreGarde(CLE_TAILLE, TAILLE_DEFAUT, TAILLE_MIN, TAILLE_MAX),
    );

    const largeurFilStockee = localStorage.getItem(CLE_LARGEUR_FIL);
    const largeurFil = ref(
        LARGEURS_FIL.some((l) => l.valeur === largeurFilStockee)
            ? largeurFilStockee
            : '68ch',
    );

    const largeurPanneau = ref(
        nombreGarde(
            CLE_LARGEUR_PANNEAU,
            PANNEAU_DEFAUT,
            PANNEAU_MIN,
            PANNEAU_MAX,
        ),
    );

    const largeurCombat = ref(
        nombreGarde(CLE_LARGEUR_COMBAT, COMBAT_DEFAUT, COMBAT_MIN, COMBAT_MAX),
    );

    const policeRecit = ref(
        policeGardee(CLE_POLICE_RECIT, POLICE_RECIT_DEFAUT),
    );
    const policePanneau = ref(
        policeGardee(CLE_POLICE_PANNEAU, POLICE_PANNEAU_DEFAUT),
    );

    // Chaque ecriture locale repart au compte, en silence et debouncee :
    // c'est ce qui fait suivre les reglages d'un appareil a l'autre.
    const garder = (cle, valeur) => {
        localStorage.setItem(cle, String(valeur));
        sauvegarderAuCompte();
    };

    watch(policeRecit, (v) => garder(CLE_POLICE_RECIT, v));
    watch(policePanneau, (v) => garder(CLE_POLICE_PANNEAU, v));

    watch(taille, (v) => garder(CLE_TAILLE, v));
    watch(largeurFil, (v) => garder(CLE_LARGEUR_FIL, v));
    watch(largeurPanneau, (v) => garder(CLE_LARGEUR_PANNEAU, v));
    watch(largeurCombat, (v) => garder(CLE_LARGEUR_COMBAT, v));

    /**
     * Les variables, posées une fois sur la salle.
     *
     * C'est ce qui permet au récit, aux actions, à la fiche et au carnet de
     * suivre le même réglage sans qu'aucun ne sache qu'il existe.
     */
    const variables = computed(() => ({
        '--jdr-taille-recit': `${taille.value}px`,
        '--jdr-largeur-lecture':
            largeurFil.value === 'none' ? 'none' : largeurFil.value,
        '--jdr-largeur-panneau': `${largeurPanneau.value}px`,
        '--jdr-largeur-combat': `${largeurCombat.value}px`,
        // Deux familles, parce que les deux colonnes ne font pas le meme
        // travail : l'une porte un recit qu'on lit longtemps, l'autre des
        // chiffres et des listes qu'on consulte d'un coup d'oeil.
        '--jdr-police-recit': pileDe(policeRecit.value),
        '--jdr-police-panneau': pileDe(policePanneau.value),
    }));

    const agrandir = () => {
        taille.value = borner(taille.value + PAS, TAILLE_MIN, TAILLE_MAX);
    };

    const reduire = () => {
        taille.value = borner(taille.value - PAS, TAILLE_MIN, TAILLE_MAX);
    };

    const reglerLaLargeurDuPanneau = (valeur) => {
        largeurPanneau.value = borner(
            Math.round(valeur),
            PANNEAU_MIN,
            PANNEAU_MAX,
        );
    };

    const reglerLaLargeurDuCombat = (valeur) => {
        largeurCombat.value = borner(
            Math.round(valeur),
            COMBAT_MIN,
            COMBAT_MAX,
        );
    };

    const toutReinitialiser = () => {
        taille.value = TAILLE_DEFAUT;
        largeurFil.value = '68ch';
        largeurPanneau.value = PANNEAU_DEFAUT;
        largeurCombat.value = COMBAT_DEFAUT;
        policeRecit.value = POLICE_RECIT_DEFAUT;
        policePanneau.value = POLICE_PANNEAU_DEFAUT;
    };

    return {
        taille,
        tailleMin: TAILLE_MIN,
        tailleMax: TAILLE_MAX,
        largeurFil,
        largeurPanneau,
        largeurCombat,
        policeRecit,
        policePanneau,
        variables,
        agrandir,
        reduire,
        reglerLaLargeurDuPanneau,
        reglerLaLargeurDuCombat,
        toutReinitialiser,
        auxValeursParDefaut: computed(
            () =>
                taille.value === TAILLE_DEFAUT &&
                largeurFil.value === '68ch' &&
                largeurPanneau.value === PANNEAU_DEFAUT &&
                policeRecit.value === POLICE_RECIT_DEFAUT &&
                policePanneau.value === POLICE_PANNEAU_DEFAUT,
        ),
    };
}
