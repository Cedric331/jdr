import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { ref } from 'vue';
import AvisAmbiance from '@/Components/Jeu/AvisAmbiance.vue';
import LecteurDAmbiance from '@/Components/Jeu/LecteurDAmbiance.vue';
import {
    VOLUME_PAR_DEFAUT,
    useAmbiance,
} from '@/Composables/useAmbiance';
import { usePartieStore } from '@/Stores/partie';

/**
 * L'ambiance sonore, telle que Cedric l'a arbitree le 7 decembre 2026 :
 * le MJ pose le decor, il tourne en boucle, et le joueur reste maitre de
 * l'ecouter. Muette par defaut, basse par defaut, et annoncee par un avis
 * qui la nomme, sans quoi personne ne saurait qu'elle existe.
 */
globalThis.route = (nom, p) => `/${nom}/${p}`;

const monter = (composant) =>
    mount(composant, { global: { mocks: { route: globalThis.route } } });

describe("l'ambiance sonore", () => {
    beforeEach(() => {
        setActivePinia(createPinia());
        localStorage.clear();

        const { active, volume } = useAmbiance();
        active.value = false;
        volume.value = VOLUME_PAR_DEFAUT;
    });

    // Les panneaux sont teleportes dans le `body` : sans menage, le texte
    // d'un test se lirait dans le suivant.
    afterEach(() => document.body.replaceChildren());

    it('se tait par defaut, et a un volume de fond', () => {
        const { active, volume } = useAmbiance();

        expect(active.value).toBe(false);
        // Un filet de son derriere le recit : il ne doit couvrir ni la
        // voix du MJ ni la lecture.
        expect(volume.value).toBeLessThanOrEqual(0.2);
    });

    it('nomme le decor en cours et ne joue rien sans le choix du joueur', async () => {
        const store = usePartieStore();
        store.ambiance = 'Pluie sur la lande';

        const lecteur = monter(LecteurDAmbiance);
        await lecteur.get('button').trigger('click');
        await flushPromises();

        // Le panneau est teleporte dans le `body`, comme les autres
        // modales de reglages : c'est la qu'il faut le lire.
        expect(document.body.textContent).toContain('Pluie sur la lande');

        const ecouter = document.body.querySelector('input[type=checkbox]');
        expect(ecouter.checked).toBe(false);

        // Le volume ne se regle pas tant qu'on n'ecoute pas : un curseur
        // vivant sur un son muet ne promet rien de vrai.
        expect(document.body.querySelector('input[type=range]').disabled).toBe(
            true,
        );
    });

    it('annonce le decor pose par le MJ, en le nommant', async () => {
        const store = usePartieStore();
        const avis = monter(AvisAmbiance);

        // Au premier rendu, le decor en cours n'est pas une nouvelle.
        expect(avis.text()).not.toContain('Ambiance');

        store.ambiance = 'Orage sur les Hauts';
        await flushPromises();

        expect(avis.text()).toContain('Ambiance sonore');
        expect(avis.text()).toContain('Orage sur les Hauts');
    });

    it("propose d'ecouter a qui ne l'a pas allumee, et le retient", async () => {
        const store = usePartieStore();
        const { active } = useAmbiance();
        const avis = monter(AvisAmbiance);

        store.ambiance = 'Taverne';
        await flushPromises();

        await avis.get('button').trigger('click');

        expect(active.value).toBe(true);
        expect(localStorage.getItem('jdr.ambiance.active')).toBe('1');
    });

    it('ne propose plus rien quand le joueur ecoute deja', async () => {
        const store = usePartieStore();
        const { active } = useAmbiance();
        active.value = true;

        const avis = monter(AvisAmbiance);

        store.ambiance = 'Forêt de nuit';
        await flushPromises();

        expect(avis.text()).toContain('Forêt de nuit');
        expect(avis.find('button').exists()).toBe(false);
    });
});
