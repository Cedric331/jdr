/**
 * Quel écran montrer, pour quel jeu.
 *
 * Le pendant côté navigateur de `App\Systemes\Registre` : le serveur dit
 * quel jeu se joue (`partie.systeme`), et c'est ici qu'on en déduit la
 * fiche et l'écran de création à afficher.
 *
 * Les composants sont chargés en ASYNCHRONE, et c'est tout l'intérêt : le
 * bundle d'une table de la Terre du Milieu ne porte pas la fiche de D&D,
 * ses tables de sorts et ses états. Un seul jeu se joue à la fois, et une
 * salle de jeu doit s'ouvrir vite.
 *
 * Un jeu inconnu ne retombe sur AUCUN défaut, exactement comme côté
 * serveur : montrer la fiche d'un autre jeu afficherait des chiffres qui ne
 * veulent rien dire, et le joueur n'aurait aucun moyen de s'en apercevoir.
 */
import { defineAsyncComponent } from 'vue';

const ECRANS = import.meta.glob('./*/[A-Z]*.vue');

function resoudre(systeme, ecran) {
    const chemin = `./${systeme}/${ecran}.vue`;

    if (!ECRANS[chemin]) {
        throw new Error(
            `Aucun écran « ${ecran} » pour le jeu « ${systeme} ». ` +
                `Connus : ${Object.keys(ECRANS).join(', ') || 'aucun'}.`,
        );
    }

    return defineAsyncComponent(ECRANS[chemin]);
}

/** La fiche affichée dans le panneau de la salle. */
export function ficheDuSysteme(systeme) {
    return resoudre(systeme, 'FicheDePersonnage');
}

/** L'écran de création, avec les questions propres au jeu. */
export function creationDuSysteme(systeme) {
    return resoudre(systeme, 'CreationDePersonnage');
}

/**
 * La largeur que réclame l'écran de création du jeu.
 *
 * D&D présente ses douze classes à côté du formulaire : deux colonnes
 * côte à côte ne tiennent pas dans une colonne de lecture. Le gabarit
 * s'élargit avec le contenu, barre de navigation comprise, sinon la page
 * déborderait de son propre bandeau de titre.
 *
 * Et seulement tant que le questionnaire est ouvert : la fiche rendue se
 * lit, elle ne se remplit pas, et une page restée large la laisserait
 * seule au milieu du vide.
 *
 * Les autres jeux gardent le gabarit habituel et leur colonne de lecture.
 */
export function gabaritDeCreation(systeme, questionnaireOuvert) {
    return systeme === 'dnd5e' && questionnaireOuvert
        ? { page: 'max-w-[100rem]', contenu: 'max-w-[100rem]' }
        : { page: 'max-w-7xl', contenu: 'max-w-3xl' };
}
