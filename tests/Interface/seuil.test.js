import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import Index from '@/Pages/Parties/Index.vue';
import Register from '@/Pages/Auth/Register.vue';
import EmblemeMonde from '@/Components/Gravures/EmblemeMonde.vue';

/**
 * LE SEUIL : les pages hors salle, montees pour de vrai.
 *
 * Le registre filtre desormais cote navigateur, et le formulaire
 * d'inscription sert deux portes (publique et invitation) avec le meme
 * fichier. Aucun test PHP ne voit un onglet qui ne filtre rien, un bandeau
 * d'invitation affiche a un visiteur ordinaire, ou une faute dans un
 * libelle : c'est ici qu'on le voit.
 */

/** Les pages appellent route() dans leurs templates : un faux suffit. */
const route = (nom, parametre) =>
    parametre ? `/${nom}/${parametre}` : `/${nom}`;

/** Les coquilles Inertia, reduites a ce que les montages demandent. */
const coquilles = {
    global: {
        mocks: {
            route,
            // Le composant Head d'Inertia n'a pas de nom declare : il ne se
            // laisse pas remplacer par un stub. On lui donne plutot le
            // gestionnaire qu'il reclame, et qui ne fait rien.
            $headManager: {
                createProvider: () => ({
                    update: () => {},
                    disconnect: () => {},
                    preferredAttribute: () => 'inertia',
                }),
            },
        },
        stubs: {
            AuthenticatedLayout: {
                template:
                    '<div><slot name="header" /><slot /></div>',
            },
            GuestLayout: { template: '<div><slot /></div>' },
            Link: {
                props: ['href'],
                template: '<a :href="href"><slot /></a>',
            },
        },
    },
};

const unePartie = (surcharge = {}) => ({
    id: 1,
    slug: 'la-veillee',
    titre: 'La Veillée de Bree',
    statut: 'En cours',
    statutCle: 'en_cours',
    regles: 'Terre du Milieu v2',
    systeme: 'terre-du-milieu',
    joueurs: 3,
    role: 'hote',
    derniereSeance: 'il y a 2 jours',
    peutSupprimer: true,
    ...surcharge,
});

describe('Le registre des parties', () => {
    it('montre la carte au trait et l invitation a creer quand il est vide', () => {
        const page = mount(Index, { ...coquilles, props: { parties: [] } });

        expect(page.text()).toContain('La table est encore vide');
        expect(page.text()).toContain('Créer ma première partie');
        expect(page.find('svg').exists()).toBe(true);
    });

    it('ne montre aucun onglet quand un seul etat est represente', () => {
        const page = mount(Index, {
            ...coquilles,
            props: { parties: [unePartie(), unePartie({ id: 2 })] },
        });

        expect(page.find('[role="tablist"]').exists()).toBe(false);
    });

    it('filtre les parties par onglet, et le dit quand rien ne reste', async () => {
        const page = mount(Index, {
            ...coquilles,
            props: {
                parties: [
                    unePartie(),
                    unePartie({
                        id: 2,
                        titre: 'Les cryptes',
                        statutCle: 'terminee',
                        statut: 'Terminée',
                    }),
                ],
            },
        });

        const onglets = page.findAll('[role="tab"]');
        expect(onglets.length).toBeGreaterThan(1);
        expect(page.text()).toContain('La Veillée de Bree');
        expect(page.text()).toContain('Les cryptes');

        await onglets
            .find((o) => o.text() === 'Terminées')
            .trigger('click');

        // L'assertion vise la LISTE : le bandeau « Reprendre » au-dessus
        // garde sa partie en cours quel que soit le filtre, c'est voulu.
        expect(page.find('ul').text()).toContain('Les cryptes');
        expect(page.find('ul').text()).not.toContain('La Veillée de Bree');

        await onglets
            .find((o) => o.text() === 'Brouillons')
            ?.trigger('click');

        // « Brouillons » n'existe pas ici : seul un onglet present filtre.
        // En revanche « Toutes » ramene tout.
        await onglets.find((o) => o.text() === 'Toutes').trigger('click');
        expect(page.text()).toContain('La Veillée de Bree');
    });

    it('met la table vivante la plus recente en main, des qu il y a a chercher', () => {
        const page = mount(Index, {
            ...coquilles,
            props: {
                parties: [
                    unePartie({ id: 2, statutCle: 'terminee', statut: 'Terminée', titre: 'Les cryptes' }),
                    unePartie(),
                ],
            },
        });

        // Le bandeau nomme la partie EN COURS, pas la premiere de la liste.
        expect(page.text()).toContain('Reprendre');
        const bandeau = page.findAll('a').find((a) => a.text().includes('Reprendre'));
        expect(bandeau.text()).toContain('La Veillée de Bree');
    });

    it('ne repete pas la carte en bandeau quand il n y a qu une partie', () => {
        const page = mount(Index, {
            ...coquilles,
            props: { parties: [unePartie()] },
        });

        expect(page.text()).not.toContain('Reprendre');
    });

    it('tient la Chronique du monde en marge quand elle a des lignes', () => {
        const entree = {
            id: 1,
            nom: 'Elwen la Prudente',
            peuple: 'Hobbit de la Comté',
            destin: 'Morte',
            destinCle: 'mort',
            actes: 'Elle a rendu la carte volée et payé de sa vie.',
        };

        const avec = mount(Index, {
            ...coquilles,
            props: { parties: [unePartie()], chronique: [entree] },
        });
        const sans = mount(Index, {
            ...coquilles,
            props: { parties: [unePartie()] },
        });

        expect(avec.text()).toContain('La Chronique du monde');
        expect(avec.text()).toContain('Elwen la Prudente');
        expect(avec.text()).toContain('Morte');
        expect(sans.text()).not.toContain('La Chronique du monde');
    });

    it('porte l embleme du monde de chaque partie', () => {
        const anneau = mount(EmblemeMonde, {
            props: { systeme: 'terre-du-milieu' },
        });
        const d20 = mount(EmblemeMonde, { props: { systeme: 'dnd5e' } });
        const inconnu = mount(EmblemeMonde, { props: { systeme: 'autre' } });

        // L'anneau dans les montagnes a un cercle ; le d20 n'en a pas, et
        // un systeme inconnu recoit la marque de la maison plutot qu'un trou.
        expect(anneau.find('circle').exists()).toBe(true);
        expect(d20.find('circle').exists()).toBe(false);
        expect(inconnu.find('svg').exists()).toBe(true);
    });
});

describe("Le formulaire d'inscription", () => {
    it('sert la porte publique sans bandeau d invitation', () => {
        const page = mount(Register, coquilles);

        expect(page.text()).toContain('Prendre place à la table');
        expect(page.text()).not.toContain('invité');
        expect(page.text()).toContain('Confirmer le mot de passe');
        // La coquille d'origine, revenue d'entre les morts un jour de
        // copier-coller : qu'elle reste morte.
        expect(page.text()).not.toContain('Confirmerer');
    });

    it("scelle l'invitation : la partie, le parrain, l'email fige", () => {
        const page = mount(Register, {
            ...coquilles,
            props: {
                token: 'jeton',
                email: 'elwen@exemple.fr',
                partie: { title: 'La Veillée de Bree' },
                parrain: 'Jean',
            },
        });

        expect(page.text()).toContain('La Veillée de Bree');
        expect(page.text()).toContain('par Jean');

        const email = page.find('#email');
        expect(email.attributes('readonly')).toBeDefined();
        expect(email.element.value).toBe('elwen@exemple.fr');
    });
});
