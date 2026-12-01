<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * Le carnet du joueur.
 *
 * Personnel : ni les autres joueurs, ni le maître du jeu, ni l'IA n'y ont
 * accès. C'est là qu'on note le nom d'un aubergiste ou un soupçon qu'on ne
 * veut pas dire à voix haute.
 *
 * Il s'enregistre seul. Un carnet qui demande de cliquer sur « Enregistrer »
 * est un carnet qu'on perd : au milieu d'une partie, personne n'y pense.
 */
const props = defineProps({
    partie: { type: String, required: true },
    contenu: { type: String, default: '' },
});

/** Assez pour une séance, pas assez pour un roman. Le serveur borne aussi. */
const MAX = 20000;

/**
 * On n'enregistre qu'à la pause de frappe.
 *
 * Un appel par caractère saturerait le quota pour rien : personne d'autre
 * ne lit ce texte, rien ne presse.
 */
const DELAI = 1200;

const texte = ref(props.contenu);
const etat = ref('repos');
const enregistreA = ref(null);

let dernierEnvoye = props.contenu;
let minuteur = null;

const restant = computed(() => MAX - texte.value.length);

const enregistrer = async () => {
    if (minuteur) {
        clearTimeout(minuteur);
        minuteur = null;
    }

    const envoi = texte.value;

    if (envoi === dernierEnvoye) return;

    etat.value = 'encours';

    try {
        const { data } = await window.axios.put(
            route('parties.notes', props.partie),
            { contenu: envoi },
        );

        // Ce qui compte est ce qui est PARTI, pas ce qui est affiché : le
        // joueur a pu continuer à écrire pendant l'aller-retour.
        dernierEnvoye = envoi;
        enregistreA.value = data.enregistreA;
        etat.value = texte.value === envoi ? 'enregistre' : 'repos';
    } catch {
        etat.value = 'erreur';
    }
};

watch(texte, () => {
    etat.value = 'repos';

    if (minuteur) clearTimeout(minuteur);

    minuteur = setTimeout(enregistrer, DELAI);
});

/**
 * Un onglet qu'on ferme ne laisse pas le temps d'une sauvegarde différée.
 *
 * `visibilitychange` est le seul événement sur lequel on puisse compter :
 * `beforeunload` ne se déclenche pas sur mobile.
 */
const siOnPart = () => {
    if (document.visibilityState === 'hidden') enregistrer();
};

onMounted(() => document.addEventListener('visibilitychange', siOnPart));

onBeforeUnmount(() => {
    document.removeEventListener('visibilitychange', siOnPart);

    if (minuteur) clearTimeout(minuteur);
});

const heure = (iso) =>
    new Date(iso).toLocaleTimeString('fr-FR', {
        hour: '2-digit',
        minute: '2-digit',
    });
</script>

<template>
    <div class="flex h-full flex-col p-4">
        <p class="text-xs leading-relaxed text-stone-500 dark:text-stone-400">
            Vos notes, pour vous seul. Ni les autres joueurs ni le maître du jeu
            ne les lisent, et elles ne sont jamais envoyées à l'IA.
        </p>

        <textarea
            v-model="texte"
            :maxlength="MAX"
            class="texte-action defilement-discret mt-3 min-h-[14rem] flex-1 resize-none rounded-md border-parchemin-200 bg-parchemin-50 leading-relaxed text-stone-800 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:border-encre-700 dark:bg-encre-900 dark:text-stone-200"
            placeholder="Le forgeron a détourné le regard quand on a parlé du puits…"
            aria-label="Mes notes de partie"
            @blur="enregistrer"
        ></textarea>

        <div
            class="mt-2 flex items-baseline justify-between gap-2 text-xs text-stone-400 dark:text-stone-500"
        >
            <span v-if="etat === 'encours'">Enregistrement…</span>
            <span
                v-else-if="etat === 'erreur'"
                class="text-amber-700 dark:text-amber-400"
            >
                Enregistrement impossible. Le texte reste à l'écran, réessayez.
            </span>
            <span v-else-if="enregistreA">
                Enregistré à {{ heure(enregistreA) }}
            </span>
            <span v-else>Enregistré automatiquement</span>

            <!-- Le compte ne s'affiche qu'à l'approche de la limite : le
                 reste du temps, il ne ferait que du bruit. -->
            <span v-if="restant < 1000" class="font-mono">
                {{ restant }}
            </span>
        </div>
    </div>
</template>
