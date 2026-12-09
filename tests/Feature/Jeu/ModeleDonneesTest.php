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

    // 16 000 et non 8 000 : une narration ne se tronque JAMAIS, et la
    // plus longue reponse mesuree en vraie partie faisait 8 726 tokens
    // pour un tour entier. Le double de ce maximum laisse la marge qu'il
    // faut sans etre un chiffre en l'air.
    expect($partie->reglage('max_tokens'))->toBe(16000)
        ->and($partie->reglage('minuteur_secondes'))->toBe(180)
        // « long » par defaut : c'est le reglage qui decide de ce que le MJ
        // ecrit, donc de l'essentiel du cout, et brider le recit pour
        // quelques dollars par mois n'a pas de sens.
        ->and($partie->reglage('longueur_narration'))->toBe('long')
        ->and((float) $partie->reglage('budget_seance_usd'))->toBe(5.0);
});

/**
 * Les modeles ne sont plus figes dans les reglages : une partie qui n'en
 * impose aucun suit le defaut du registre, qui se pilote depuis Filament.
 */
it('ne fige aucun modele dans les reglages par defaut', function (): void {
    $partie = Campaign::factory()->create();

    expect($partie->reglage('modele_narration'))->toBeNull()
        ->and($partie->reglage('modele_resume'))->toBeNull();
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

    // Hote administrateur : les images lui sont reservees, et c'est bien
    // les DEUX interrupteurs qu'on teste ici.
    $sansRien = Campaign::factory()->create([
        'owner_id' => User::factory()->admin()->create()->id,
    ]);
    $avecPartie = Campaign::factory()->avecImages()->create([
        'owner_id' => User::factory()->admin()->create()->id,
    ]);

    expect($sansRien->imagesActivees())->toBeFalse()
        ->and($avecPartie->imagesActivees())->toBeFalse();

    interrupteurGlobal('images_enabled', true);

    expect($sansRien->fresh()->imagesActivees())->toBeFalse()
        ->and($avecPartie->fresh()->imagesActivees())->toBeTrue();
});
