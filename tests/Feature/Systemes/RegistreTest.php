<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Models\Ruleset;
use App\Services\Gm\ToolRegistry;
use App\Services\Rules\RulesImporter;
use App\Systemes\Contrat\SystemeDeJeu;
use App\Systemes\Registre;
use App\Systemes\TerreDuMilieu\SystemeTerreDuMilieu;

/**
 * Le registre des systemes de jeu.
 *
 * Le moteur sait resoudre un tour de table ; ce qu'est un personnage et ce
 * qui arrive quand on lance un de appartient a un systeme. Ce qui est teste
 * ici, c'est la couture entre les deux, et surtout qu'elle REFUSE de
 * deviner : arbitrer une table avec les regles d'un autre jeu est pire que
 * de s'arreter.
 */
beforeEach(function (): void {
    $this->registre = app(Registre::class);
});

it('rend le systeme de la Terre du Milieu', function (): void {
    $systeme = $this->registre->pour('terre-du-milieu');

    expect($systeme)->toBeInstanceOf(SystemeDeJeu::class)
        ->and($systeme)->toBeInstanceOf(SystemeTerreDuMilieu::class)
        ->and($systeme->cle())->toBe('terre-du-milieu')
        ->and($systeme->nom())->toBe('Terre du Milieu');
});

/**
 * Une implementation porte des tables de regles constantes. La reconstruire
 * a chaque ligne d'etat serait du travail refait pour chaque personnage, a
 * chaque tour.
 */
it('ne construit un systeme qu une seule fois', function (): void {
    expect($this->registre->pour('terre-du-milieu'))
        ->toBe($this->registre->pour('terre-du-milieu'));
});

/**
 * Pas de repli silencieux sur un defaut : un moteur inconnu appliquerait des
 * bornes, des jauges et des paliers qui ne sont pas ceux du jeu, sans que
 * personne a la table ait de quoi s'en apercevoir.
 */
it('refuse un systeme inconnu au lieu de retomber sur un defaut', function (): void {
    expect(fn () => $this->registre->pour('pathfinder'))
        ->toThrow(RuntimeException::class, 'Systeme de jeu inconnu');
});

/*
|--------------------------------------------------------------------------
| Le systeme se lit sur la VERSION de regles
|--------------------------------------------------------------------------
*/

/**
 * Une partie epingle sa version pour que son passe ne change pas sous elle,
 * et le jeu auquel on joue fait partie de ce passe.
 */
it('resout le systeme d une partie par la version de regles qu elle epingle', function (): void {
    $partie = Campaign::factory()->create();

    expect($this->registre->pourLaPartie($partie)->cle())->toBe('terre-du-milieu');
});

it('resout le systeme d une version de regles', function (): void {
    $regles = Ruleset::factory()->create(['systeme' => 'terre-du-milieu']);

    expect($this->registre->pourLesRegles($regles)->cle())->toBe('terre-du-milieu');
});

/*
|--------------------------------------------------------------------------
| L'import
|--------------------------------------------------------------------------
*/

it('inscrit le systeme sur la version importee', function (): void {
    $regles = app(RulesImporter::class)->importerDepuisContenu(
        regles: "## 1. Des\n\nOn lance un d20.",
        corePrompt: 'Tu es le maitre du jeu.',
        slug: 'essai',
    );

    expect($regles->systeme)->toBe('terre-du-milieu');
});

/**
 * Une lignee ne change pas de jeu entre deux imports : le moteur s'herite de
 * la version precedente quand on ne le dit pas.
 */
it('herite du systeme de la version precedente', function (): void {
    $importeur = app(RulesImporter::class);

    $premiere = $importeur->importerDepuisContenu(
        regles: "## 1. Des\n\nOn lance un d20.",
        corePrompt: 'Tu es le maitre du jeu.',
        slug: 'essai',
        systeme: 'terre-du-milieu',
    );

    $seconde = $importeur->importerDepuisContenu(
        regles: "## 1. Des\n\nOn lance deux d20.",
        slug: 'essai',
    );

    expect($seconde->version)->toBe($premiere->version + 1)
        ->and($seconde->systeme)->toBe('terre-du-milieu');
});

/**
 * Refuse a l'IMPORT, et pas a l'ouverture de la premiere seance : une
 * version importee sous un moteur qui n'existe pas est injouable, et le
 * decouvrir au moment ou la table s'assied coute une soiree.
 */
it('refuse d importer sous un systeme qui n existe pas', function (): void {
    expect(fn () => app(RulesImporter::class)->importerDepuisContenu(
        regles: "## 1. Des\n\nOn lance un d20.",
        corePrompt: 'Tu es le maitre du jeu.',
        slug: 'essai',
        systeme: 'pathfinder',
    ))->toThrow(RuntimeException::class, 'Systeme de jeu inconnu');

    expect(Ruleset::where('slug', 'essai')->exists())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Ce que le systeme ajoute au prompt
|--------------------------------------------------------------------------
*/

/**
 * Les champs propres a un jeu ne sont pas ecrits dans le moteur : il ne sait
 * pas ce qu'est une barre d'ame ni un emplacement de sort, et un second jeu
 * en heriterait sans que personne le veuille.
 */
it('ajoute a cloturer_tour les champs du systeme, et eux seuls', function (): void {
    $partie = Campaign::factory()->create();

    $cloture = app(ToolRegistry::class)->definitionCloture($partie);
    $champs = $cloture['input_schema']['properties']['modifications_personnages']['items']['properties'];

    foreach (array_keys(app(Registre::class)->pour('terre-du-milieu')->champsDeCloture()) as $cle) {
        expect($champs)->toHaveKey($cle);
    }

    expect($champs)->toHaveKey('pv')
        ->and($champs)->toHaveKey('statut');
});
