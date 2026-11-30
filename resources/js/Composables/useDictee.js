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

    const creer = () => {
        const instance = new Reconnaissance();

        instance.lang = langue;
        // On s'arrête à la fin de la phrase : le joueur garde la main, et
        // un micro ouvert en permanence capterait la conversation de table.
        instance.continuous = false;
        // Le texte provisoire s'affiche pendant qu'il parle : sans lui, la
        // dictée donne l'impression de ne rien faire.
        instance.interimResults = true;
        instance.maxAlternatives = 1;

        instance.onresult = (evenement) => {
            let partiel = '';
            let final = '';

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
            // `aborted` est le cas normal d'un arrêt volontaire : ce n'est
            // pas une erreur à montrer au joueur.
            if (evenement.error === 'aborted') {
                return;
            }

            erreur.value =
                evenement.error === 'not-allowed'
                    ? 'Le micro est bloqué. Autorisez-le dans votre navigateur.'
                    : "La dictée s'est interrompue.";
            enEcoute.value = false;
        };

        instance.onend = () => {
            enEcoute.value = false;
            transcriptionPartielle.value = '';
        };

        return instance;
    };

    const demarrer = () => {
        if (!supportee.value || enEcoute.value) {
            return;
        }

        erreur.value = null;
        moteur = creer();

        try {
            moteur.start();
            enEcoute.value = true;
        } catch {
            // Un double démarrage lève : sans conséquence, on ignore.
            enEcoute.value = false;
        }
    };

    const arreter = () => {
        moteur?.stop();
        enEcoute.value = false;
    };

    const basculer = () => (enEcoute.value ? arreter() : demarrer());

    onUnmounted(() => {
        // Quitter la page micro ouvert laisserait l'indicateur
        // d'enregistrement allumé dans le navigateur.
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

/**
 * Lecture à voix haute de la narration du MJ.
 *
 * Même principe : synthèse native du navigateur, donc gratuite. Éteinte par
 * défaut — on ne déclenche pas du son chez quelqu'un sans qu'il l'ait
 * demandé.
 */
export function useLectureVocale(options = {}) {
    const { langue = 'fr-FR' } = options;

    const supportee = computed(
        () => typeof window !== 'undefined' && 'speechSynthesis' in window,
    );

    const active = ref(
        typeof localStorage !== 'undefined' &&
            localStorage.getItem('jdr.lecture_vocale') === '1',
    );

    const enLecture = ref(false);

    const basculer = () => {
        active.value = !active.value;
        localStorage.setItem('jdr.lecture_vocale', active.value ? '1' : '0');

        if (!active.value) {
            taire();
        }
    };

    const lire = (texte) => {
        if (!supportee.value || !active.value || !texte?.trim()) {
            return;
        }

        // Une narration chasse la précédente : on ne superpose pas deux voix.
        window.speechSynthesis.cancel();

        const enonce = new SpeechSynthesisUtterance(texte);
        enonce.lang = langue;
        enonce.rate = 1.0;
        enonce.onend = () => (enLecture.value = false);

        enLecture.value = true;
        window.speechSynthesis.speak(enonce);
    };

    const taire = () => {
        if (supportee.value) {
            window.speechSynthesis.cancel();
        }
        enLecture.value = false;
    };

    onUnmounted(taire);

    return { supportee, active, enLecture, basculer, lire, taire };
}
