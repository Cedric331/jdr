<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;

it('cree une partie complete avec ses relations', function (): void {
    $hote = User::factory()->create();
    $partie = Campaign::factory()->create(['owner_id' => $hote->id]);
    $partie->members()->attach($hote->id, ['role' => CampaignRole::Hote->value]);

    $scene = Scene::factory()->create(['campaign_id' => $partie->id]);
    $tour = Turn::factory()->create([
        'campaign_id' => $partie->id,
        'scene_id' => $scene->id,
    ]);

    expect($partie->ruleset)->toBeInstanceOf(Ruleset::class)
        ->and($partie->owner->id)->toBe($hote->id)
        ->and($partie->sceneCourante()?->id)->toBe($scene->id)
        ->and($partie->tourCourant()?->id)->toBe($tour->id);
});

it('reconnait l hote d une partie', function (): void {
    $hote = User::factory()->create();
    $joueur = User::factory()->create();
    $etranger = User::factory()->create();

    $partie = Campaign::factory()->create(['owner_id' => $hote->id]);
    $partie->members()->attach($hote->id, ['role' => CampaignRole::Hote->value]);
    $partie->members()->attach($joueur->id, ['role' => CampaignRole::Joueur->value]);

    expect($hote->estHoteDe($partie))->toBeTrue()
        ->and($joueur->estHoteDe($partie))->toBeFalse()
        ->and($joueur->participeA($partie))->toBeTrue()
        ->and($etranger->participeA($partie))->toBeFalse();
});

it('applique les reglages par defaut d une partie', function (): void {
    $partie = Campaign::factory()->create();

    expect($partie->reglage('max_tokens'))->toBe(900)
        ->and($partie->reglage('modele_narration'))->toBe('claude-sonnet-5')
        ->and($partie->reglage('modele_resume'))->toBe('claude-haiku-4-5');
});

it('calcule les points de vie selon les regles', function (): void {
    $personnage = Character::factory()->create();

    $endurance = $personnage->caracteristique('endurance');

    // Regles, section 5 : le personnage a 10 + Endurance points de vie.
    expect($personnage->pvMax())->toBe(10 + $endurance)
        ->and($personnage->estGravementBlesse())->toBeFalse();
});

it('detecte une blessure grave au quart des points de vie', function (): void {
    $personnage = Character::factory()->gravementBlesse()->create();

    expect($personnage->estGravementBlesse())->toBeTrue();
});

it('garde le module images eteint tant que les deux interrupteurs ne sont pas actifs', function (): void {
    config()->set('jdr.images.enabled', false);

    $sansRien = Campaign::factory()->create();
    $avecPartie = Campaign::factory()->avecImages()->create();

    expect($sansRien->imagesActivees())->toBeFalse()
        ->and($avecPartie->imagesActivees())->toBeFalse();

    config()->set('jdr.images.enabled', true);

    expect($sansRien->fresh()->imagesActivees())->toBeFalse()
        ->and($avecPartie->fresh()->imagesActivees())->toBeTrue();
});
