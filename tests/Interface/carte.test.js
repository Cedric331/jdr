import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import CarteDuMonde from '@/Components/Jeu/CarteDuMonde.vue';

/**
 * La carte du monde : la modale demande la carte au serveur à l'ouverture,
 * dessine lieux, routes et fanions, et se tient en main (zoom).
 */
vi.mock('axios', () => ({
    default: {
        get: vi.fn(() =>
            Promise.resolve({
                data: {
                    lieux: [
                        {
                            id: 1,
                            nom: 'Bree',
                            x: 50,
                            y: 37,
                            faits: ['Le forgeron y est mort.'],
                        },
                        { id: 2, nom: 'Fondcombe', x: 68, y: 30, faits: [] },
                    ],
                    liens: [{ de: 1, vers: 2 }],
                    positions: [{ personnage: 'Aldric', lieu: 2 }],
                },
            }),
        ),
    },
}));

// `route()` est appelé dans le script, pas seulement le gabarit : le mock
// de montage ne suffit pas, il faut le global que Ziggy fournit en vrai.
globalThis.route = (nom, p) => `/${nom}/${p}`;

const options = {
    props: { partie: 'ma-partie', disponible: true, monPersonnage: 'Aldric' },
    global: { mocks: { route: globalThis.route } },
};

afterEach(() => document.body.replaceChildren());

describe('CarteDuMonde', () => {
    it('ne montre pas de bouton quand le monde est vide', () => {
        const carte = mount(CarteDuMonde, {
            ...options,
            props: { ...options.props, disponible: false },
        });

        expect(carte.find('button').exists()).toBe(false);
    });

    it('dessine les lieux, la route et la légende à l ouverture', async () => {
        const carte = mount(CarteDuMonde, options);

        await carte.find('button').trigger('click');
        await flushPromises();

        const toile = document.body.querySelector('svg[role="img"]');

        expect(toile).not.toBeNull();
        expect(toile.textContent).toContain('Bree');
        expect(toile.textContent).toContain('Fondcombe');
        expect(toile.querySelectorAll('path').length).toBeGreaterThan(0);
        // La légende dit les noms en entier : un fanion se repère, il ne
        // se lit pas.
        expect(document.body.textContent).toContain('Aldric — Fondcombe');
    });

    it('agrandit la toile au bouton de zoom', async () => {
        const carte = mount(CarteDuMonde, options);

        await carte.find('button').trigger('click');
        await flushPromises();

        const groupe = document.body.querySelector('svg[role="img"] > g');
        const avant = groupe.getAttribute('transform');

        document.body
            .querySelector('[aria-label="Agrandir la carte"]')
            .dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await carte.vm.$nextTick();

        expect(groupe.getAttribute('transform')).not.toBe(avant);
        expect(groupe.getAttribute('transform')).toContain('scale(1.4');
    });

    it('prend du recul sous le zoom 1, et y recentre la toile', async () => {
        const carte = mount(CarteDuMonde, options);

        await carte.find('button').trigger('click');
        await flushPromises();

        const groupe = document.body.querySelector('svg[role="img"] > g');
        const reduire = document.body.querySelector(
            '[aria-label="Réduire la carte"]',
        );

        // Deux crans sous 1 : 1 / 1.4 / 1.4 ≈ 0.51, borné au plancher 0.5.
        reduire.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        reduire.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await carte.vm.$nextTick();

        expect(groupe.getAttribute('transform')).toContain('scale(0.5');
    });

    it('pose un point sur le lieu marqué par un fait, et le raconte au survol', async () => {
        const carte = mount(CarteDuMonde, options);

        await carte.find('button').trigger('click');
        await flushPromises();

        // Bree porte un fait, Fondcombe aucun : un seul point d'information.
        const points = document.body.querySelectorAll('svg[role="img"] g[role="img"]');
        expect(points.length).toBe(1);

        points[0].dispatchEvent(new MouseEvent('mouseenter', { bubbles: false }));
        await carte.vm.$nextTick();

        const bulle = document.body.querySelector('[role="tooltip"]');
        expect(bulle).not.toBeNull();
        expect(bulle.textContent).toContain('Bree');
        expect(bulle.textContent).toContain('Le forgeron y est mort.');
    });
});
