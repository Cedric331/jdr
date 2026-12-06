import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import FinDePartie from '@/Components/Jeu/FinDePartie.vue';

/**
 * Le bandeau de fin de partie. Il a cassé une fois le build entier : un
 * bloc inséré entre le v-if et son v-else-if rompait la chaîne, et seule
 * la compilation du composant le voyait. Le monter suffit à le garantir.
 */
globalThis.route = (nom, p) => `/${nom}/${p}`;

const options = (chronique) => ({
    props: { partie: { slug: 'ma-partie' }, chronique },
    global: { mocks: { route: globalThis.route } },
});

describe('FinDePartie', () => {
    it('propose le livre et l export quand rien n est a confirmer', () => {
        const bandeau = mount(FinDePartie, options(null));

        expect(bandeau.text()).toContain('Relier le livre de la campagne');
        expect(bandeau.text()).toContain('Exporter mes données');
        expect(bandeau.text()).toContain('Cette partie est close.');
    });

    it('garde les liens du souvenir sous la Chronique a confirmer', () => {
        const bandeau = mount(
            FinDePartie,
            options({
                nom: 'Thorra',
                faits: 'A tenu le pont.',
                changements: null,
                sort: 'morte',
                confirmee: false,
            }),
        );

        expect(bandeau.text()).toContain('Inscrire à la Chronique');
        expect(bandeau.text()).toContain('Relier le livre de la campagne');
    });
});
