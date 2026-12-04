<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\RuleSection;
use App\Models\Ruleset;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\Tools\ConsulterEntree;
use App\Services\Gm\Tools\ConsulterRegle;
use App\Services\Gm\Tools\ListerLesEntrees;
use App\Services\Rules\PackImporter;

/**
 * Les outils qui lisent un pack de mille cinq cents entrees.
 *
 * Tout se joue sur le nombre d'ALLERS-RETOURS. Chacun relit le prefixe mis
 * en cache, et c'est ce que mesure `jdr.prompt.allers_retours_estimes` :
 * quatre par tour. Une recherche ratee en coute un pour rien, puis un
 * second pour recommencer. Une question qui demande deux choses doit donc
 * tenir en un seul appel.
 */
beforeEach(function (): void {
    $this->regles = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-outils',
        label: 'Pack des outils',
        systeme: 'dnd5e',
    );

    $this->partie = Campaign::factory()->create(['ruleset_id' => $this->regles->id]);
});

/*
|--------------------------------------------------------------------------
| consulter_entree : l'adresse, et le pluriel
|--------------------------------------------------------------------------
*/

/**
 * LE critere du lot. Deux outils separes, c'est deux relectures du prefixe ;
 * un seul appel qui rend les deux, c'est une.
 */
it('rend une boule de feu ET un etat a terre en un seul appel', function (): void {
    $resultat = app(ConsulterEntree::class)->executer(
        ['cles' => ['Sort/fireball', 'État/prone']],
        $this->partie,
    );

    expect($resultat['trouve'])->toBeTrue()
        ->and($resultat['entrees'])->toHaveCount(2);

    $adresses = array_column($resultat['entrees'], 'adresse');

    expect($adresses)->toContain('Sort/fireball')
        ->and($adresses)->toContain('État/prone');
});

/**
 * La categorie est un confort, pas une obligation : l'imposer ferait rater
 * des entrees au MJ, et une entree ratee coute un aller-retour.
 */
it('accepte une cle seule, sans sa categorie', function (): void {
    $resultat = app(ConsulterEntree::class)->executer(
        ['cles' => ['fireball']],
        $this->partie,
    );

    expect($resultat['trouve'])->toBeTrue()
        ->and($resultat['entrees'][0]['nom'])->toBe('Boule de feu');
});

/**
 * Une entree qui manque doit se SAVOIR : avalee en silence, le MJ
 * arbitrerait sur une regle qu'il croit avoir lue.
 */
it('dit ce qu il n a pas trouve', function (): void {
    $resultat = app(ConsulterEntree::class)->executer(
        ['cles' => ['Sort/fireball', 'Sort/meteor-swarm']],
        $this->partie,
    );

    expect($resultat['trouve'])->toBeTrue()
        ->and($resultat['entrees'])->toHaveCount(1)
        ->and($resultat['introuvables'])->toBe(['Sort/meteor-swarm']);
});

/**
 * Une adresse inconnue ne doit pas couter un second aller-retour a
 * l'aveugle : on rend la carte avec le refus.
 */
it('rend la carte des categories quand rien ne correspond', function (): void {
    $resultat = app(ConsulterEntree::class)->executer(
        ['cles' => ['Sort/inexistant']],
        $this->partie,
    );

    expect($resultat['trouve'])->toBeFalse()
        ->and($resultat['categories']->all())->toContain('Sort', 'État', 'Arme');
});

it('borne le nombre d entrees rendues en un appel', function (): void {
    $resultat = app(ConsulterEntree::class)->executer(
        ['cles' => array_fill(0, 20, 'Sort/fireball')],
        $this->partie,
    );

    expect($resultat['entrees'])->toHaveCount(1);
});

/*
|--------------------------------------------------------------------------
| lister : la carte, jamais le territoire
|--------------------------------------------------------------------------
*/

it('rend des noms et des adresses, jamais le texte', function (): void {
    $resultat = app(ListerLesEntrees::class)->executer(
        ['categorie' => 'Sort'],
        $this->partie,
    );

    expect($resultat['trouve'])->toBeTrue()
        ->and($resultat['total'])->toBe(3);

    foreach ($resultat['entrees'] as $entree) {
        expect($entree)->toHaveKeys(['adresse', 'nom', 'nom_en'])
            ->and($entree)->not->toHaveKey('contenu');
    }
});

it('filtre sur le nom francais comme sur l anglais', function (): void {
    foreach (['boule', 'fire', 'fireball'] as $filtre) {
        $resultat = app(ListerLesEntrees::class)->executer(
            ['categorie' => 'Sort', 'filtre' => $filtre],
            $this->partie,
        );

        expect($resultat['total'])->toBe(1)
            ->and($resultat['entrees'][0]['adresse'])->toBe('Sort/fireball');
    }
});

it('rend la carte des categories quand on ne lui en donne aucune', function (): void {
    $resultat = app(ListerLesEntrees::class)->executer([], $this->partie);

    expect($resultat['categories']->all())
        ->toMatchArray([
            'Sort' => 3, 'Arme' => 2, 'État' => 2, 'Règle' => 1,
            'Race' => 1, 'Aptitude de classe' => 3,
        ]);
});

/*
|--------------------------------------------------------------------------
| consulter_regle : le secours, et ses bornes
|--------------------------------------------------------------------------
*/

/**
 * Rendre la liste des titres a l'echec etait une bonne idee a vingt-trois
 * sections. A mille cinq cents, c'est une avalanche payee plein tarif pour
 * une recherche qui a deja echoue.
 */
it('ne deverse plus tous les titres quand la recherche echoue', function (): void {
    $resultat = app(ConsulterRegle::class)->executer(
        ['sujet' => 'zzzzinexistant'],
        $this->partie,
    );

    expect($resultat['trouve'])->toBeFalse()
        ->and($resultat)->not->toHaveKey('sections_disponibles')
        ->and($resultat['categories'])->not->toBeEmpty();
});

/*
|--------------------------------------------------------------------------
| Ce que le MJ voit de ces outils
|--------------------------------------------------------------------------
*/

/**
 * Les definitions d'outils occupent le PREMIER bloc du prompt, donc le
 * prefixe mis en cache : leur ordre ne doit pas bouger d'un appel a
 * l'autre, sinon le cache saute entierement.
 */
it('declare les deux outils dans un ordre stable', function (): void {
    // Sur une partie de la Terre du Milieu : ce jeu a son moteur complet,
    // alors que celui de D&D attend la phase C et refuse, a juste titre, de
    // decrire une cloture de tour qu'il ne sait pas appliquer.
    $partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create()->id,
    ]);

    $registre = app(ToolRegistry::class);

    $noms = fn () => array_column($registre->definitions($partie), 'name');

    expect($noms())->toBe($noms())
        ->and($noms())->toContain('consulter_entree', 'lister', 'consulter_regle');
});

/**
 * Les deux outils servent les DEUX jeux. Les reserver au plus gros aurait
 * ete une fausse economie : la Terre du Milieu n'avait, jusqu'ici, aucun
 * moyen de parcourir ses vingt-trois chapitres autrement qu'en ratant une
 * recherche, ce qui coute un aller-retour pour rien.
 */
it('sert aussi les regles de la Terre du Milieu', function (): void {
    $regles = Ruleset::factory()->create();

    RuleSection::factory()->create([
        'ruleset_id' => $regles->id,
        'categorie' => 'Règle',
        'cle' => '1-les-des',
        'nom_fr' => 'Les dés',
        'title' => 'Les dés',
        'slug' => '1-les-des',
        'content' => 'Tout jet se fait au d20.',
    ]);

    $partie = Campaign::factory()->create(['ruleset_id' => $regles->id]);

    $resultat = app(ConsulterEntree::class)->executer(
        ['cles' => ['Règle/1-les-des']],
        $partie,
    );

    expect($resultat['trouve'])->toBeTrue()
        ->and($resultat['entrees'][0]['contenu'])->toContain('d20');
});
