import { computed, onUnmounted, ref } from 'vue';

/**
 * Dictée vocale, entièrement dans le navigateur.
 *
 * Elle s'appuie sur l'API Web Speech, native et gratuite : aucune clé,
 * aucun octet envoyé à un service tiers, et surtout aucun token ajouté au
 * coût d'un tour. Une transcription côté serveur (Whisper ou équivalent) se
 * facturerait à la minute et viendrait s'ajouter au prix de chaque séance,
 * ce qui irait contre la priorité du projet.
 *
 * LE MICRO RESTE OUVERT TANT QU'ON PARLE. C'est le point important de
 * ce fichier, et il demande plus que `continuous = true` : même ainsi,
 * Chrome coupe la reconnaissance après quelques secondes de silence et
 * émet `onend`. Quelqu'un qui s'interrompt pour réfléchir se retrouvait
 * donc à devoir recliquer. On distingue donc l'INTENTION du joueur,
 * `voulue`, de l'état réel du moteur, et on relance tant que l'intention
 * tient.
 *
 * Mais l'intention a une FIN (amendement du 8 décembre 2026, délai fixé
 * par Cédric) : quinze secondes sans un mot, et elle tombe, par `arreter()`
 * et pas en coupant le moteur à la main. Le minuteur se réarme sur une
 * PAROLE RECONNUE (`onresult`), jamais sur un redémarrage du moteur : le
 * cycle `onend` → relance se produit précisément PENDANT le silence, et
 * s'y brancher ferait un minuteur qui ne tombe jamais. Le délai est
 * volontairement large : il couvre une pause de réflexion en pleine
 * phrase, il ne la mesure pas au plus juste.
 *
 * Tous les navigateurs ne la proposent pas. Le repli est silencieux :
 * `supportee` vaut faux, le bouton ne s'affiche pas, et la saisie au
 * clavier reste la seule voie, rien ne casse.
 */
export function useDictee(options = {}) {
    const { langue = 'fr-FR', surTexteFinal = null } = options;

    const Reconnaissance =
        typeof window !== 'undefined'
            ? window.SpeechRecognition || window.webkitSpeechRecognition
            : null;

    const supportee = computed(
        () => Reconnaissance !== null && Reconnaissance !== undefined,
    );

    const enEcoute = ref(false);
    const transcriptionPartielle = ref('');
    const erreur = ref(null);

    let moteur = null;

    /** Ce que le joueur a demandé, par opposition à l'état du moteur. */
    let voulue = false;

    /**
     * Garde-fou contre l'emballement.
     *
     * Si le moteur refuse de repartir, micro débranché, onglet en
     * arrière-plan, relancer en boucle ferait tourner le processeur pour
     * rien. Au bout de quelques échecs rapprochés, on rend la main.
     */
    let echecsConsecutifs = 0;
    let dernierDemarrage = 0;

    /** Quinze secondes sans un mot, et l'intention tombe (Cédric, 8 décembre 2026). */
    const SILENCE_MAX_MS = 15000;

    let minuteurDeSilence = null;

    const couperLeMinuteur = () => {
        if (minuteurDeSilence !== null) {
            clearTimeout(minuteurDeSilence);
            minuteurDeSilence = null;
        }
    };

    const armerLeMinuteur = () => {
        couperLeMinuteur();
        minuteurDeSilence = setTimeout(() => arreter(), SILENCE_MAX_MS);
    };

    /**
     * UN MESSAGE PAR CAUSE, et surtout pas un pour deux.
     *
     * `not-allowed` et `service-not-allowed` partageaient « Le micro est
     * bloqué, autorisez-le » : conseil juste pour le premier, FAUX pour le
     * second, qui ne parle pas du micro mais du service de reconnaissance.
     * Un joueur dont le micro était déjà autorisé a donc vérifié dix fois
     * un réglage qui n'y était pour rien.
     *
     * `network` n'était traité nulle part, et c'est le cas le plus
     * sournois : Chrome n'analyse pas la voix sur la machine, il
     * l'ENVOIE à un service distant. Coupez ce chemin (réseau d'entreprise,
     * filtrage DNS, VPN) et la reconnaissance échoue sans rien dire, le
     * bouton reste allumé, et rien ne s'écrit.
     */
    const MESSAGES = {
        'not-allowed':
            'Le micro est refusé pour ce site. Autorisez-le dans les ' +
            'réglages du navigateur, puis rechargez la page.',
        'service-not-allowed':
            'Votre navigateur propose la dictée, mais son service de ' +
            "reconnaissance ne répond pas. C'est le cas des versions " +
            'Chromium non officielles, et de certains réseaux ' +
            "d'entreprise. Essayez Chrome ou Edge sur une autre " +
            'connexion.',
        network:
            "La reconnaissance vocale n'a pas pu joindre son service. " +
            'Chrome analyse la voix à distance, pas sur votre machine : ' +
            'un VPN, un pare-feu ou un filtrage DNS suffit à la bloquer.',
        'audio-capture':
            "Aucun micro détecté. Vérifiez qu'il est branché et choisi " +
            'comme entrée par défaut.',
        'language-not-supported':
            "Le français n'est pas reconnu par ce navigateur.",
        'bad-grammar': 'La dictée a été refusée par le navigateur.',
        inconnu: (code) =>
            `La dictée s'est interrompue (${code}). La saisie au clavier ` +
            'reste disponible.',
    };

    const creer = () => {
        const instance = new Reconnaissance();

        instance.lang = langue;
        // Le micro reste ouvert : c'est le joueur qui décide quand il a
        // fini, pas un silence de deux secondes.
        instance.continuous = true;
        // Le texte provisoire s'affiche pendant qu'il parle : sans lui, la
        // dictée donne l'impression de ne rien faire.
        instance.interimResults = true;
        instance.maxAlternatives = 1;

        instance.onresult = (evenement) => {
            echecsConsecutifs = 0;
            // Une parole reconnue, provisoire ou finale : le silence
            // repart de zéro. C'est LE SEUL endroit qui réarme.
            armerLeMinuteur();

            let partiel = '';
            let final = '';

            // `resultIndex` évite de retraiter ce qui a déjà été remonté :
            // sans lui, une phrase déjà transcrite reviendrait à chaque
            // nouvel événement.
            for (
                let i = evenement.resultIndex;
                i < evenement.results.length;
                i++
            ) {
                const resultat = evenement.results[i];

                if (resultat.isFinal) {
                    final += resultat[0].transcript;
                } else {
                    partiel += resultat[0].transcript;
                }
            }

            transcriptionPartielle.value = partiel;

            if (final.trim() !== '' && surTexteFinal) {
                surTexteFinal(final.trim());
            }
        };

        instance.onerror = (evenement) => {
            const code = evenement.error;

            // `no-speech` et `aborted` sont la vie normale d'un micro
            // ouvert : un silence pendant qu'on réfléchit, ou l'arrêt
            // volontaire. Les traiter comme des erreurs était précisément
            // ce qui coupait la dictée.
            if (code === 'no-speech' || code === 'aborted') {
                return;
            }

            voulue = false;
            enEcoute.value = false;
            couperLeMinuteur();
            erreur.value = MESSAGES[code] ?? MESSAGES.inconnu(code);

            // Le code brut part aussi en console : c'est la seule chose
            // qu'un joueur puisse nous rapporter d'une panne qu'on ne
            // reproduit pas, et le message à l'écran ne doit pas, lui,
            // ressembler à un rapport d'erreur.
            console.warn('[dictée] interrompue :', code, evenement);
        };

        instance.onend = () => {
            transcriptionPartielle.value = '';

            // Arrêt demandé : on en reste là.
            if (!voulue) {
                enEcoute.value = false;

                return;
            }

            // Arrêt subi, après un silence : on repart. C'est ce qui donne
            // l'impression d'un micro qui ne se ferme jamais.
            const instantane = Date.now();

            echecsConsecutifs =
                instantane - dernierDemarrage < 500 ? echecsConsecutifs + 1 : 0;

            if (echecsConsecutifs >= 5) {
                voulue = false;
                enEcoute.value = false;
                erreur.value =
                    "La dictée n'arrive pas à se maintenir. Relancez-la.";

                return;
            }

            lancerLeMoteur();
        };

        return instance;
    };

    const lancerLeMoteur = () => {
        if (!voulue) return;

        dernierDemarrage = Date.now();
        moteur = creer();

        try {
            moteur.start();
            enEcoute.value = true;
        } catch {
            // Un démarrage pendant qu'une instance s'éteint encore lève :
            // on retente une fois, au tour de boucle suivant.
            setTimeout(() => {
                if (voulue) lancerLeMoteur();
            }, 250);
        }
    };

    const demarrer = () => {
        if (!supportee.value || voulue) {
            return;
        }

        // Hors contexte sûr (http, adresse IP), le navigateur refuse le
        // micro sans jamais dire pourquoi : l'erreur remontée est la même
        // qu'un refus de l'utilisateur, et on envoie alors le joueur
        // vérifier une permission qui n'est pas en cause.
        if (typeof window !== 'undefined' && window.isSecureContext === false) {
            erreur.value =
                'La dictée exige une connexion sécurisée (https). Ouvrez le ' +
                'site par son adresse https, pas par son adresse IP.';

            return;
        }

        erreur.value = null;
        echecsConsecutifs = 0;
        voulue = true;

        // Le silence se compte dès l'ouverture : un micro ouvert puis
        // oublié sans qu'un mot soit dit doit se refermer aussi.
        armerLeMinuteur();

        lancerLeMoteur();
    };

    const arreter = () => {
        // L'intention d'abord : `onend` la lira pour savoir s'il doit
        // relancer. L'inverse relancerait le moteur qu'on vient d'arrêter.
        voulue = false;
        enEcoute.value = false;
        transcriptionPartielle.value = '';
        couperLeMinuteur();

        moteur?.stop();
    };

    const basculer = () => (enEcoute.value ? arreter() : demarrer());

    onUnmounted(() => {
        // Quitter la page micro ouvert laisserait l'indicateur
        // d'enregistrement allumé dans le navigateur.
        voulue = false;
        couperLeMinuteur();
        moteur?.abort();
    });

    return {
        supportee,
        enEcoute,
        transcriptionPartielle,
        erreur,
        demarrer,
        arreter,
        basculer,
    };
}
