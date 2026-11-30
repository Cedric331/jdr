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
 * LE MICRO RESTE OUVERT JUSQU'AU SECOND CLIC. C'est le point important de
 * ce fichier, et il demande plus que `continuous = true` : même ainsi,
 * Chrome coupe la reconnaissance après quelques secondes de silence et
 * émet `onend`. Quelqu'un qui s'interrompt pour réfléchir se retrouvait
 * donc à devoir recliquer. On distingue donc l'INTENTION du joueur —
 * `voulue` — de l'état réel du moteur, et on relance tant que l'intention
 * tient.
 *
 * Tous les navigateurs ne la proposent pas. Le repli est silencieux :
 * `supportee` vaut faux, le bouton ne s'affiche pas, et la saisie au
 * clavier reste la seule voie — rien ne casse.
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
     * Si le moteur refuse de repartir — micro débranché, onglet en
     * arrière-plan — relancer en boucle ferait tourner le processeur pour
     * rien. Au bout de quelques échecs rapprochés, on rend la main.
     */
    let echecsConsecutifs = 0;
    let dernierDemarrage = 0;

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

            if (code === 'not-allowed' || code === 'service-not-allowed') {
                voulue = false;
                enEcoute.value = false;
                erreur.value =
                    'Le micro est bloqué. Autorisez-le dans votre navigateur.';

                return;
            }

            // `audio-capture` : pas de micro branché. Le reste est
            // transitoire, la relance s'en charge.
            if (code === 'audio-capture') {
                voulue = false;
                enEcoute.value = false;
                erreur.value = 'Aucun micro détecté.';
            }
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

        erreur.value = null;
        echecsConsecutifs = 0;
        voulue = true;

        lancerLeMoteur();
    };

    const arreter = () => {
        // L'intention d'abord : `onend` la lira pour savoir s'il doit
        // relancer. L'inverse relancerait le moteur qu'on vient d'arrêter.
        voulue = false;
        enEcoute.value = false;
        transcriptionPartielle.value = '';

        moteur?.stop();
    };

    const basculer = () => (enEcoute.value ? arreter() : demarrer());

    onUnmounted(() => {
        // Quitter la page micro ouvert laisserait l'indicateur
        // d'enregistrement allumé dans le navigateur.
        voulue = false;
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
