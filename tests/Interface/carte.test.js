import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import CarteDuMonde from '@/Components/Jeu/CarteDuMonde.vue';

/**
 * La carte du monde : la modale demande la carte au serveur à l'ouverture,
 * dessine lieux, routes et fanions, se tient en main (zoom), et depuis le
 * 8 décembre 2026 elle RACONTE : ouverture centrée sur son fanion, lieux
 * foulés ou d'ouï-dire, routes parcourues ou racontées, et l'infobulle
 * d'un lieu cite le journal, les faits datés et les quêtes ouvertes.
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
                            faits: ['Jour 3 : Le forgeron y est mort.'],
                            description:
                                'Une bourgade de palissades au croisement des routes.',
                            visite: true,
                        },
                        {
                            id: 2,
                            nom: 'Fondcombe',
                            x: 68,
                            y: 30,
                            faits: [],
                            description: null,
                            visite: true,
                        },
                        {
                            id: 3,
                            nom: 'Moria',
                            x: 30,
                            y: 20,
                            faits: [],
                            description: null,
                            visite: false,
                        },
                    ],
                    liens: [
                        { de: 1, vers: 2, parcourue: true },
                        { de: 1, vers: 3, parcourue: false },
                    ],
                    positions: [{ personnage: 'Aldric', lieu: 2 }],
                    quetes: [{ lieu: 1, titre: 'Retrouver le vieux Tom' }],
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

const ouvrir = async () => {
    const carte = mount(CarteDuMonde, options);

    await carte.find('button').trigger('click');
    await flushPromises();

    return carte;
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

    it('dessine les lieux, les routes et la légende à l ouverture', async () => {
        await ouvrir();

        const toile = document.body.querySelector('svg[role="img"]');

        expect(toile).not.toBeNull();
        expect(toile.textContent).toContain('Bree');
        expect(toile.textContent).toContain('Fondcombe');
        expect(toile.querySelectorAll('path').length).toBeGreaterThan(0);
        // La légende dit les noms en entier : un fanion se repère, il ne
        // se lit pas.
        expect(document.body.textContent).toContain('Aldric — Fondcombe');
    });

    it('s ouvre centrée sur mon fanion, et le bouton y ramène', async () => {
        await ouvrir();

        const groupe = document.body.querySelector('svg[role="img"] > g');

        // « Vous êtes ici » : on ouvre la carte pour se situer, elle
        // répond avant qu'on la fasse défiler.
        expect(groupe.getAttribute('transform')).toContain('scale(1.8');
        expect(
            document.body.querySelector(
                '[aria-label="Me retrouver sur la carte"]',
            ),
        ).not.toBeNull();
    });

    it('agrandit la toile au bouton de zoom', async () => {
        const carte = await ouvrir();

        const groupe = document.body.querySelector('svg[role="img"] > g');
        const avant = groupe.getAttribute('transform');

        document.body
            .querySelector('[aria-label="Agrandir la carte"]')
            .dispatchEvent(new MouseEvent('click', { bubbles: true }));
        await carte.vm.$nextTick();

        // 1.8 à l'ouverture (centrée sur le fanion), × 1.4 au clic.
        expect(groupe.getAttribute('transform')).not.toBe(avant);
        expect(groupe.getAttribute('transform')).toContain('scale(2.5');
    });

    it('prend du recul sous le zoom 1, et y recentre la toile', async () => {
        const carte = await ouvrir();

        const groupe = document.body.querySelector('svg[role="img"] > g');
        const reduire = document.body.querySelector(
            '[aria-label="Réduire la carte"]',
        );

        // Quatre crans depuis 1.8 : 1.8 / 1.4⁴ ≈ 0.47, borné au plancher.
        for (let i = 0; i < 4; i++) {
            reduire.dispatchEvent(new MouseEvent('click', { bubbles: true }));
        }
        await carte.vm.$nextTick();

        expect(groupe.getAttribute('transform')).toContain('scale(0.5');
    });

    it('distingue la route parcourue de la route racontée, et le lieu foulé de l ouï-dire', async () => {
        await ouvrir();

        const parcourue = document.body.querySelector('path[data-parcourue="oui"]');
        const racontee = document.body.querySelector('path[data-parcourue="non"]');

        // Parcourue : trait plein. Racontée : les pointillés d'origine.
        expect(parcourue.getAttribute('stroke-dasharray')).toBeNull();
        expect(racontee.getAttribute('stroke-dasharray')).toBe('0.01 6');

        // Moria n'a jamais été foulée : plus pâle, contour tireté.
        const moria = document.body.querySelector('g[data-lieu="Moria"]');
        expect(moria.getAttribute('class')).toContain('opacity-60');
        expect(
            moria.querySelectorAll('circle')[1].getAttribute('stroke-dasharray'),
        ).toBe('3 3');
    });

    it('raconte le lieu au survol : journal, faits datés, quêtes ouvertes', async () => {
        const carte = await ouvrir();

        const bree = document.body.querySelector('g[data-lieu="Bree"]');

        // Le point de cire (fait) et le losange de laiton (quête ouverte).
        expect(bree.querySelector('[data-point="fait"]')).not.toBeNull();
        expect(bree.querySelector('[data-point="quete"]')).not.toBeNull();

        bree.dispatchEvent(new MouseEvent('mouseenter', { bubbles: false }));
        await carte.vm.$nextTick();

        const bulle = document.body.querySelector('[role="tooltip"]');
        expect(bulle).not.toBeNull();
        expect(bulle.textContent).toContain('Bree');
        expect(bulle.textContent).toContain(
            'Une bourgade de palissades au croisement des routes.',
        );
        expect(bulle.textContent).toContain('Jour 3 : Le forgeron y est mort.');
        expect(bulle.textContent).toContain('Retrouver le vieux Tom');
    });

    it('ne pose aucune infobulle sur un lieu qui n a rien à dire', async () => {
        const carte = await ouvrir();

        const fondcombe = document.body.querySelector('g[data-lieu="Fondcombe"]');

        expect(fondcombe.getAttribute('role')).toBeNull();

        fondcombe.dispatchEvent(new MouseEvent('mouseenter', { bubbles: false }));
        await carte.vm.$nextTick();

        // Mieux vaut rien qu'une bulle vide.
        expect(document.body.querySelector('[role="tooltip"]')).toBeNull();
    });
});
