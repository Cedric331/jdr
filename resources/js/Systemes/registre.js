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
 * La largeur de page que réclame l'écran de création du jeu.
 *
 * D&D présente ses douze classes dans une colonne à part du formulaire :
 * il lui faut la place de deux colonnes. Les autres jeux gardent la
 * colonne de lecture habituelle.
 */
export function largeurDeCreation(systeme) {
    return systeme === 'dnd5e' ? 'max-w-7xl' : 'max-w-3xl';
}
