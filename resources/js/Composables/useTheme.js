import { computed, ref } from 'vue';

const CLE = 'jdr.theme';

/** `clair`, `sombre`, ou `systeme` pour suivre les reglages de l'appareil. */
const choix = ref(localStorage.getItem(CLE) ?? 'systeme');

const media =
    typeof window !== 'undefined' && window.matchMedia
        ? window.matchMedia('(prefers-color-scheme: dark)')
        : null;

const systemeEstSombre = ref(media?.matches ?? false);

media?.addEventListener('change', (e) => (systemeEstSombre.value = e.matches));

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
    };

    const basculer = () => definir(sombre.value ? 'clair' : 'sombre');

    return { choix, sombre, definir, basculer };
}
