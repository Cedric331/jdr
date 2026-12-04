import { computed, onUnmounted, readonly, ref, shallowRef } from 'vue';

/**
 * Lecture à voix haute de la narration.
 *
 * Deux moteurs, dans cet ordre.
 *
 * Le SERVEUR quand il tourne : le conteneur `tts` synthétise localement,
 * gratuitement, et rend le même son à tous les joueurs. C'est la seule
 * façon d'avoir une voix qui ne dépende pas de ce que le système de chacun
 * a installé, les voix françaises de Chrome étant particulièrement datées.
 *
 * Le NAVIGATEUR en repli : l'API Web Speech, native, gratuite, sans clé.
 * Elle reste indispensable, le service de voix vivant sous un profil Docker
 * à part : sans lui, le joueur entend tout de même le texte.
 *
 * TROIS PIÈGES de l'API du navigateur, qui la rendent inutilisable si on
 * l'appelle naïvement, et que ce fichier existe pour contourner :
 *
 *  1. Chrome COUPE un énoncé au bout d'une quinzaine de secondes. Un
 *     paragraphe de MJ s'arrête donc en plein milieu. On découpe par
 *     phrases et on relance un battement régulier.
 *  2. `getVoices()` est VIDE au premier appel : la liste arrive de façon
 *     asynchrone. Sans attendre `voiceschanged`, on se retrouve avec la
 *     voix par défaut du système, souvent anglaise sur un texte français.
 *  3. `cancel()` pendant qu'un énoncé démarre laisse la file dans un état
 *     incohérent. On garde donc notre propre file et notre propre état.
 *
 * Et UN PIÈGE du côté serveur, qui donnait exactement la même impression
 * de panne : un `<audio>` qu'on arrête émet un `error`. Pris pour une
 * défaillance du service, il faisait basculer la lecture sur la voix du
 * navigateur, si bien qu'un second clic sur « Écouter » changeait de voix
 * au lieu de se taire. Voir `congedierLeLecteur`.
 */

/** Au-delà, Chrome risque de couper. On découpe sur la ponctuation. */
const LONGUEUR_MORCEAU = 180;

/**
 * Deux moteurs, deux préférences : un nom de voix du navigateur n'a aucun
 * sens pour le serveur, et l'inverse non plus.
 */
const CLE_VOIX_NAVIGATEUR = 'jdr.voix.nom';
const CLE_VOIX_SERVEUR = 'jdr.voix.serveur';
const CLE_VITESSE = 'jdr.voix.vitesse';
const CLE_AUTO = 'jdr.voix.auto';

/** De quoi juger une voix : de la narration, pas un « bonjour ». */
const TEXTE_ESSAI =
    'La pluie bat les volets de l’auberge. Un homme encapuchonné vous ' +
    'observe depuis le fond de la salle, sans toucher à sa chope.';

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
    const {
        langue = 'fr-FR',
        audioServeur = null,
        voixServeur = [],
        moteurServeur = '',
    } = options;

    /**
     * Quand le serveur sait parler, c'est lui qui parle.
     *
     * Le choix du moteur est figé à la création : la salle sait dès son
     * rendu si le service tourne.
     */
    const serveur = typeof audioServeur === 'function';

    let lecteur = null;

    /**
     * Les passages deja demandes au serveur.
     *
     * La synthese se fait a la demande et se garde sous l'empreinte du
     * texte : la reclamer deux fois ne coute rien au second appel, mais
     * autant ne pas la reclamer pour rien.
     */
    const dejaPrechauffes = new Set();

    const disponible =
        typeof window !== 'undefined' && 'speechSynthesis' in window;

    const supportee = computed(() => serveur || disponible);

    const voixNavigateur = shallowRef([]);

    const cleDeLaVoix = serveur ? CLE_VOIX_SERVEUR : CLE_VOIX_NAVIGATEUR;
    const nomVoix = ref(localStorage.getItem(cleDeLaVoix) ?? '');
    const vitesse = ref(Number(localStorage.getItem(CLE_VITESSE)) || 1);

    /** Lire automatiquement chaque nouvelle narration du MJ. */
    const auto = ref(localStorage.getItem(CLE_AUTO) === '1');

    const enLecture = ref(false);

    /**
     * Le serveur fabrique l'audio, et cela prend quelques secondes la
     * premiere fois : le fichier n'existe pas encore quand on le demande.
     * Sans cet etat, le joueur clique et il ne se passe RIEN de visible,
     * ce qui se lit comme une panne plutot que comme une attente.
     */
    const enPreparation = ref(false);
    const enPause = ref(false);

    /**
     * Quel message est en train d'être lu.
     *
     * C'est ce qui permet à chaque message du fil d'afficher son propre
     * bouton dans le bon état, comme dans l'application de Claude.
     */
    const cleEnCours = ref(null);

    /** Retenu pour pouvoir reprendre le même passage avec une autre voix. */
    let texteEnCours = null;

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
        voixNavigateur.value = toutes.filter((v) =>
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

    /**
     * Le catalogue proposé dans les réglages, quel que soit le moteur.
     *
     * Les deux listes sont ramenées à la même forme pour que le panneau de
     * réglages n'ait pas à savoir qui parle.
     */
    const voix = computed(() =>
        serveur
            ? voixServeur.map((v) => ({
                  name: v.id,
                  libelle: v.libelle ?? v.id,
                  // Le niveau se dit AVANT l'écoute : essayer chaque voix
                  // pour s'apercevoir qu'elle est d'une génération
                  // précédente coûte une synthèse par essai.
                  qualite: v.qualite ?? '',
              }))
            : voixNavigateur.value.map((v) => ({
                  name: v.name,
                  libelle: v.name,
                  qualite: '',
              })),
    );

    const voixRetenue = () => {
        if (!voixNavigateur.value.length) return null;

        return (
            voixNavigateur.value.find((v) => v.name === nomVoix.value) ??
            // À défaut, une voix locale plutôt qu'une voix distante : elle
            // démarre sans latence et fonctionne hors ligne.
            voixNavigateur.value.find((v) => v.localService) ??
            voixNavigateur.value[0]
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
        texteEnCours = texte;

        if (serveur) {
            lireDepuisLeServeur(texte, cle);

            return;
        }

        lireAvecLeNavigateur(texte, cle);
    };

    const lireAvecLeNavigateur = (texte, cle = null) => {
        if (!disponible || !texte?.trim()) return;

        const parlaitDeja = window.speechSynthesis.speaking;

        taire();

        texteEnCours = texte;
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
     * Met fin à la lecture serveur en cours, proprement.
     *
     * L'ORDRE COMPTE, et c'est tout l'objet de cette fonction : vider la
     * source d'un `<audio>` déclenche un événement `error`. Tant que le
     * gestionnaire était encore attaché, notre propre arrêt se présentait
     * comme une panne du service, et la lecture repartait aussitôt sur la
     * voix du navigateur. Les gestionnaires partent donc en premier.
     */
    const congedierLeLecteur = () => {
        if (lecteur === null) return;

        const ancien = lecteur;
        lecteur = null;

        ancien.onerror = null;
        ancien.onended = null;
        ancien.pause();
        // Couper le téléchargement : une narration pèse plusieurs
        // mégaoctets, et rien ne sert de la finir si personne n'écoute.
        ancien.removeAttribute('src');
        ancien.load();
    };

    /**
     * Demander l'audio avant qu'on le réclame.
     *
     * Le serveur synthétise à la demande : au premier clic, le fichier
     * n'existe pas encore et le joueur attend devant un bouton muet. On le
     * fabrique donc au survol ou à la prise de focus, parce que ce geste
     * révèle l'intention : on ne paie pas une synthèse que personne n'allait
     * écouter, et la facture de la voix se compte au caractère.
     *
     * Le résultat est gardé par le navigateur ET par le serveur, sous
     * l'empreinte du texte : réécouter ne redemande rien.
     */
    const prechauffer = (cle) => {
        if (!serveur || cle === null || cle === undefined) return;

        const url = audioServeur(cle, nomVoix.value || null);

        if (!url || dejaPrechauffes.has(url)) return;

        dejaPrechauffes.add(url);

        // `fetch` plutôt qu'un élément audio : rien n'est décodé, rien ne
        // risque de se mettre à jouer, et l'échec ne regarde personne. Si le
        // service est en panne, le clic basculera sur la voix du navigateur
        // comme il le fait déjà.
        fetch(url, { credentials: 'same-origin' }).catch(() => {
            dejaPrechauffes.delete(url);
        });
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

        const url = audioServeur(cle, nomVoix.value || null);

        if (!url) {
            replier(texte, cle);

            return;
        }

        texteEnCours = texte;

        const element = new Audio(url);
        lecteur = element;
        element.playbackRate = vitesse.value;

        /**
         * Un élément audio ne dit pas le statut HTTP : on redemande l'URL
         * pour distinguer la panne, où le navigateur prend le relais sans
         * bruit, du crédit épuisé (402), qui doit se LIRE. Le joueur saurait
         * sinon seulement que la voix a changé, jamais pourquoi, et c'est à
         * l'hôte de recharger ou de couper la voix payante.
         */
        const diagnostiquerPuisReplier = (cause) => {
            const indisponible = () => {
                erreur.value =
                    `Voix du serveur indisponible (${cause}), ` +
                    'lecture par le navigateur.';
                replier(texte, cle);
            };

            fetch(url, { credentials: 'same-origin' })
                .then((reponse) => {
                    if (reponse.status !== 402) {
                        indisponible();

                        return;
                    }

                    erreur.value =
                        'Plus de crédit pour la voix : l’hôte peut recharger ' +
                        'le compte, ou couper la voix payante dans les ' +
                        'réglages de la partie.';
                    congedierLeLecteur();
                    enLecture.value = false;
                    enPause.value = false;
                    enPreparation.value = false;
                    cleEnCours.value = null;
                })
                .catch(indisponible);
        };

        element.onended = () => {
            if (lecteur !== element) return;

            lecteur = null;
            enLecture.value = false;
            enPause.value = false;
            enPreparation.value = false;
            cleEnCours.value = null;
        };

        element.onerror = () => {
            // Plus le lecteur courant : c'est nous qui l'avons arrêté, pas
            // le service qui a failli.
            if (lecteur !== element) return;

            diagnostiquerPuisReplier(causeMedia(element));
        };

        enLecture.value = true;
        enPause.value = false;
        enPreparation.value = true;
        cleEnCours.value = cle;

        // `playing` et non `play()` : la promesse de `play()` se resout
        // des que la lecture est demandee, pas quand le son sort.
        element.onplaying = () => {
            if (lecteur !== element) return;

            enPreparation.value = false;
        };

        element.play().catch((e) => {
            // Même raison que ci-dessus : un arrêt demandé par le joueur
            // rejette la promesse, ce n'est pas un incident.
            if (lecteur !== element || e?.name === 'AbortError') return;

            // Un refus de lecture automatique n'est pas une panne : le
            // navigateur attend un geste, et le dire suffit.
            if (e?.name === 'NotAllowedError') {
                erreur.value =
                    'Le navigateur a bloqué la lecture automatique. Cliquez ' +
                    'sur « Écouter » une première fois.';
                congedierLeLecteur();
                enLecture.value = false;
                cleEnCours.value = null;

                return;
            }

            diagnostiquerPuisReplier(e?.name ?? 'erreur');
        });
    };

    /**
     * Repli sur la voix du navigateur.
     *
     * Moins bonne, et différente d'un joueur à l'autre, mais c'est tout de
     * même du son.
     */
    const replier = (texte, cle) => {
        congedierLeLecteur();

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

        if (lecteur !== null) {
            lecteur.pause();
            enPause.value = true;

            return;
        }

        if (!disponible) return;

        window.speechSynthesis.pause();
        enPause.value = true;
    };

    const reprendre = () => {
        if (lecteur !== null) {
            lecteur.play().catch(() => {});
            enPause.value = false;

            return;
        }

        if (!disponible) return;

        window.speechSynthesis.resume();
        enPause.value = false;
    };

    const basculerPause = () => (enPause.value ? reprendre() : pause());

    const taire = () => {
        congedierLeLecteur();

        enLecture.value = false;
        enPause.value = false;
        // Sinon un arret pendant la preparation laisserait le bouton
        // annoncer une attente qui n'a plus lieu d'etre.
        enPreparation.value = false;
        cleEnCours.value = null;

        if (!disponible) return;

        file = [];
        enonceEnCours = null;
        arreterLeBattement();
        window.speechSynthesis.cancel();
    };

    /*
    |----------------------------------------------------------------------
    | Réglages
    |----------------------------------------------------------------------
    */

    /**
     * Changer de voix se juge à l'oreille : si quelque chose est en train
     * d'être lu, on reprend le même passage avec la nouvelle voix plutôt
     * que de laisser l'ancienne finir sa phrase.
     */
    const choisirLaVoix = (nom) => {
        nomVoix.value = nom;
        localStorage.setItem(cleDeLaVoix, nom);

        if (enLecture.value && texteEnCours) {
            lire(texteEnCours, cleEnCours.value);
        }
    };

    const reglerLaVitesse = (valeur) => {
        vitesse.value = Math.min(2, Math.max(0.5, Number(valeur) || 1));
        localStorage.setItem(CLE_VITESSE, String(vitesse.value));

        // Le serveur a déjà envoyé son fichier : le débit se règle à la
        // lecture, sans redemander le son.
        if (lecteur !== null) {
            lecteur.playbackRate = vitesse.value;
        }
    };

    const basculerAuto = () => {
        auto.value = !auto.value;
        localStorage.setItem(CLE_AUTO, auto.value ? '1' : '0');

        if (!auto.value) {
            taire();
        }
    };

    /** Un court extrait pour entendre la voix choisie, dans les deux modes. */
    const essayer = () => lire(TEXTE_ESSAI, '__essai__');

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
        serveur: computed(() => serveur),
        // Le panneau de réglages ne peut pas promettre la même chose d'une
        // voix locale et d'une voix distante : il doit savoir laquelle parle.
        moteur: computed(() => (serveur ? moteurServeur : 'navigateur')),
        /**
         * La synthèse est-elle gratuite ?
         *
         * `piper` tourne dans un conteneur local : fabriquer un son ne coûte
         * que du temps machine, donc on peut le faire d'avance. Tout
         * fournisseur distant se facture au caractère, et préparer ce que
         * personne n'écoutera multiplie la facture par la table.
         *
         * Le navigateur est gratuit lui aussi, mais il n'y a rien à
         * préparer : il parle depuis la machine du joueur.
         */
        gratuite: computed(() => serveur && moteurServeur === 'piper'),
        voix,
        nomVoix: readonly(nomVoix),
        vitesse: readonly(vitesse),
        auto: readonly(auto),
        enLecture: readonly(enLecture),
        enPreparation: readonly(enPreparation),
        enPause: readonly(enPause),
        cleEnCours: readonly(cleEnCours),
        erreur: readonly(erreur),
        lire,
        basculerLecture,
        prechauffer,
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
