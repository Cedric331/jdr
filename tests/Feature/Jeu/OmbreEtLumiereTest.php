<?php

declare(strict_types=1);

use App\Enums\CharacterStatus;
use App\Enums\SceneStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\TurnOutcomeApplier;

/**
 * La barre Ombre et Lumiere (regles, section 20).
 *
 * Elle bouge par DEPLACEMENT et non par valeur absolue : le MJ raconte un
 * acte, il ne tient pas un compteur. Lui faire renvoyer un total
 * l'obligerait a se souvenir du precedent, et une erreur figerait l'ame du
 * personnage pour le reste de la partie.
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
});

function ameA(Character $pj, int $valeur): void
{
    $fiche = $pj->sheet;
    $fiche['ombre_lumiere'] = $valeur;
    $pj->forceFill(['sheet' => $fiche])->save();
}

it('deplace l ame sans que le MJ ait a tenir le compte', function (): void {
    ameA($this->pj, 1);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [[
            'personnage' => 'Brór',
            'ombre_lumiere' => 2,
            'raison' => 'Il a epargne le garde desarme.',
        ]],
    ]);

    expect(data_get($this->pj->fresh()->sheet, 'ombre_lumiere'))->toBe(3);
});

it('refuse un deplacement hors des bornes du document', function (): void {
    ameA($this->pj, 0);

    $resultat = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [[
            'personnage' => 'Brór',
            'ombre_lumiere' => 9,
        ]],
    ]);

    // « Vers la Lumiere (+1 a +3) », « vers l'Ombre (−1 a −3) » : au-dela,
    // ce n'est plus un acte, c'est une erreur.
    expect(data_get($this->pj->fresh()->sheet, 'ombre_lumiere'))->toBe(0)
        ->and($resultat['rejete'])->not->toBeEmpty();
});

it('ne laisse jamais la barre sortir de −10 et +10', function (): void {
    ameA($this->pj, -8);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [[
            'personnage' => 'Brór',
            'ombre_lumiere' => -3,
        ]],
    ]);

    expect(data_get($this->pj->fresh()->sheet, 'ombre_lumiere'))->toBe(-10);
});

it('perd dans l Ombre le personnage arrive au fond de la barre', function (): void {
    ameA($this->pj, -8);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [[
            'personnage' => 'Brór',
            'ombre_lumiere' => -3,
            'raison' => 'Il a livre le village aux Orques.',
        ]],
    ]);

    // Une fin sans retour, et elle ne depend pas plus de la vigilance du MJ
    // que la mort a 0 PV n'en depend.
    expect($this->pj->fresh()->status)->toBe(CharacterStatus::Perdu);
});

it('ajoute un talent sans effacer les anciens', function (): void {
    $fiche = $this->pj->sheet;
    $fiche['talents'] = ['Hache'];
    $this->pj->forceFill(['sheet' => $fiche])->save();

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'modifications_personnages' => [[
            'personnage' => 'Brór',
            'talents_ajoutes' => ['Forge', 'Hache'],
        ]],
    ]);

    // Le MJ n'a pas a relister ce que le personnage avait deja, et un
    // doublon ne doit pas creer une seconde ligne.
    expect(data_get($this->pj->fresh()->sheet, 'talents'))->toBe(['Hache', 'Forge']);
});
