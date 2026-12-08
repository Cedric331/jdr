import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import RecitDuMj from '@/Components/Jeu/RecitDuMj.vue';

/**
 * CE TEST EXISTE POUR UN BUG VU EN PRODUCTION (8 décembre 2026).
 *
 * Le MJ écrit : « Je suis le seul survivant. », dit-il d'une voix basse.
 * L'écran détachait la réplique en bloc, et « , dit-il d'une voix basse. »
 * restait orphelin à la ligne, commençant par une virgule. La règle : une
 * réplique ne prend sa ligne que si elle est SEULE sur la sienne, et c'est
 * le serveur qui le dit (drapeau `seule` des segments). Aucun test PHP ne
 * voit la classe CSS posée : seul un montage réel la voit.
 */
describe('le récit du MJ', () => {
    it('détache en bloc la réplique seule sur sa ligne, et rogne son blanc', () => {
        const ecran = mount(RecitDuMj, {
            props: {
                texte: 'Le garde se fige.\n\n« Personne ne passe. »\n\nIl attend.',
                segments: [
                    { texte: 'Le garde se fige.\n\n', dialogue: false },
                    { texte: '« Personne ne passe. »', dialogue: true, seule: true },
                    { texte: '\n\nIl attend.', dialogue: false },
                ],
            },
        });

        const replique = ecran.find('em');
        expect(replique.classes()).toContain('replique-du-mj');

        // Le blanc de bordure est rogné : la mise en page fait la ligne
        // d'air, la garder en plus doublerait l'espace.
        expect(ecran.text()).toContain('Le garde se fige.« Personne ne passe. »');
    });

    it('laisse dans le fil du texte la réplique enchâssée, incise comprise', () => {
        const ecran = mount(RecitDuMj, {
            props: {
                texte: '« Je suis le seul survivant. », dit-il d’une voix basse.',
                segments: [
                    {
                        texte: '« Je suis le seul survivant. »',
                        dialogue: true,
                        seule: false,
                    },
                    { texte: ', dit-il d’une voix basse.', dialogue: false },
                ],
            },
        });

        const replique = ecran.find('em');
        expect(replique.classes()).not.toContain('replique-du-mj');
        expect(replique.classes()).toContain('replique-en-ligne');
    });

    it('ne rogne pas l’espace qui sépare la phrase de sa réplique enchâssée', () => {
        const ecran = mount(RecitDuMj, {
            props: {
                texte: 'Il se pencha : « Ne montez pas. »',
                segments: [
                    { texte: 'Il se pencha : ', dialogue: false },
                    { texte: '« Ne montez pas. »', dialogue: true, seule: false },
                ],
            },
        });

        // Rogné, « Il se pencha : » collerait à son guillemet ouvrant : on
        // aurait remplacé un bug par un autre.
        expect(ecran.text()).toContain('Il se pencha : « Ne montez pas. »');
    });
});
