import axios from 'axios';
import { router } from '@inertiajs/vue3';

/**
 * La copie de compte des réglages d'affichage.
 *
 * Le navigateur reste la SOURCE immédiate : les composables lisent
 * localStorage sans attendre le réseau, et la salle s'ouvre identique même
 * hors ligne. Le compte en garde une copie, pour qu'un joueur sur deux
 * appareils ne refasse pas deux fois ses réglages.
 *
 * L'hydratation (le compte écrase le navigateur) n'a lieu qu'aux deux
 * moments où le compte est forcément plus frais que l'appareil : au
 * chargement d'une page quand on arrive déjà connecté, et à l'instant où
 * l'on PASSE de visiteur à connecté. Jamais en pleine session : on
 * écraserait un réglage local plus récent que sa copie, le temps du
 * débit d'envoi. La connexion se faisant en navigation Inertia, sans
 * rechargement, le module suit le routeur : c'est lui qui voit le moment
 * où un utilisateur apparaît.
 */
const CLES = [
    'jdr.theme',
    'jdr.lecture.taille',
    'jdr.lecture.largeurFil',
    'jdr.lecture.largeurPanneau',
    'jdr.lecture.largeurCombat',
    'jdr.lecture.policeRecit',
    'jdr.lecture.policePanneau',
];

let connecte = false;
let minuterie = null;

const ecrireLesCles = (reglages) => {
    for (const cle of CLES) {
        const valeur = reglages[cle];

        if (valeur === undefined || valeur === null) continue;

        if (localStorage.getItem(cle) !== String(valeur)) {
            localStorage.setItem(cle, String(valeur));
        }
    }

    // Le thème a pu changer : la classe posée avant peinture lisait
    // l'ancienne valeur, on la rejoue, et on prévient les composables déjà
    // initialisés (useTheme garde son état au niveau du module).
    const choix = localStorage.getItem('jdr.theme') ?? 'systeme';
    const sombre =
        choix === 'sombre' ||
        (choix === 'systeme' &&
            window.matchMedia?.('(prefers-color-scheme: dark)')?.matches);

    document.documentElement.classList.toggle('dark', Boolean(sombre));
    window.dispatchEvent(new CustomEvent('jdr:reglages-hydrates'));
};

export function hydraterDepuisLeCompte(utilisateur) {
    connecte = Boolean(utilisateur);

    if (utilisateur?.reglages_lecture) {
        ecrireLesCles(utilisateur.reglages_lecture);
    }
}

// Le routeur dit qui est connecté à chaque navigation. On n'hydrate QUE
// sur la transition visiteur → connecté : c'est la connexion, et le compte
// y est la source la plus fraîche.
router.on('success', (evenement) => {
    const utilisateur = evenement.detail.page.props?.auth?.user ?? null;
    const etaitConnecte = connecte;

    connecte = Boolean(utilisateur);

    if (!etaitConnecte && connecte && utilisateur?.reglages_lecture) {
        ecrireLesCles(utilisateur.reglages_lecture);
    }
});

export function sauvegarderAuCompte() {
    if (!connecte) return;

    clearTimeout(minuterie);

    minuterie = setTimeout(() => {
        const reglages = {};

        for (const cle of CLES) {
            const valeur = localStorage.getItem(cle);

            if (valeur !== null) reglages[cle] = valeur;
        }

        // Une panne de réseau ne doit jamais gêner la lecture : la copie
        // repartira au prochain changement.
        axios.patch('/profil/lecture', { reglages }).catch(() => {});
    }, 1200);
}
