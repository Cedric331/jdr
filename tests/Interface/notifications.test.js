import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import ChoixDeNotifications from '@/Components/ChoixDeNotifications.vue';
import ClocheDeNotifications from '@/Components/Jeu/ClocheDeNotifications.vue';
import PreferencesNotifications from '@/Pages/Profile/Partials/PreferencesNotifications.vue';

/**
 * Chacun choisit les courriels qu'il recoit (7 decembre 2026) : le
 * compte donne la regle generale, la cloche de chaque carte du registre
 * l'affine. Tout est coche par defaut, et ce qui est coupe au compte ne
 * se rallume pas depuis une table.
 */
vi.mock('axios', () => ({
    default: { patch: vi.fn(() => Promise.resolve({ status: 204 })) },
}));

import axios from 'axios';

globalThis.route = (nom, p) => `/${nom}/${p}`;

const FAMILLES = [
    { cle: 'lancement', libelle: 'Le récit commence', aide: 'À l’ouverture.' },
    { cle: 'relance', libelle: 'La table vous attend', aide: 'Au bout d’un jour.' },
    { cle: 'fin', libelle: "L'histoire est close", aide: 'À l’épilogue.' },
    { cle: 'table', libelle: 'Les mouvements de la table', aide: 'Arrivées.' },
];

const PARTIE = {
    id: 1,
    slug: 'la-compagnie-du-val',
    titre: 'La Compagnie du Val',
    notifications: { lancement: true, relance: true, fin: true, table: true },
};

const monterLaCloche = (options = {}) =>
    mount(ClocheDeNotifications, {
        props: {
            partie: PARTIE,
            familles: FAMILLES,
            choixDuCompte: {},
            ...options,
        },
        global: { mocks: { route: globalThis.route } },
    });

describe('les préférences de notification', () => {
    beforeEach(() => vi.clearAllMocks());

    // La modale est téléportée dans le `body`, comme les autres panneaux.
    afterEach(() => document.body.replaceChildren());

    it('coche tout ce que le serveur n a pas refusé', () => {
        const liste = mount(ChoixDeNotifications, {
            props: { familles: FAMILLES, modelValue: { relance: false } },
        });

        const cases = liste.findAll('input[type=checkbox]');

        expect(cases).toHaveLength(4);
        // Une famille absente du réglage vaut COCHÉE : rejoindre une
        // table ne doit demander aucun geste pour être prévenu.
        expect(cases[0].element.checked).toBe(true);
        expect(cases[1].element.checked).toBe(false);
    });

    it('ouvre la cloche sur les quatre familles de la table', async () => {
        const cloche = monterLaCloche();

        await cloche.get('button').trigger('click');
        await flushPromises();

        expect(document.body.textContent).toContain('La Compagnie du Val');
        expect(document.body.textContent).toContain('Le récit commence');
        expect(document.body.querySelectorAll('input[type=checkbox]')).toHaveLength(4);
    });

    it('enregistre le décochage sans recharger la page', async () => {
        const cloche = monterLaCloche();

        await cloche.get('button').trigger('click');
        await flushPromises();

        const relance = document.body.querySelectorAll('input[type=checkbox]')[1];
        relance.checked = false;
        relance.dispatchEvent(new Event('change'));

        await flushPromises();

        expect(axios.patch).toHaveBeenCalledTimes(1);
        expect(axios.patch.mock.calls[0][1]).toEqual({
            notifications: expect.objectContaining({ relance: false }),
        });
    });

    it('barre la cloche quand une famille est coupée', async () => {
        const cloche = monterLaCloche({
            partie: { ...PARTIE, notifications: { ...PARTIE.notifications, fin: false } },
        });

        // Le trait barré n'existe que dans ce cas : on voit d'un coup
        // d'œil, sur le registre entier, quelle table n'écrira pas.
        expect(cloche.html()).toContain('M3 3l18 18');

        const entiere = monterLaCloche();
        expect(entiere.html()).not.toContain('M3 3l18 18');
    });

    it('regle le compte entier depuis le profil, et dit ce qui ne se coupe pas', async () => {
        const panneau = mount(PreferencesNotifications, {
            props: {
                familles: FAMILLES,
                choix: { lancement: true, relance: true, fin: true, table: true },
                incompressibles: ['Les courriels qui protègent votre compte.'],
            },
            global: { mocks: { route: globalThis.route } },
        });

        expect(panneau.text()).toContain("Ce qu'on vous écrit");
        expect(panneau.text()).toContain('Ce qui partira toujours');
        expect(panneau.text()).toContain(
            'Les courriels qui protègent votre compte.',
        );

        const fin = panneau.findAll('input[type=checkbox]')[2];
        await fin.setValue(false);
        await flushPromises();

        expect(axios.patch).toHaveBeenCalledTimes(1);
        expect(axios.patch.mock.calls[0][1]).toEqual({
            notifications: expect.objectContaining({ fin: false }),
        });
    });

    it('verrouille ce que le compte a coupé, et le dit', async () => {
        const cloche = monterLaCloche({ choixDuCompte: { relance: false } });

        await cloche.get('button').trigger('click');
        await flushPromises();

        const cases = document.body.querySelectorAll('input[type=checkbox]');

        expect(cases[1].disabled).toBe(true);
        expect(document.body.textContent).toContain(
            'Coupé pour toutes vos parties',
        );
    });
});
