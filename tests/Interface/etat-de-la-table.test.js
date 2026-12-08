import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import EtatDeLaTable from '@/Components/Jeu/EtatDeLaTable.vue';

/**
 * Le temps qu'il fait se voit, il ne se lit pas (8 décembre 2026).
 *
 * `temps.moment` et `temps.meteo` sont du texte libre écrit par le MJ : le
 * bandeau reconnaît des mots-clés et dessine une icône SVG inline. La
 * règle à tenir est celle des infobulles de la fiche : un mot non reconnu
 * ne donne AUCUNE icône, jamais celle d'à côté, et le texte reste la
 * source lisible.
 */
const monter = (temps) =>
    mount(EtatDeLaTable, { props: { temps, combat: null } });

describe('la météo du bandeau', () => {
    it('dessine la pluie et la lune depuis la prose du MJ', () => {
        const bandeau = monter({
            date: '14e jour depuis Bree',
            moment: 'soir',
            meteo: 'une pluie battante qui ne cesse pas',
        });

        expect(bandeau.find('svg[data-meteo="pluie"]').exists()).toBe(true);
        expect(bandeau.find('svg[data-moment="lune"]').exists()).toBe(true);

        // Les icônes doublent la ligne, elles ne la remplacent pas.
        expect(bandeau.text()).toContain('une pluie battante qui ne cesse pas');
        expect(bandeau.find('svg[data-meteo]').attributes('aria-hidden')).toBe(
            'true',
        );
    });

    it('préfère l’orage à la pluie quand la phrase porte les deux', () => {
        const bandeau = monter({
            date: 'Octobre 3015',
            moment: 'matin',
            meteo: 'une pluie d’orage sur les collines',
        });

        expect(bandeau.find('svg[data-meteo="orage"]').exists()).toBe(true);
        expect(bandeau.find('svg[data-moment="soleil"]').exists()).toBe(true);
    });

    it('ne dessine rien pour un mot inconnu : le texte n’a jamais menti', () => {
        const bandeau = monter({
            date: 'Octobre 3015',
            moment: 'entre chien et loup',
            meteo: 'une étrange lueur verte',
        });

        expect(bandeau.find('svg[data-meteo]').exists()).toBe(false);
        expect(bandeau.find('svg[data-moment]').exists()).toBe(false);
        expect(bandeau.text()).toContain('une étrange lueur verte');
    });
});
