<?php

declare(strict_types=1);

use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\DiceRoll;
use App\Models\Ruleset;
use App\Services\Gm\Tools\LancerDes;
use App\Services\Rules\PackImporter;

/**
 * L'outil `lancer_des` compose les jets des personnages.
 *
 * Le MJ nomme ce qui est tente, le serveur lit la fiche. Entre les deux,
 * l'outil : il doit refuser de deviner (nom introuvable, competence
 * inventee) plutot que de retomber en silence sur un de nu, parce qu'un
 * 1d20 nu a l'air aussi legitime qu'un jet juste.
 */
beforeEach(function (): void {
    $this->outil = app(LancerDes::class);

    $regles = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-jets',
        label: 'Pack jets',
        systeme: 'dnd5e',
    );

    $this->dnd = Campaign::factory()->create(['ruleset_id' => $regles->id]);

    Character::factory()->create([
        'campaign_id' => $this->dnd->id,
        'name' => 'Elwen',
        'sheet_status' => SheetStatus::Prete,
        'sheet' => [
            'niveau' => 3,
            'caracteristiques' => [
                'force' => 8, 'dexterite' => 14, 'constitution' => 14,
                'intelligence' => 16, 'sagesse' => 12, 'charisme' => 10,
            ],
            'maitrises' => ['competences' => ['discretion'], 'sauvegardes' => ['intelligence']],
        ],
    ]);
});

it('compose le jet depuis la fiche quand le MJ nomme la competence', function (): void {
    $resultat = $this->outil->executer([
        'personnage' => 'Elwen',
        'competence' => 'discretion',
        'avantage' => 'desavantage',
        'difficulte' => 12,
        'raison' => 'Se glisser hors de la crypte en armure',
    ], $this->dnd);

    // DEX +2, maitrise +2, desavantage : le serveur a tout compose.
    expect($resultat['expression'])->toBe('2d20kl1+4')
        ->and($resultat['des'])->toHaveCount(1);

    // Le detail du calcul est MONTRE avec le jet : les joueurs verifient un
    // modificateur comme ils verifient un de.
    $jet = DiceRoll::latest('id')->first();

    expect($jet->reason)->toContain('Se glisser hors de la crypte')
        ->toContain('Discrétion +4')
        ->toContain('desavantage');
});

/**
 * La composition l'emporte sur une expression que le MJ aurait donnee en
 * plus : ses modificateurs font foi, c'est toute la raison de ce chemin.
 */
it('prefere la fiche a l expression du MJ quand il donne les deux', function (): void {
    $resultat = $this->outil->executer([
        'personnage' => 'Elwen',
        'competence' => 'discretion',
        'expression' => '1d20+9',
    ], $this->dnd);

    expect($resultat['expression'])->toBe('1d20+4');
});

it('refuse un personnage introuvable au lieu de lancer un de nu', function (): void {
    $resultat = $this->outil->executer([
        'personnage' => 'Elwenn',
        'competence' => 'discretion',
    ], $this->dnd);

    expect($resultat)->toHaveKey('erreur')
        ->and($resultat['erreur'])->toContain('Elwenn')
        ->and(DiceRoll::count())->toBe(0);
});

it('refuse une composition sans personnage', function (): void {
    $resultat = $this->outil->executer(['competence' => 'discretion'], $this->dnd);

    expect($resultat['erreur'])->toContain('personnage');
});

it('explique quoi faire quand il ne recoit ni expression ni demande', function (): void {
    $resultat = $this->outil->executer(['raison' => 'un jet'], $this->dnd);

    expect($resultat['erreur'])->toContain('expression');
});

it('laisse passer les expressions brutes comme avant', function (): void {
    $resultat = $this->outil->executer(['expression' => '8d6', 'raison' => 'Boule de feu'], $this->dnd);

    expect($resultat['des'])->toHaveCount(8)
        ->and($resultat)->not->toHaveKey('erreur');
});

/**
 * Les champs composables sont DANS la definition envoyee a l'API, par jeu :
 * sans eux dans le schema, le MJ ne saurait pas que ce chemin existe.
 */
it('declare les champs de composition du jeu dans sa definition', function (): void {
    $dnd = $this->outil->definition($this->dnd);

    expect($dnd['input_schema']['properties'])->toHaveKeys(['competence', 'sauvegarde', 'avantage'])
        ->and($dnd['input_schema']['required'])->toBe([]);

    $tdm = Campaign::factory()->create(['ruleset_id' => Ruleset::factory()->create()->id]);

    expect($this->outil->definition($tdm)['input_schema']['properties'])
        ->toHaveKeys(['caracteristique', 'talent'])
        ->not->toHaveKey('competence');
});
