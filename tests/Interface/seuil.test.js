import { afterEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import Boutique from '@/Pages/Boutique.vue';
import Index from '@/Pages/Parties/Index.vue';
import Register from '@/Pages/Auth/Register.vue';
import Edit from '@/Pages/Profile/Edit.vue';
import Chandelle from '@/Components/Gravures/Chandelle.vue';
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

    it('porte la cloche des notifications sur chaque partie', () => {
        const page = mount(Index, {
            ...coquilles,
            props: {
                parties: [unePartie()],
                famillesDeNotification: [
                    { cle: 'relance', libelle: 'La table vous attend', aide: '' },
                ],
            },
        });

        expect(
            page.find('[aria-label^="Notifications de"]').exists(),
        ).toBe(true);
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

describe('Le compte en onglets', () => {
    const coquillesCompte = {
        global: {
            mocks: coquilles.global.mocks,
            stubs: {
                AuthenticatedLayout: coquilles.global.stubs.AuthenticatedLayout,
                UpdateProfileInformationForm: {
                    template: '<p>contenu-profil</p>',
                },
                UpdatePasswordForm: { template: '<p>contenu-mot-de-passe</p>' },
                PreferencesLecture: { template: '<p>contenu-lecture</p>' },
                DeleteUserForm: { template: '<p>contenu-quitter</p>' },
            },
        },
    };

    /**
     * `isVisible()` de test-utils rend vrai apres la bascule alors que le
     * style porte bien `display: none` (verifie a la main) : on lit donc le
     * style que v-show ecrit, c'est lui la verite du rendu.
     */
    const estAffichee = (page, id) =>
        !(page.get(id).attributes('style') ?? '').includes('display: none');

    it("montre une section a la fois, sans demonter les autres", async () => {
        window.history.replaceState(null, '', '#profil');
        const page = mount(Edit, coquillesCompte);

        expect(estAffichee(page, '#section-profil')).toBe(true);
        expect(estAffichee(page, '#section-lecture')).toBe(false);

        await page
            .findAll('[role="tab"]')
            .find((o) => o.text() === 'Lecture et thème')
            .trigger('click');

        expect(estAffichee(page, '#section-profil')).toBe(false);
        expect(estAffichee(page, '#section-lecture')).toBe(true);
        // v-show, pas v-if : la section cachee est toujours montee, un
        // champ a moitie saisi survit au changement d'onglet.
        expect(page.get('#section-profil').text()).toContain('contenu-profil');
    });

    it("ouvre l'onglet que l'ancre de l'URL demande", () => {
        window.history.replaceState(null, '', '#lecture');
        const page = mount(Edit, coquillesCompte);

        expect(estAffichee(page, '#section-lecture')).toBe(true);
        expect(estAffichee(page, '#section-profil')).toBe(false);
    });

    it('porte l onglet Mes donnees, et son telechargement', async () => {
        window.history.replaceState(null, '', '#profil');
        const page = mount(Edit, coquillesCompte);

        await page
            .findAll('[role="tab"]')
            .find((o) => o.text() === 'Mes données')
            .trigger('click');

        expect(estAffichee(page, '#section-donnees')).toBe(true);
        // Un vrai lien, pas un bouton Inertia : c'est un telechargement.
        expect(page.get('#section-donnees').text()).toContain(
            'Télécharger mes données',
        );
    });
});

describe('La boutique', () => {
    const propsBoutique = {
        solde: { tours: 42, mois: 30, recharge: 12 },
        paliers: [
            {
                cle: 'feu_de_camp',
                nom: 'Le Feu de camp',
                prix: 5,
                tours: 350,
                disponible: true,
            },
            {
                cle: 'veillee',
                nom: 'La Veillée',
                prix: 15,
                tours: 1050,
                disponible: true,
            },
        ],
        recharges: [{ index: 0, prix: 5, tours: 300, disponible: true }],
        abonnement: null,
        boutiquePrete: false,
        economieActive: true,
    };

    it('montre le solde en tours, le catalogue, et le renoncement a cocher', () => {
        const page = mount(Boutique, {
            ...coquilles,
            props: propsBoutique,
        });

        expect(page.text()).toContain('42 tours');
        expect(page.text()).toContain('Le Feu de camp');
        expect(page.text()).toContain('La Veillée');
        expect(page.find('input[name="renoncement"]').exists()).toBe(true);
        // Rétractation : le texte légal doit être là, pas seulement la case.
        expect(page.text()).toContain('rétractation');
    });

    it('desarme les boutons tant que Stripe n est pas branche, et le dit', () => {
        const page = mount(Boutique, {
            ...coquilles,
            props: propsBoutique,
        });

        expect(page.text()).toContain('ouvre bientôt');

        const boutons = page
            .findAll('button')
            .filter((b) => b.text().includes("S'abonner"));

        expect(boutons.length).toBe(2);
        boutons.forEach((b) =>
            expect(b.attributes('disabled')).toBeDefined(),
        );
    });

    it('marque l abonnement en cours au lieu de proposer de le reprendre', () => {
        const page = mount(Boutique, {
            ...coquilles,
            props: {
                ...propsBoutique,
                boutiquePrete: true,
                abonnement: 'veillee',
            },
        });

        expect(page.text()).toContain('Votre abonnement en cours');
        expect(page.text()).toContain('gérer mon abonnement');
    });
});

describe('La chandelle', () => {
    afterEach(() => {
        vi.restoreAllMocks();
        vi.useRealTimers();
    });

    it("resiste toujours au premier souffle, cede a l'obstination, se rallume seule", async () => {
        vi.useFakeTimers();
        // Le hasard forcé au plus favorable : le test vérifie la mécanique
        // d'usure, pas la chance.
        vi.spyOn(Math, 'random').mockReturnValue(0);

        const bougie = mount(Chandelle, { props: { eteignable: true } });

        // Premier souffle : elle se couche mais ne peut PAS s'éteindre,
        // c'est ce qui laisse le temps de comprendre le jeu.
        await bougie.get('.zone-souffle').trigger('pointerenter');
        expect(bougie.emitted('allumee')).toBeUndefined();
        expect(bougie.find('.fumee').exists()).toBe(false);

        // Deuxième souffle, une fois la flamme redressée : l'usure parle.
        await vi.advanceTimersByTimeAsync(500);
        await bougie.get('.zone-souffle').trigger('pointerenter');

        expect(bougie.emitted('allumee')).toEqual([[false]]);
        expect(bougie.find('.fumee').exists()).toBe(true);

        await vi.advanceTimersByTimeAsync(3800);

        expect(bougie.emitted('allumee')).toEqual([[false], [true]]);
        expect(bougie.find('.fumee').exists()).toBe(false);
    });

    it('resiste au souffle quand le hasard la protege', async () => {
        vi.spyOn(Math, 'random').mockReturnValue(0.99);

        const bougie = mount(Chandelle, { props: { eteignable: true } });

        await bougie.get('.zone-souffle').trigger('pointerenter');

        expect(bougie.emitted('allumee')).toBeUndefined();
        expect(bougie.find('.fumee').exists()).toBe(false);
    });

    it("ne propose pas le jeu quand elle n'est pas eteignable", () => {
        const bougie = mount(Chandelle);

        expect(bougie.find('.zone-souffle').exists()).toBe(false);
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

    it('fait cocher les conditions et l age, et dit que le MJ est une IA', () => {
        // Les deux cases sont exigees par le serveur : si l'une disparait
        // du gabarit, PLUS PERSONNE ne peut s'inscrire, et aucun test PHP
        // ne le voit. La transparence IA de l'inscription vit ici aussi.
        const page = mount(Register, coquilles);

        expect(page.find('input[name="cgu"]').exists()).toBe(true);
        expect(page.find('input[name="age_minimum"]').exists()).toBe(true);
        expect(page.text()).toContain('intelligence artificielle');
        expect(page.text()).toContain('quinze ans');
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
