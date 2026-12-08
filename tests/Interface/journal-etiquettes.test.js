import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { readFileSync } from 'node:fs';
import JournalPanel from '@/Components/Jeu/JournalPanel.vue';

/**
 * CES TESTS EXISTENT POUR UN BUG VU EN PRODUCTION (8 décembre 2026).
 *
 * L'étiquette « mort » demandait bg-cire-200 et dark:text-cire-200, des
 * nuances qui n'existaient pas dans tailwind.config.js : une classe
 * Tailwind inconnue échoue en silence, rien ne rougit à la compilation, et
 * « mort » se lisait rouge sur rouge. C'est la même famille que les deux
 * régressions qui ont motivé make interface.
 *
 * Le premier test ferme la famille entière : toute classe de couleur de la
 * palette maison employée par le panneau doit exister dans le thème, et
 * les palettes d'usine (emerald, amber, sky...) n'y ont plus leur place.
 */

// Les tests tournent dans le conteneur vite, à la racine du projet.
const SOURCE = readFileSync('resources/js/Components/Jeu/JournalPanel.vue', 'utf8');
const THEME = readFileSync('tailwind.config.js', 'utf8');

/** Les nuances définies pour une famille de la palette maison. */
const nuancesDefinies = (famille) => {
    const bloc = THEME.match(new RegExp(`${famille}:\\s*\\{([^}]*)\\}`, 'm'));
    if (!bloc) return new Set();

    return new Set(
        [...bloc[1].matchAll(/(\d+):/g)].map((m) => m[1]),
    );
};

describe('les étiquettes du journal', () => {
    it('ne demande que des nuances qui existent dans le thème', () => {
        const familles = ['parchemin', 'encre', 'laiton', 'stone', 'cire', 'lierre'];
        const definies = Object.fromEntries(
            familles.map((f) => [f, nuancesDefinies(f)]),
        );

        const classes = [
            ...SOURCE.matchAll(
                /(?:bg|text|border)-(parchemin|encre|laiton|stone|cire|lierre)-(\d+)/g,
            ),
        ];

        expect(classes.length).toBeGreaterThan(0);

        for (const [classe, famille, nuance] of classes) {
            expect(
                definies[famille].has(nuance),
                `« ${classe} » demande une nuance absente de tailwind.config.js : ` +
                    'elle échouerait en silence, comme « mort » en rouge sur rouge.',
            ).toBe(true);
        }
    });

    it('n’emploie plus aucune palette d’usine', () => {
        const usine = SOURCE.match(
            /(?:bg|text|border)-(?:emerald|amber|sky|violet|rose|red|green|blue|indigo|teal|purple|orange|yellow)-\d+/g,
        );

        expect(usine, `Palettes d’usine trouvées : ${usine?.join(', ')}`).toBeNull();
    });

    it('pose la cire sur « mort » et le lierre sur « allié fidèle »', () => {
        const ecran = mount(JournalPanel, {
            props: {
                entrees: [
                    {
                        id: 1,
                        type: 'pnj',
                        title: 'Vieux Tom',
                        attitude: 'allié fidèle',
                        statut: 'mort',
                        content: 'L’aubergiste de la Lampe Borgne.',
                    },
                ],
            },
        });

        const etiquettes = ecran
            .findAll('span')
            .filter((s) => ['mort', 'allié fidèle'].includes(s.text()));

        expect(etiquettes.length).toBe(2);

        const mort = etiquettes.find((s) => s.text() === 'mort');
        const allie = etiquettes.find((s) => s.text() === 'allié fidèle');

        expect(mort.classes().join(' ')).toContain('cire');
        expect(allie.classes().join(' ')).toContain('lierre');
    });
});
