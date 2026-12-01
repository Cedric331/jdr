import { onUnmounted, ref, watch } from 'vue';

/**
 * Prévenir un joueur que la table l'attend.
 *
 * Une séance dure deux heures, chacun chez soi, et se passe à moitié dans
 * un autre onglet. Sans rappel, le tour s'étire jusqu'à ce que le minuteur
 * tranche, et la table attend quelqu'un qui ne sait pas qu'on l'attend.
 *
 * Trois rappels, du moins intrusif au plus : le titre de l'onglet, un son
 * bref, une notification du système. Aucun ne coûte un centime, aucun ne
 * sort du navigateur.
 *
 * Ils ne se déclenchent QUE si l'onglet est caché. Prévenir quelqu'un qui
 * regarde l'écran est du bruit, et le bruit finit par être coupé.
 */
const CLE_SON = 'jdr.alertes.son';
const CLE_NOTIFICATION = 'jdr.alertes.notification';

const lire = (cle, defaut) => {
    try {
        const valeur = localStorage.getItem(cle);

        return valeur === null ? defaut : valeur === '1';
    } catch {
        // Navigation privée, stockage refusé : on garde le défaut plutôt
        // que de casser la salle pour une préférence d'alerte.
        return defaut;
    }
};

const ecrire = (cle, valeur) => {
    try {
        localStorage.setItem(cle, valeur ? '1' : '0');
    } catch {
        // Sans importance : la préférence vaudra pour cette session.
    }
};

export function useAlertesDeTour({ titre, estMonTour, mjAEcrit }) {
    // Le son est discret et attendu dans un jeu : il est actif par défaut.
    // La notification, elle, demande une permission au système : on ne la
    // réclame jamais sans que le joueur l'ait demandée.
    const son = ref(lire(CLE_SON, true));
    const notification = ref(lire(CLE_NOTIFICATION, false));

    // Relevé au moment où l'on commence à clignoter, et pas avant : Inertia
    // pose le titre de la page APRÈS le montage, et le capturer ici
    // garderait celui de l'écran précédent.
    let titreOrigine = '';
    let clignote = null;

    watch(son, (actif) => ecrire(CLE_SON, actif));

    /**
     * La permission se demande sur un GESTE du joueur, jamais au
     * chargement : une page qui réclame des notifications d'entrée de jeu
     * se fait refuser une fois pour toutes, et le refus est définitif.
     */
    const basculerNotification = async () => {
        if (!('Notification' in window)) return;

        if (notification.value) {
            notification.value = false;
            ecrire(CLE_NOTIFICATION, false);

            return;
        }

        const reponse =
            Notification.permission === 'granted'
                ? 'granted'
                : await Notification.requestPermission();

        notification.value = reponse === 'granted';
        ecrire(CLE_NOTIFICATION, notification.value);
    };

    /**
     * Un son bref, fabriqué à la volée.
     *
     * Pas de fichier audio : il faudrait le télécharger, donc l'avoir
     * téléchargé, et une partie doit pouvoir se jouer sans accès à
     * Internet côté navigateur. Deux notes courtes suffisent à se
     * reconnaître sans faire sursauter personne.
     */
    const sonner = () => {
        if (!son.value) return;

        try {
            const Contexte = window.AudioContext || window.webkitAudioContext;
            if (!Contexte) return;

            const audio = new Contexte();
            const gain = audio.createGain();
            gain.connect(audio.destination);

            // Volume bas et extinction douce : un clic sec s'entend comme
            // un défaut, pas comme un signal.
            gain.gain.setValueAtTime(0.0001, audio.currentTime);
            gain.gain.exponentialRampToValueAtTime(
                0.06,
                audio.currentTime + 0.02,
            );
            gain.gain.exponentialRampToValueAtTime(
                0.0001,
                audio.currentTime + 0.45,
            );

            [587.33, 880].forEach((frequence, index) => {
                const note = audio.createOscillator();
                note.type = 'sine';
                note.frequency.value = frequence;
                note.connect(gain);
                note.start(audio.currentTime + index * 0.14);
                note.stop(audio.currentTime + index * 0.14 + 0.2);
            });

            setTimeout(() => audio.close(), 900);
        } catch {
            // Le son est un confort : son échec ne doit jamais remonter.
        }
    };

    const prevenir = (texte) => {
        if (!document.hidden) return;

        sonner();

        if (notification.value && Notification.permission === 'granted') {
            try {
                new Notification(titre, { body: texte, tag: 'jdr-tour' });
            } catch {
                // Certains navigateurs refusent les notifications hors
                // service worker. Le titre et le son suffisent.
            }
        }
    };

    /**
     * Le titre clignote tant que l'onglet reste caché.
     *
     * Une seule modification serait avalée par la liste d'onglets : c'est
     * l'alternance qui attire l'œil en périphérie.
     */
    const marquerLOnglet = () => {
        if (clignote) return;

        titreOrigine = document.title;
        let allume = true;

        clignote = setInterval(() => {
            document.title = allume ? `● ${titreOrigine}` : titreOrigine;
            allume = !allume;
        }, 1400);
    };

    const nettoyerLOnglet = () => {
        if (!clignote) return;

        clearInterval(clignote);
        clignote = null;
        document.title = titreOrigine;
    };

    const surVisibilite = () => {
        if (!document.hidden) nettoyerLOnglet();
    };

    document.addEventListener('visibilitychange', surVisibilite);

    watch(estMonTour, (attendu, avant) => {
        if (!attendu || avant) return;

        marquerLOnglet();
        prevenir('La table vous attend.');
    });

    watch(mjAEcrit, (nouveau, ancien) => {
        if (!nouveau || nouveau === ancien) return;

        marquerLOnglet();
        prevenir('Le maître du jeu a répondu.');
    });

    onUnmounted(() => {
        document.removeEventListener('visibilitychange', surVisibilite);
        nettoyerLOnglet();
    });

    return {
        son,
        notification,
        basculerNotification,
        notificationsPossibles:
            typeof window !== 'undefined' && 'Notification' in window,
    };
}
