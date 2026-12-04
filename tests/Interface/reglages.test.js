import { describe, expect, it, vi, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { ref } from 'vue';
import ReglagesAffichage from '@/Components/Jeu/ReglagesAffichage.vue';
import ReglagesVoix from '@/Components/Jeu/ReglagesVoix.vue';
import SommaireDeLaPartie from '@/Components/Jeu/SommaireDeLaPartie.vue';
import TableDuTour from '@/Components/Jeu/TableDuTour.vue';

/**
 * CES TESTS EXISTENT POUR UN BUG PRECIS, et il est parti en production.
 *
 * Les panneaux de reglages etaient accroches sous leur bouton en
 * `absolute`. Regroupes dans un bloc d'icones portant `overflow-hidden`
 * pour en arrondir les coins, ils se faisaient ROGNER : le panneau
 * s'ouvrait dans une boite de vingt-huit pixels de haut, donc rien a
 * l'ecran. Ni le build ni les 993 tests PHP n'y voyaient quoi que ce soit.
 */

/**
 * Les injections de la salle, reduites a ce que les panneaux leur
 * demandent. Les champs sont derives des templates : un oubli ne passe pas
 * inapercu, il fait echouer le montage, ce qui est le but.
 */
const confortFactice = () => ({
    taille: ref(17),
    tailleMin: 12,
    tailleMax: 28,
    largeurFil: ref('normale'),
    largeurPanneau: ref(380),
    policeRecit: ref('serif'),
    policePanneau: ref('sans'),
    auxValeursParDefaut: ref(true),
    agrandir: vi.fn(),
    reduire: vi.fn(),
    reglerLaLargeurDuPanneau: vi.fn(),
    toutReinitialiser: vi.fn(),
});

const alertesFactices = () => ({
    son: ref(true),
    notification: ref(false),
    notificationsPossibles: ref(true),
    basculerNotification: vi.fn(),
});

const voixFactice = () => ({
    supportee: ref(true),
    auto: ref(false),
    enLecture: ref(false),
    erreur: ref(null),
    serveur: ref(false),
    moteur: ref('navigateur'),
    voix: ref([]),
    nomVoix: ref(null),
    vitesse: ref(1),
    basculerAuto: vi.fn(),
    choisirLaVoix: vi.fn(),
    reglerLaVitesse: vi.fn(),
    essayer: vi.fn(),
    taire: vi.fn(),
});

/**
 * Teleport envoie la modale dans le `body` : sans ce point d'ancrage, le
 * montage echoue et le test rougirait pour une raison qui n'est pas le bug.
 */
beforeEach(() => {
    document.body.innerHTML = '';
});

const monter = (composant, injections) =>
    mount(composant, {
        global: { provide: injections },
        attachTo: document.body,
    });

describe('les panneaux de reglages', () => {
    it("ouvre le confort de lecture au clic, et pas dans une boite rognee", async () => {
        const vue = monter(ReglagesAffichage, {
            confort: confortFactice(),
            alertes: alertesFactices(),
        });

        expect(document.querySelector('[role="dialog"]')).toBeNull();

        await vue.find('button').trigger('click');

        const modale = document.querySelector('[role="dialog"]');

        expect(modale).not.toBeNull();
        expect(modale.textContent).toContain('Confort de lecture');
    });

    it('ouvre la voix au clic', async () => {
        const vue = monter(ReglagesVoix, { voix: voixFactice() });

        await vue.find('button').trigger('click');

        const modale = document.querySelector('[role="dialog"]');

        expect(modale).not.toBeNull();
        expect(modale.textContent).toContain('Lecture à voix haute');
    });

    it('referme sur le bouton de fermeture', async () => {
        const vue = monter(ReglagesVoix, { voix: voixFactice() });

        await vue.find('button').trigger('click');
        await document.querySelector('[aria-label="Fermer"]').click();
        await vue.vm.$nextTick();

        expect(document.querySelector('[role="dialog"]')).toBeNull();
    });
});

describe('le sommaire', () => {
    const sommaire = [
        { numero: 1, titre: 'La route', tours: [1, 2, 3] },
        { numero: 2, titre: null, tours: [4, 5] },
    ];

    it('ouvre la modale et rend un bouton par tour', async () => {
        const vue = mount(SommaireDeLaPartie, {
            props: { sommaire },
            attachTo: document.body,
        });

        await vue.find('button').trigger('click');

        const modale = document.querySelector('[role="dialog"]');

        expect(modale).not.toBeNull();
        expect(modale.querySelectorAll('section')).toHaveLength(2);
    });

    /** Sans scene, pas de bouton : il n'ouvrirait sur rien. */
    it('ne propose rien quand la partie est vide', () => {
        const vue = mount(SommaireDeLaPartie, { props: { sommaire: [] } });

        expect(vue.find('button').exists()).toBe(false);
    });

    it('annonce le tour choisi et se referme', async () => {
        const vue = mount(SommaireDeLaPartie, {
            props: { sommaire },
            attachTo: document.body,
        });

        await vue.find('button').trigger('click');

        const bouton = [...document.querySelectorAll('[role="dialog"] button')]
            .find((b) => b.textContent.trim() === '4');

        await bouton.click();
        await vue.vm.$nextTick();

        expect(vue.emitted('sauter-au-tour')).toEqual([[4]]);
    });
});

describe("l'etat de la table", () => {
    const table = [
        { id: 1, nom: 'Cédric', statut: 'valide' },
        { id: 2, nom: 'Marc', statut: 'en_attente' },
        { id: 3, nom: 'Lou', statut: 'passe' },
    ];

    it('compte ceux qui ont joue, passe compris', () => {
        const vue = mount(TableDuTour, { props: { table, moi: 1 } });

        expect(vue.text()).toContain('2/3');
    });

    /** On se reconnait dans la liste sans chercher son propre nom. */
    it('me nomme « Vous »', () => {
        const vue = mount(TableDuTour, { props: { table, moi: 2 } });

        expect(vue.text()).toContain('Vous');
        expect(vue.text()).not.toContain('Marc');
    });

    /** Seul a sa table, personne n'attend personne. */
    it('se tait quand on joue seul', () => {
        const vue = mount(TableDuTour, {
            props: { table: [table[0]], moi: 1 },
        });

        expect(vue.text()).toBe('');
    });
});
