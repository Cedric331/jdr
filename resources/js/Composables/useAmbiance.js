import { ref, watch } from 'vue';

/**
 * Les préférences d'écoute de l'ambiance sonore.
 *
 * Elles vivent hors du lecteur parce que deux pièces les partagent :
 * le panneau de réglages, et l'avis qui annonce le décor posé par le
 * maître du jeu et propose de l'allumer. Deux copies finiraient par se
 * contredire, comme les réglages de lecture avant qu'un seul composable
 * ne les écrive.
 *
 * Gardées dans le navigateur, comme le thème ou le timbre de la voix :
 * le décor est celui de toute la table, l'écoute n'appartient qu'à soi.
 */

const CLE_ACTIVE = 'jdr.ambiance.active';
const CLE_VOLUME = 'jdr.ambiance.volume';

/**
 * Un filet de son DERRIÈRE le récit, pas une bande originale.
 *
 * Le son ne doit couvrir ni la voix du maître du jeu ni la concentration
 * de celui qui lit : même un orage n'est ici qu'une présence. Le joueur
 * peut monter, c'est son affaire ; ce que le jeu choisit à sa place doit
 * être discret.
 */
export const VOLUME_PAR_DEFAUT = 0.15;

/** Pendant que la voix parle, l'ambiance s'efface sans disparaître. */
export const ATTENUATION_SOUS_LA_VOIX = 0.35;

const nombreGarde = (brut, defaut) => {
    const valeur = Number.parseFloat(brut);

    return Number.isFinite(valeur) ? Math.min(1, Math.max(0, valeur)) : defaut;
};

// Muet par défaut, et c'est voulu : un son qui démarre tout seul chez
// quelqu'un qui ne l'attendait pas se fait couper une fois pour toutes.
const active = ref(localStorage.getItem(CLE_ACTIVE) === '1');
const volume = ref(
    nombreGarde(localStorage.getItem(CLE_VOLUME), VOLUME_PAR_DEFAUT),
);

watch(active, (valeur) => localStorage.setItem(CLE_ACTIVE, valeur ? '1' : '0'));

watch(volume, (valeur) => localStorage.setItem(CLE_VOLUME, String(valeur)));

export function useAmbiance() {
    return { active, volume };
}
