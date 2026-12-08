import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import CreationDnd5e from '@/Systemes/dnd5e/CreationDePersonnage.vue';

/**
 * CES TESTS EXISTENT POUR DEUX DEFAUTS VUS EN PRODUCTION.
 *
 * Pendant que le MJ ecrivait la fiche, le formulaire entier restait a
 * l'ecran sous un petit bloc d'attente : le joueur ne savait plus ce qui
 * comptait. Et la galerie des classes etait collante (sticky) : elle
 * suivait le defilement et passait pour un panneau detraque. Aucun des
 * deux ne fait echouer le build ni un test PHP.
 */

const choix = {
    races: [
        {
            nom: 'Humain',
            bonus: '+1 partout',
            description: 'Le polyvalent.',
            sous_races: [],
        },
    ],
    classes: [
        {
            nom: 'Occultiste',
            de_de_vie: 'd8',
            sauvegardes: ['SAG', 'CHA'],
            description: 'A pactisé avec une entité.',
        },
    ],
    alignements: [{ nom: 'Neutre', description: 'L’équilibre.' }],
    ambiances: ['Intrigue et enquête'],
    competences: {
        libelles: {
            survie: 'Survie',
            perception: 'Perception',
            discretion: 'Discrétion',
            nature: 'Nature',
            arcanes: 'Arcanes',
        },
        par_classe: {
            occultiste: { nombre: 2, parmi: ['arcanes', 'nature'] },
            rodeur: {
                nombre: 3,
                parmi: ['survie', 'perception', 'discretion', 'nature'],
            },
        },
    },
    choix_par_classe: {
        rodeur: [
            {
                cle: 'ennemi_jure',
                libelle: 'Ennemi juré',
                question: 'Quel type d’ennemi ?',
                options: ['morts-vivants', 'dragons'],
            },
        ],
    },
    langue_supplementaire: {
        libelle: 'Langue supplémentaire',
        question: 'Quelle langue supplémentaire parlez-vous ?',
        aide: 'Votre peuple vous donne une langue de plus.',
        par_race: { humain: ['Nain', 'Elfe', 'Gobelin'] },
        par_sous_race: { 'haut-elfe': ['Nain', 'Gobelin'] },
    },
    tirage: { expression: '4d6dl1', jets: 6, explication: 'Six fois 4d6.' },
    repartition: {
        min: 3,
        max: 18,
        caracteristiques: {
            force: 'Force',
            dexterite: 'Dextérité',
            constitution: 'Constitution',
            intelligence: 'Intelligence',
            sagesse: 'Sagesse',
            charisme: 'Charisme',
        },
    },
};

const tirage = {
    expression: '4d6dl1',
    bonusRace: '+1 partout',
    jets: [{ total: 15, gardes: [5, 4, 6], ecarte: 3 }],
};

const monter = (personnage) =>
    mount(CreationDnd5e, {
        props: {
            partie: { slug: 'essai', systeme: 'dnd5e', titre: 'Essai' },
            personnage,
            choix,
            retouchesRestantes: 2,
            enAttente: [],
        },
    });

describe('la création D&D', () => {
    it('montre le formulaire au départ, et la galerie ne colle pas au défilement', () => {
        const ecran = monter(null);

        expect(ecran.find('form').exists()).toBe(true);
        expect(ecran.text()).toContain('Choisissez votre classe');

        // La régression visée : une classe utilitaire sticky sur la galerie
        // la faisait descendre avec le défilement.
        expect(ecran.html()).not.toContain('sticky');
    });

    it('remplace le formulaire par l’écran d’attente pendant que le MJ écrit', () => {
        const ecran = monter({
            etat: 'en_attente',
            reponses: {
                race: 'Humain',
                classe: 'Occultiste',
                alignement: 'Neutre',
                motivation: 'Comprendre la voix',
            },
            tirage,
            echanges: [],
        });

        expect(ecran.find('form').exists()).toBe(false);
        expect(ecran.text()).toContain('Le maître du jeu écrit votre fiche');

        // Les dés restent lisibles pendant l'attente.
        expect(ecran.text()).toContain('Vos dés (4d6dl1)');

        // Et la lecture d'attente : ce qui a été demandé, dans les mots du
        // document.
        expect(ecran.text()).toContain('Ce que vous avez demandé');
        expect(ecran.text()).toContain('A pactisé avec une entité.');
        expect(ecran.text()).toContain('Comprendre la voix');
    });

    it('fait placer le capital de points avant tout envoi au MJ', async () => {
        // Capital de 19 : six caractéristiques à 3, il reste 1 point.
        const ecran = monter({
            etat: 'repartition',
            reponses: { race: 'Humain', classe: 'Occultiste' },
            tirage: {
                expression: '4d6dl1',
                capital: 19,
                bonusParCarac: { charisme: 1 },
                jets: [{ total: 3, gardes: [1, 1, 1], ecarte: 1 }],
                repartition: null,
            },
            echanges: [],
        });

        expect(ecran.find('form').exists()).toBe(false);
        expect(ecran.text()).toContain('Placez vos points');
        expect(ecran.text()).toContain('Reste à placer : 1 point(s).');

        // Le bonus de race est visible pendant qu'on place.
        expect(ecran.text()).toContain('+1 race');

        const envoyer = ecran
            .findAll('button')
            .find((b) => b.text().includes('Envoyer au maître du jeu'));
        expect(envoyer.attributes('disabled')).toBeDefined();

        // Un point sur la Force : tout est placé, l'envoi s'ouvre.
        await ecran
            .find('[aria-label="Ajouter un point à Force"]')
            .trigger('click');

        expect(ecran.text()).toContain('Tout est placé');
        expect(envoyer.attributes('disabled')).toBeUndefined();

        // Et celui qui préfère l'ancienne manière délègue au MJ.
        expect(ecran.text()).toContain('Laisser le maître du jeu placer');
    });

    it('ne montre plus le formulaire quand la fiche est prête', () => {
        const ecran = monter({
            etat: 'prete',
            nom: 'Sorën',
            fiche: {
                race: 'Humain',
                classe: 'Occultiste',
                niveau: 1,
                caracteristiques: { charisme: 18 },
                pv: { actuels: 9, max: 9 },
                ca: 12,
                resume: 'Un occultiste.',
            },
            reponses: {},
            tirage,
            echanges: [],
        });

        expect(ecran.find('form').exists()).toBe(false);
        expect(ecran.text()).toContain('Sorën');
        expect(ecran.text()).toContain('rejoindre la table');
    });
});

describe('les choix que les règles donnent au joueur', () => {
    it('demande les compétences et les choix de la classe, dans sa liste à elle', async () => {
        const ecran = monter(null);

        // Rôdeur absent de la galerie factice : on passe par le modèle.
        await ecran
            .findAll('select')
            .at(0)
            .setValue(ecran.vm.form.race ?? '');
        ecran.vm.form.classe = 'Rôdeur';
        await ecran.vm.$nextTick();

        expect(ecran.text()).toContain('choisissez-en 3');
        expect(ecran.text()).toContain('Ennemi juré');

        const cases = ecran.findAll('input[type="checkbox"]');
        expect(cases.length).toBe(4);

        // Au-delà du compte, les cases restantes se verrouillent.
        await cases.at(0).setValue(true);
        await cases.at(1).setValue(true);
        await cases.at(2).setValue(true);

        expect(ecran.vm.form.competences.length).toBe(3);
        expect(cases.at(3).attributes('disabled')).toBeDefined();
    });

    it('oublie les choix quand la classe change : les listes ne sont plus les mêmes', async () => {
        const ecran = monter(null);

        ecran.vm.form.classe = 'Rôdeur';
        await ecran.vm.$nextTick();
        ecran.vm.form.competences = ['survie', 'perception', 'discretion'];
        ecran.vm.form.ennemi_jure = 'dragons';

        ecran.vm.form.classe = 'Occultiste';
        await ecran.vm.$nextTick();

        expect(ecran.vm.form.competences).toEqual([]);
        expect(ecran.vm.form.ennemi_jure).toBe('');
        expect(ecran.text()).toContain('choisissez-en 2');
        expect(ecran.text()).not.toContain('Ennemi juré');
    });

    it('propose la langue supplémentaire au peuple qui l’accorde, et à lui seul', async () => {
        const ecran = monter(null);

        // Sans race : rien. Le MJ posait « Nain » sans demander, c'est le
        // bug du 8 décembre 2026.
        expect(ecran.text()).not.toContain('Langue supplémentaire');

        ecran.vm.form.race = 'Humain';
        await ecran.vm.$nextTick();

        expect(ecran.text()).toContain('Langue supplémentaire');

        const selecteur = ecran.find('#langue_supplementaire');
        await selecteur.setValue('Elfe');
        expect(ecran.vm.form.langue_supplementaire).toBe('Elfe');

        // Changer de peuple change la liste : l'elfe du choix humain n'est
        // pas offert au haut-elfe, le choix tombe au lieu de partir se
        // faire refuser.
        ecran.vm.form.race = 'Elfe';
        ecran.vm.form.sous_race = 'Haut-elfe';
        await ecran.vm.$nextTick();

        expect(ecran.vm.form.langue_supplementaire).toBe('');
    });
});

describe('l’envoi d’un formulaire incomplet', () => {
    it('demande confirmation et annonce que le MJ choisira', async () => {
        const ecran = monter(null);

        ecran.vm.form.race = 'Humain';
        ecran.vm.form.classe = 'Rôdeur';
        await ecran.vm.$nextTick();

        // Une seule compétence sur trois, pas d’ennemi juré : l’envoi doit
        // poser la question au lieu de partir en silence.
        ecran.vm.form.competences = ['survie'];
        await ecran.find('form').trigger('submit');
        await ecran.vm.$nextTick();

        expect(ecran.vm.confirmation.ouverte.value).toBe(true);
        expect(ecran.vm.confirmation.options.value.texte).toContain(
            'le maître du jeu choisira',
        );
        expect(ecran.vm.confirmation.options.value.texte).toContain(
            'compétence(s) restante(s)',
        );
        expect(ecran.vm.confirmation.options.value.texte).toContain(
            'ennemi juré',
        );

        // Non : rien ne part.
        ecran.vm.confirmation.repondre(false);
        await ecran.vm.$nextTick();
        expect(ecran.vm.confirmation.ouverte.value).toBe(false);
    });
});
