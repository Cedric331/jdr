import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { reactive } from 'vue';

/**
 * CES TESTS EXISTENT POUR DEUX DEMANDES DU 8 DÉCEMBRE 2026, et aucune
 * n'est visible d'un test PHP.
 *
 * La dictée restait ouverte après l'envoi, et pour toujours dans le
 * silence : envoyé veut dire que la phrase est finie, et quinze secondes
 * sans un mot font tomber l'intention. Et le canal privé ne se voyait
 * pas : Cédric écrivait au MJ en croyant parler à la table. Le bouton dit
 * désormais le destinataire, le fond du champ change avec le canal, et le
 * canal retombe en public à la validation.
 */

// Inertia est moqué : le composeur poste par useForm/router, et ces tests
// ne vérifient que le comportement de l'écran.
vi.mock('@inertiajs/vue3', () => ({
    useForm: (donnees) =>
        reactive({
            ...donnees,
            errors: {},
            processing: false,
            post: (_url, options = {}) => {
                options.onSuccess?.();
            },
            reset(champ) {
                this[champ] = '';
            },
        }),
    router: { post: vi.fn() },
    usePage: () => ({ props: { auth: { user: { id: 1 } } } }),
}));

import TurnComposer from '@/Components/Jeu/TurnComposer.vue';

globalThis.route = (nom, p) => `/${nom}/${p}`;

/** Le faux moteur de reconnaissance : jsdom n'en fournit aucun. */
const instances = [];

class FausseReconnaissance {
    constructor() {
        instances.push(this);
        this.demarree = false;
        this.arretee = false;
    }

    start() {
        this.demarree = true;
    }

    stop() {
        this.arretee = true;
        this.onend?.();
    }

    abort() {
        this.arretee = true;
    }
}

/** Une parole reconnue, provisoire ou finale. */
const parler = (instance, texte, finale = false) =>
    instance.onresult?.({
        resultIndex: 0,
        results: [
            Object.assign([{ transcript: texte }], { isFinal: finale }),
        ],
    });

const monter = () =>
    mount(TurnComposer, {
        props: {
            partie: { slug: 'essai', enMiseEnPlace: false },
            tour: {
                id: 1,
                statut: 'ouvert',
                monStatut: 'en_attente',
                table: [],
                jAiEcrit: false,
            },
            aUneFiche: true,
            monStatut: 'vivant',
            joueurs: [{ id: 1 }, { id: 2 }],
        },
        global: {
            mocks: { route: globalThis.route },
            stubs: {
                TableDuTour: true,
                DeQuiRoule: true,
                ModaleDeConfirmation: true,
            },
        },
    });

const boutonMicro = (ecran) =>
    ecran.findAll('button').find((b) => (b.attributes('title') ?? '').includes('Dicter'));

beforeEach(() => {
    vi.useFakeTimers();
    instances.length = 0;
    window.SpeechRecognition = FausseReconnaissance;
});

afterEach(() => {
    vi.useRealTimers();
    delete window.SpeechRecognition;
});

describe('le canal se voit', () => {
    it('nomme le destinataire sur le bouton et teinte le champ par canal', async () => {
        const ecran = monter();

        expect(ecran.find('button[type="submit"]').text()).toBe(
            'Envoyer à la table',
        );

        const ongletPrive = ecran
            .findAll('button')
            .find((b) => b.text() === 'Privé au MJ');
        await ongletPrive.trigger('click');

        expect(ecran.find('button[type="submit"]').text()).toBe('Envoyer au MJ');
        expect(ecran.find('textarea').classes().join(' ')).toContain('laiton');

        const ongletMessagerie = ecran
            .findAll('button')
            .find((b) => b.text() === 'Messagerie');
        await ongletMessagerie.trigger('click');

        expect(ecran.find('button[type="submit"]').text()).toBe(
            'Envoyer aux joueurs',
        );
        expect(ecran.find('textarea').classes().join(' ')).toContain('lierre');
    });

    it('retombe en public quand le tour est validé', async () => {
        const ecran = monter();

        await ecran
            .findAll('button')
            .find((b) => b.text() === 'Privé au MJ')
            .trigger('click');

        expect(ecran.vm.form.canal).toBe('prive_mj');

        // Le voisin valide, puis moi : le serveur renvoie mon statut.
        await ecran.setProps({
            tour: {
                id: 1,
                statut: 'ouvert',
                monStatut: 'valide',
                table: [],
                jAiEcrit: true,
            },
        });

        expect(ecran.vm.form.canal).toBe('public');
    });
});

describe('la dictée se ferme toute seule', () => {
    it('referme le micro à l’envoi du message', async () => {
        const ecran = monter();

        await boutonMicro(ecran).trigger('click');
        expect(ecran.text()).toContain('Je vous écoute');

        const moteur = instances.at(-1);
        parler(moteur, 'Je pousse la porte.', true);
        await ecran.vm.$nextTick();

        await ecran.find('form').trigger('submit');
        await ecran.vm.$nextTick();

        // Envoyé veut dire que la phrase est finie.
        expect(moteur.arretee).toBe(true);
        expect(ecran.text()).not.toContain('Je vous écoute');
    });

    it('tombe après quinze secondes sans un mot, jamais sur un simple redémarrage', async () => {
        const ecran = monter();

        await boutonMicro(ecran).trigger('click');
        const moteur = instances.at(-1);

        // À dix secondes, une parole reconnue : le silence repart de zéro.
        vi.advanceTimersByTime(10000);
        parler(moteur, 'Je longe le mur', false);

        // Le cycle onend → relance de Chrome se produit PENDANT le
        // silence : il ne doit PAS réarmer le minuteur.
        vi.advanceTimersByTime(1000);
        moteur.onend?.();

        vi.advanceTimersByTime(9000);
        await ecran.vm.$nextTick();
        expect(ecran.text()).toContain('Je vous écoute');

        // Quinze secondes après le dernier mot, l'intention tombe.
        vi.advanceTimersByTime(5000);
        await ecran.vm.$nextTick();

        expect(ecran.text()).not.toContain('Je vous écoute');
    });
});
