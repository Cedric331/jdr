import { computed, ref } from 'vue';
import { sauvegarderAuCompte } from '@/Composables/reglagesDuCompte';

const CLE = 'jdr.theme';

/** `clair`, `sombre`, ou `systeme` pour suivre les reglages de l'appareil. */
const choix = ref(localStorage.getItem(CLE) ?? 'systeme');

const media =
    typeof window !== 'undefined' && window.matchMedia
        ? window.matchMedia('(prefers-color-scheme: dark)')
        : null;

const systemeEstSombre = ref(media?.matches ?? false);

media?.addEventListener('change', (e) => (systemeEstSombre.value = e.matches));

// Quand la copie de compte vient d'écraser le navigateur (connexion sur un
// nouvel appareil), l'état du module relit le stockage : sans cela, la
// bascule afficherait l'ancien thème jusqu'au prochain rechargement.
window.addEventListener?.('jdr:reglages-hydrates', () => {
    choix.value = localStorage.getItem(CLE) ?? 'systeme';
});

const sombre = computed(() =>
    choix.value === 'systeme'
        ? systemeEstSombre.value
        : choix.value === 'sombre',
);

/**
 * Applique le theme au document.
 *
 * La classe vit sur <html> et non sur <body> : le fond de page est peint
 * avant que Vue ne soit monte, ce qui evite l'eclair blanc au chargement
 * quand on joue de nuit.
 */
const appliquer = () => {
    document.documentElement.classList.toggle('dark', sombre.value);
};

appliquer();

/**
 * Le thème, partagé par toute l'application.
 *
 * L'état vit au niveau du module et non dans le composable : deux écrans
 * ouverts ne doivent pas diverger, et basculer depuis la salle de jeu doit
 * se voir partout.
 */
export function useTheme() {
    const definir = (valeur) => {
        choix.value = valeur;
        localStorage.setItem(CLE, valeur);
        appliquer();
        // La copie de compte suit : un theme choisi ici se retrouve sur
        // l'autre appareil a la prochaine connexion.
        sauvegarderAuCompte();
    };

    const basculer = () => definir(sombre.value ? 'clair' : 'sombre');

    return { choix, sombre, definir, basculer };
}
