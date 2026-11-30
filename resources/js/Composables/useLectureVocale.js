import { computed, onUnmounted, readonly, ref, shallowRef } from 'vue';

/**
 * Lecture à voix haute de la narration.
 *
 * Elle s'appuie sur l'API Web Speech du navigateur : native, gratuite,
 * sans clé, et sans un octet envoyé à un service tiers. C'est ce qui
 * permet d'avoir la voix dans une partie de deux heures sans que cela
 * coûte un centime, une synthèse côté serveur (ElevenLabs, OpenAI,
 * Google) se facture au caractère, et une narration de jeu de rôle en
 * produit beaucoup.
 *
 * TROIS PIÈGES de cette API, qui la rendent inutilisable si on l'appelle
 * naïvement, et que ce fichier existe pour contourner :
 *
 *  1. Chrome COUPE un énoncé au bout d'une quinzaine de secondes. Un
 *     paragraphe de MJ s'arrête donc en plein milieu. On découpe par
 *     phrases et on relance un battement régulier.
 *  2. `getVoices()` est VIDE au premier appel : la liste arrive de façon
 *     asynchrone. Sans attendre `voiceschanged`, on se retrouve avec la
 *     voix par défaut du système, souvent anglaise sur un texte français.
 *  3. `cancel()` pendant qu'un énoncé démarre laisse la file dans un état
 *     incohérent. On garde donc notre propre file et notre propre état.
 */

/** Au-delà, Chrome risque de couper. On découpe sur la ponctuation. */
const LONGUEUR_MORCEAU = 180;

const CLE_VOIX = 'jdr.voix.nom';
const CLE_VITESSE = 'jdr.voix.vitesse';
const CLE_AUTO = 'jdr.voix.auto';

/**
 * Découpe un texte en morceaux dicibles, sans couper une phrase en deux.
 *
 * Volontairement écrit SANS lookbehind (`(?<=...)`) : Safari ne l'a accepté
 * que tardivement, et une expression régulière invalide dans un module
 * échoue a l'analyse, elle n'aurait pas casse la voix, elle aurait casse
 * toute l'application.
 */
function decouper(texte) {
    const propre = texte.replace(/\s+/g, ' ').trim();

    const morceaux = [];
    let courant = '';

    // On avance mot à mot et on coupe sur la ponctuation forte dès que le
    // morceau est assez long pour que la synthèse ne le tronque pas.
    for (const mot of propre.split(' ')) {
        courant += (courant ? ' ' : '') + mot;

        const finDePhrase = /[.!?…:]$/.test(mot);
        const finDeSouffle = /,$/.test(mot);

        if (
            (finDePhrase && courant.length >= 60) ||
            (finDeSouffle && courant.length >= LONGUEUR_MORCEAU) ||
            courant.length >= LONGUEUR_MORCEAU * 1.6
        ) {
            morceaux.push(courant);
            courant = '';
        }
    }

    if (courant) {
        morceaux.push(courant);
    }

    return morceaux;
}

export function useLectureVocale(options = {}) {
    const { langue = 'fr-FR', audioServeur = null } = options;

    /**
     * Quand le serveur sait parler, c'est lui qui parle.
     *
     * La synthese locale donne le MEME son a tous les joueurs, alors que
     * les voix du navigateur dependent du systeme de chacun : sous Chrome,
     * ce sont de vieilles voix robotiques. On garde l'API du navigateur en
     * repli, pour que rien ne casse si le service est eteint.
     */
    const serveur = computed(() => typeof audioServeur === 'function');

    let lecteur = null;

    const disponible =
        typeof window !== 'undefined' && 'speechSynthesis' in window;

    const supportee = computed(() => serveur.value || disponible);

    const voix = shallowRef([]);
    const nomVoix = ref(localStorage.getItem(CLE_VOIX) ?? '');
    const vitesse = ref(Number(localStorage.getItem(CLE_VITESSE)) || 1);

    /** Lire automatiquement chaque nouvelle narration du MJ. */
    const auto = ref(localStorage.getItem(CLE_AUTO) === '1');

    const enLecture = ref(false);
    const enPause = ref(false);

    /**
     * Quel message est en train d'être lu.
     *
     * C'est ce qui permet à chaque message du fil d'afficher son propre
     * bouton dans le bon état, comme dans l'application de Claude.
     */
    const cleEnCours = ref(null);

    let file = [];
    let battement = null;

    /**
     * L'enonce en cours, retenu volontairement.
     *
     * Chrome ramasse un SpeechSynthesisUtterance qui n'est plus reference
     * des que `speak()` a rendu la main, et la lecture s'arrete alors sans
     * un mot, parfois avant meme d'avoir commence. Garder la reference est
     * le contournement connu, et c'est la premiere cause du silence total
     * qu'on observait.
     */
    let enonceEnCours = null;

    /** Ce que le moteur a refuse de dire, s'il l'a dit. */
    const erreur = ref(null);

    /*
    |----------------------------------------------------------------------
    | Voix disponibles
    |----------------------------------------------------------------------
    */

    const chargerLesVoix = () => {
        if (!disponible) return;

        const toutes = window.speechSynthesis.getVoices();

        // On ne propose que les voix françaises : une voix anglaise sur un
        // texte français est inécoutable, et la liste complète en compte
        // souvent plus de cinquante.
        voix.value = toutes.filter((v) =>
            v.lang?.toLowerCase().startsWith('fr'),
        );
    };

    if (disponible) {
        chargerLesVoix();
        window.speechSynthesis.addEventListener(
            'voiceschanged',
            chargerLesVoix,
        );

        // Un onglet ferme pendant une lecture laisse le moteur du navigateur
        // en pause, et il le reste pour les visites suivantes : plus un son,
        // sans la moindre erreur. On le debloque a l'ouverture.
        window.speechSynthesis.resume();
        window.speechSynthesis.cancel();
    }

    const voixRetenue = () => {
        if (!voix.value.length) return null;

        return (
            voix.value.find((v) => v.name === nomVoix.value) ??
            // À défaut, une voix locale plutôt qu'une voix distante : elle
            // démarre sans latence et fonctionne hors ligne.
            voix.value.find((v) => v.localService) ??
            voix.value[0]
        );
    };

    /*
    |----------------------------------------------------------------------
    | Lecture
    |----------------------------------------------------------------------
    */

    const arreterLeBattement = () => {
        clearInterval(battement);
        battement = null;
    };

    /**
     * Contournement du piège n°1 : Chrome suspend la synthèse au bout d'une
     * quinzaine de secondes. Un `pause()` suivi d'un `resume()` la relance
     * sans que l'auditeur entende quoi que ce soit.
     */
    const demarrerLeBattement = () => {
        arreterLeBattement();

        battement = setInterval(() => {
            if (!window.speechSynthesis.speaking || enPause.value) return;

            window.speechSynthesis.pause();
            window.speechSynthesis.resume();
        }, 9000);
    };

    const direLeSuivant = () => {
        const morceau = file.shift();

        if (morceau === undefined) {
            enLecture.value = false;
            enPause.value = false;
            cleEnCours.value = null;
            arreterLeBattement();

            return;
        }

        const enonce = new SpeechSynthesisUtterance(morceau);
        const choisie = voixRetenue();

        if (choisie) {
            enonce.voice = choisie;
        }

        enonce.lang = choisie?.lang ?? langue;
        enonce.rate = vitesse.value;
        // Un ton légèrement plus grave porte mieux un récit qu'une voix
        // d'assistant. Rien d'excessif : certaines voix ignorent ce réglage.
        enonce.pitch = 0.95;

        enonce.onend = () => direLeSuivant();

        enonce.onerror = (evenement) => {
            // `interrupted` et `canceled` sont nos propres arrets : ce ne
            // sont pas des pannes. Le reste doit remonter, sinon un silence
            // complet reste inexplicable.
            const code = evenement?.error;

            if (code && code !== 'interrupted' && code !== 'canceled') {
                erreur.value = `Le navigateur a refusé de lire (${code}).`;
            }

            direLeSuivant();
        };

        // La reference est retenue le temps de la lecture.
        enonceEnCours = enonce;

        window.speechSynthesis.speak(enonce);
    };

    /**
     * Lit un texte. `cle` identifie le message, pour que le fil sache quel
     * bouton montrer comme actif.
     */
    const lire = (texte, cle = null) => {
        if (!texte?.trim()) return;

        erreur.value = null;

        if (serveur.value) {
            lireDepuisLeServeur(texte, cle);

            return;
        }

        lireAvecLeNavigateur(texte, cle);
    };

    const lireAvecLeNavigateur = (texte, cle = null) => {
        if (!disponible || !texte?.trim()) return;

        const parlaitDeja = window.speechSynthesis.speaking;

        taire();

        file = decouper(texte);

        if (!file.length) return;

        enLecture.value = true;
        enPause.value = false;
        cleEnCours.value = cle;

        demarrerLeBattement();

        // `cancel()` est asynchrone a l'interieur du navigateur : un
        // `speak()` lance dans le meme tick est avale sans erreur, et plus
        // rien ne sort. On laisse donc retomber la file quand on venait
        // d'interrompre une lecture.
        if (parlaitDeja) {
            setTimeout(direLeSuivant, 120);

            return;
        }

        direLeSuivant();
    };

    /**
     * Lecture par le serveur : un simple element audio.
     *
     * L'URL est stable et le fichier immuable, donc le navigateur le garde
     * en cache : une narration reecoutee ne retelecharge rien.
     */
    /** Ce que le navigateur reproche au fichier, en clair. */
    const causeMedia = (element) => {
        switch (element?.error?.code) {
            case 1:
                return 'lecture interrompue';
            case 2:
                return 'le fichier n’a pas pu être téléchargé';
            case 3:
                return 'le son n’a pas pu être décodé';
            case 4:
                return 'format refusé par le navigateur';
            default:
                return 'cause inconnue';
        }
    };

    /**
     * Lecture par le serveur : un simple élément audio.
     *
     * L'URL est stable et le fichier immuable, donc le navigateur le garde
     * en cache : une narration réécoutée ne retélécharge rien.
     *
     * En cas d'échec, on NE S'ARRÊTE PAS : la voix du navigateur prend le
     * relais. Le joueur veut entendre le texte, pas apprendre qu'un service
     * est en panne.
     */
    const lireDepuisLeServeur = (texte, cle) => {
        taire();

        const url = audioServeur(cle);

        if (!url) {
            replier(texte, cle);

            return;
        }

        lecteur = new Audio(url);
        lecteur.playbackRate = vitesse.value;

        lecteur.onended = () => {
            enLecture.value = false;
            enPause.value = false;
            cleEnCours.value = null;
        };

        lecteur.onerror = () => {
            erreur.value =
                `Voix du serveur indisponible (${causeMedia(lecteur)}), ` +
                'lecture par le navigateur.';

            replier(texte, cle);
        };

        enLecture.value = true;
        enPause.value = false;
        cleEnCours.value = cle;

        lecteur.play().catch((e) => {
            // Un refus de lecture automatique n'est pas une panne : le
            // navigateur attend un geste, et le dire suffit.
            if (e?.name === 'NotAllowedError') {
                erreur.value =
                    'Le navigateur a bloqué la lecture automatique. Cliquez ' +
                    'sur « Écouter » une première fois.';
                enLecture.value = false;
                cleEnCours.value = null;

                return;
            }

            erreur.value =
                `Voix du serveur indisponible (${e?.name ?? 'erreur'}), ` +
                'lecture par le navigateur.';

            replier(texte, cle);
        });
    };

    /**
     * Repli sur la voix du navigateur.
     *
     * Moins bonne, et différente d'un joueur à l'autre, mais c'est tout de
     * même du son.
     */
    const replier = (texte, cle) => {
        if (lecteur !== null) {
            lecteur.onerror = null;
            lecteur.pause();
            lecteur = null;
        }

        if (!disponible || !texte?.trim()) {
            enLecture.value = false;
            cleEnCours.value = null;

            return;
        }

        lireAvecLeNavigateur(texte, cle);
    };

    /** Lire, ou arrêter si c'est déjà ce message qu'on écoute. */
    const basculerLecture = (texte, cle) => {
        if (cleEnCours.value === cle && enLecture.value) {
            taire();

            return;
        }

        lire(texte, cle);
    };

    const pause = () => {
        if (!enLecture.value) return;

        if (serveur.value) {
            lecteur?.pause();
            enPause.value = true;

            return;
        }

        window.speechSynthesis.pause();
        enPause.value = true;
    };

    const reprendre = () => {
        if (serveur.value) {
            lecteur?.play();
            enPause.value = false;

            return;
        }

        if (!disponible) return;

        window.speechSynthesis.resume();
        enPause.value = false;
    };

    const basculerPause = () => (enPause.value ? reprendre() : pause());

    const taire = () => {
        if (lecteur !== null) {
            lecteur.pause();
            lecteur.src = '';
            lecteur = null;
        }

        enLecture.value = false;
        enPause.value = false;
        cleEnCours.value = null;

        if (!disponible) return;

        file = [];
        enonceEnCours = null;
        arreterLeBattement();
        window.speechSynthesis.cancel();

        enLecture.value = false;
        enPause.value = false;
        cleEnCours.value = null;
    };

    /*
    |----------------------------------------------------------------------
    | Réglages
    |----------------------------------------------------------------------
    */

    const choisirLaVoix = (nom) => {
        nomVoix.value = nom;
        localStorage.setItem(CLE_VOIX, nom);
    };

    const reglerLaVitesse = (valeur) => {
        vitesse.value = Math.min(2, Math.max(0.5, Number(valeur) || 1));
        localStorage.setItem(CLE_VITESSE, String(vitesse.value));
    };

    const basculerAuto = () => {
        auto.value = !auto.value;
        localStorage.setItem(CLE_AUTO, auto.value ? '1' : '0');

        if (!auto.value) {
            taire();
        }
    };

    /**
     * Un court extrait pour entendre la voix choisie.
     *
     * Sans objet quand le serveur parle : la voix y est fixe, elle ne se
     * choisit pas, et le joueur l'entendra au premier message.
     */
    const essayer = () => {
        if (serveur.value) return;

        lireAvecLeNavigateur(
            'La pluie bat les volets de l\u2019auberge. Un homme encapuchonné ' +
                'vous observe depuis le fond de la salle.',
            '__essai__',
        );
    };

    onUnmounted(() => {
        taire();

        if (disponible) {
            window.speechSynthesis.removeEventListener(
                'voiceschanged',
                chargerLesVoix,
            );
        }
    });

    return {
        supportee,
        serveur,
        voix: readonly(voix),
        nomVoix: readonly(nomVoix),
        vitesse: readonly(vitesse),
        auto: readonly(auto),
        enLecture: readonly(enLecture),
        enPause: readonly(enPause),
        cleEnCours: readonly(cleEnCours),
        erreur: readonly(erreur),
        lire,
        basculerLecture,
        pause,
        reprendre,
        basculerPause,
        taire,
        choisirLaVoix,
        reglerLaVitesse,
        basculerAuto,
        essayer,
    };
}
