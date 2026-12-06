<?php

declare(strict_types=1);

use App\Enums\CampaignStatus;
use App\Enums\JournalType;
use App\Enums\TurnStatus;
use App\Models\Campaign;
use App\Models\JournalEntry;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ContextBuilder;

/**
 * Les quetes s'ouvrent et se ferment (6 decembre 2026) : le MJ recoit, a
 * l'oree de chaque scene nouvelle, la liste des fils encore ouverts. Au
 * dixieme fil, une quete promise en seance deux ne revenait jamais, non
 * par decision, mais par oubli.
 */
beforeEach(function (): void {
    $hote = User::factory()->create();

    $this->partie = Campaign::factory()->create([
        'owner_id' => $hote->id,
        'status' => CampaignStatus::EnCours,
    ]);

    // Deux scenes : le rappel ne tombe qu'a l'oree d'une scene NOUVELLE.
    Scene::factory()->create(['campaign_id' => $this->partie->id, 'number' => 1]);
    $scene = Scene::factory()->create(['campaign_id' => $this->partie->id, 'number' => 2]);

    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
        'status' => TurnStatus::Ouvert,
        'number' => 5,
    ]);

    JournalEntry::factory()->create([
        'campaign_id' => $this->partie->id,
        'type' => JournalType::Quete,
        'key' => 'retrouver-le-colporteur',
        'title' => 'Retrouver le colporteur disparu',
        'status' => 'en cours',
    ]);
    JournalEntry::factory()->create([
        'campaign_id' => $this->partie->id,
        'type' => JournalType::Quete,
        'key' => 'escorter-la-caravane',
        'title' => 'Escorter la caravane',
        'status' => 'accomplie',
    ]);
});

function blocTourCourantDe($tour): string
{
    return collect(app(ContextBuilder::class)->construire($tour->fresh())->blocs)
        ->firstWhere('nom', 'tour_courant')
        ->contenu;
}

it('rappelle les quetes ouvertes a l oree d une scene nouvelle, sans les soldees', function (): void {
    $bloc = blocTourCourantDe($this->tour);

    expect($bloc)
        ->toContain('quetes_en_suspens')
        ->toContain('Retrouver le colporteur disparu')
        ->not->toContain('Escorter la caravane');
});

it('se tait une fois la scene entamee', function (): void {
    Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->tour->scene_id,
        'status' => TurnStatus::Resolu,
        'number' => 4,
    ]);

    expect(blocTourCourantDe($this->tour))->not->toContain('quetes_en_suspens');
});
