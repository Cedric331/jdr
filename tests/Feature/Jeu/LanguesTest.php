<?php

declare(strict_types=1);

use App\Enums\SceneStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\TurnOutcomeApplier;

/**
 * La courbe d'apprentissage des langues (regles, section 19).
 *
 * Le MJ declare une METHODE et des semaines ; le serveur compte. Lui
 * laisser l'arithmetique l'obligerait a retenir un total d'un tour sur
 * l'autre et a le renvoyer, ce qui coute des tokens de sortie a chaque
 * semaine d'etude, pour un calcul qu'il fait mal.
 */
beforeEach(function (): void {
    $this->partie = Campaign::factory()->create();
    $this->joueur = User::factory()->create();
    $this->partie->members()->attach($this->joueur->id);

    $scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => SceneStatus::EnCours,
    ]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
    ]);

    $this->pj = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Brór',
    ]);

    // La fabrique tire des caracteristiques au hasard, et l'Intelligence
    // change le compte : on la fixe, sinon ces tests mesureraient le
    // hasard. Le Parler commun est pose comme a la creation, maitrise.
    $fiche = $this->pj->sheet;
    $fiche['caracteristiques']['intelligence'] = 10;
    $fiche['langues'] = [
        ['nom' => 'Parler commun', 'niveau' => 'maitrise', 'points' => 70],
    ];
    $this->pj->forceFill(['sheet' => $fiche])->save();
});

function etudier(array $etudes): void
{
    app(TurnOutcomeApplier::class)->appliquer(test()->tour, [
        'modifications_personnages' => [[
            'personnage' => 'Brór',
            'langues_etudiees' => $etudes,
        ]],
    ]);
}

function langue(Character $pj, string $nom): ?array
{
    foreach (data_get($pj->fresh()->sheet, 'langues', []) as $l) {
        if (mb_strtolower($l['nom']) === mb_strtolower($nom)) {
            return $l;
        }
    }

    return null;
}

it('compte les points d une langue commencee de zero', function (): void {
    // Quatre semaines avec un professeur : 4 × 3 = 12 points, donc Notions
    // (10 points) mais pas encore Courant (30).
    etudier([['langue' => 'Rohirrique', 'methode' => 'professeur', 'semaines' => 4]]);

    expect(langue($this->pj, 'Rohirrique'))
        ->toMatchArray(['niveau' => 'notions', 'points' => 12]);
});

it('ajoute le bonus d Intelligence a chaque semaine', function (): void {
    $fiche = $this->pj->sheet;
    $fiche['caracteristiques']['intelligence'] = 16;
    $this->pj->forceFill(['sheet' => $fiche])->save();

    // « Bonus si Intelligence de 15 ou plus : +1 », par semaine et non une
    // fois pour toutes : 4 × (3 + 1) = 16.
    etudier([['langue' => 'Rohirrique', 'methode' => 'professeur', 'semaines' => 4]]);

    expect(langue($this->pj, 'Rohirrique')['points'])->toBe(16);
});

it('cumule les semaines d un tour a l autre', function (): void {
    etudier([['langue' => 'Rohirrique', 'methode' => 'livres', 'semaines' => 10]]);
    etudier([['langue' => 'Rohirrique', 'methode' => 'immersion', 'semaines' => 10]]);

    // 10 + 20 = 30 : le palier de Courant est atteint. Le compteur ne
    // retombe pas a zero d'un niveau a l'autre, sinon le joueur perdrait
    // ses semaines d'etude en franchissant un palier.
    expect(langue($this->pj, 'Rohirrique'))
        ->toMatchArray(['niveau' => 'courant', 'points' => 30]);
});

it('garde une langue de depart au niveau qu elle avait', function (): void {
    // Le Parler commun est maitrise des la creation : une semaine de
    // lecture ne doit pas le faire retomber a « aucun ».
    etudier([['langue' => 'Parler commun', 'methode' => 'livres', 'semaines' => 1]]);

    expect(langue($this->pj, 'Parler commun')['niveau'])->toBe('maitrise');
});

it('refuse une methode qui n existe pas', function (): void {
    $resultat = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [[
            'personnage' => 'Brór',
            'langues_etudiees' => [[
                'langue' => 'Quenya',
                'methode' => 'par magie',
                'semaines' => 50,
            ]],
        ]],
    ]);

    expect(langue($this->pj, 'Quenya'))->toBeNull()
        ->and($resultat['rejete'])->not->toBeEmpty();
});
