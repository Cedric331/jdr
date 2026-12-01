import { ref } from 'vue';

/**
 * Demander confirmation sans quitter le jeu.
 *
 * `window.confirm` était commode et coûtait cher : il affiche le nom de
 * domaine, impose la typographie du système, bloque tout le navigateur, et
 * surtout il sort le joueur de la fiction au moment précis où on lui demande
 * de s'engager. Une table ne pose pas ses questions dans une fenêtre grise.
 *
 * Il rendait aussi deux services réels qu'il fallait rendre à notre tour :
 * la réponse est une valeur qu'on attend, et l'appelant n'a rien à gérer.
 * D'où une promesse, et non un événement : le code qui demande reste écrit
 * dans l'ordre où on le lit.
 *
 *     const ok = await confirmation.demander({ titre: '…', danger: true });
 *     if (!ok) return;
 */
export function useConfirmation() {
    const ouverte = ref(false);
    const options = ref({});

    let resoudre = null;

    /**
     * @param {{titre: string, texte?: string, detail?: string,
     *          action?: string, danger?: boolean}} demande
     * @returns {Promise<boolean>}
     */
    const demander = (demande) => {
        // Une demande qui en écrase une autre laisserait la première en
        // suspens pour toujours, et le code qui l'attendait avec elle.
        repondre(false);

        options.value = demande;
        ouverte.value = true;

        return new Promise((r) => {
            resoudre = r;
        });
    };

    const repondre = (reponse) => {
        if (!resoudre) return;

        ouverte.value = false;
        resoudre(reponse);
        resoudre = null;
    };

    return { ouverte, options, demander, repondre };
}
