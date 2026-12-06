import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import CroquisDeMelee from '@/Components/Jeu/CroquisDeMelee.vue';

/**
 * Le croquis de mêlée : dessiné depuis ce que le serveur sait déjà, il ne
 * demande pas un token au MJ. Ce qui doit tenir : un trait par engagement,
 * les tombés hors du dessin, et les rôdeurs dits en mots.
 */
describe('CroquisDeMelee', () => {
    const adversaires = [
        { nom: 'Orc balafré', pv: 8, pv_max: 12, au_contact_de: 'Aldric' },
        { nom: 'Orc chef', pv: 20, pv_max: 20, au_contact_de: 'Aldric' },
        { nom: 'Loup gris', pv: 6, au_contact_de: 'Brenna' },
        { nom: 'Orc tombé', pv: 0, pv_max: 12, au_contact_de: 'Brenna' },
        { nom: 'Archer', pv: 9 },
    ];

    it('dessine un trait par engagement, et ignore les tombés', () => {
        const croquis = mount(CroquisDeMelee, {
            props: { adversaires, monPersonnage: 'Aldric' },
        });

        // Trois engagements vivants : deux sur Aldric, un sur Brenna.
        expect(croquis.findAll('path').length).toBe(3);
        expect(croquis.text()).toContain('Aldric');
        expect(croquis.text()).toContain('Brenna');
        expect(croquis.text()).not.toContain('Orc tombé');
    });

    it('nomme en retrait celui qui n engage personne', () => {
        const croquis = mount(CroquisDeMelee, {
            props: { adversaires },
        });

        expect(croquis.text()).toContain('En retrait : Archer');
    });

    it('ne dessine rien sans engagement', () => {
        const croquis = mount(CroquisDeMelee, {
            props: { adversaires: [{ nom: 'Archer', pv: 9 }] },
        });

        expect(croquis.find('svg').exists()).toBe(false);
    });

    it('decoupe une cible double sans rien inventer', () => {
        const croquis = mount(CroquisDeMelee, {
            props: {
                adversaires: [
                    { nom: 'Troll', pv: 30, au_contact_de: 'Aldric et Brenna' },
                ],
            },
        });

        expect(croquis.findAll('path').length).toBe(2);
    });
});
