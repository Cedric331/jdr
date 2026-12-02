<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\Loyaute;
use App\Enums\SceneStatus;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Companion;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\TurnOutcomeApplier;

/**
 * Compagnons, troupes et montures (regles, section 21).
 *
 * « Des PNJ simplifies : ils peuvent combattre, mourir, deserter ou
 * trahir. » Le MJ n'envoie que ce qui change : lui faire relister toute sa
 * suite a chaque tour couterait des tokens de sortie, et un oubli
 * effacerait quelqu'un.
 */
beforeEach(function (): void {
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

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

it('recrute un compagnon et le rattache a son proprietaire', function (): void {
    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'compagnons' => [[
            'nom' => 'Faelon',
            'genre' => 'compagnon',
            'proprietaire' => 'Brór',
            'valeur_combat' => 12,
            'pv' => 22,
            'pv_max' => 22,
            'arme' => 'Lance (1d6)',
            'loyaute' => 'amical',
        ]],
    ]);

    $faelon = Companion::firstWhere('name', 'Faelon');

    expect($faelon)->not->toBeNull()
        ->and($faelon->character_id)->toBe($this->pj->id)
        ->and($faelon->loyalty)->toBe(Loyaute::Amical);
});

it('ne change que ce que le MJ envoie', function (): void {
    $faelon = Companion::factory()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Faelon',
        'hp' => 22,
        'weapon' => 'Lance (1d6)',
    ]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'compagnons' => [['nom' => 'Faelon', 'pv' => 9]],
    ]);

    // L'arme n'etait pas dans la cloture : elle ne doit pas disparaitre.
    expect($faelon->fresh()->hp)->toBe(9)
        ->and($faelon->fresh()->weapon)->toBe('Lance (1d6)');
});

it('borne les PV d un compagnon a son maximum', function (): void {
    $faelon = Companion::factory()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Faelon',
        'hp' => 10,
        'hp_max' => 22,
    ]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'compagnons' => [['nom' => 'Faelon', 'pv' => 999]],
    ]);

    expect($faelon->fresh()->hp)->toBe(22);
});

it('ne ressuscite jamais un compagnon mort', function (): void {
    $faelon = Companion::factory()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Faelon',
        'alive' => false,
    ]);

    $resultat = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'compagnons' => [['nom' => 'Faelon', 'pv' => 20, 'mort' => false]],
    ]);

    expect($faelon->fresh()->alive)->toBeFalse()
        ->and($resultat['rejete'])->not->toBeEmpty();
});

it('efface une troupe tombee a zero combattant', function (): void {
    $dizaine = Companion::factory()->troupe()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Dizaine de la porte est',
    ]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'compagnons' => [['nom' => 'Dizaine de la porte est', 'nombre' => 0]],
    ]);

    // Une troupe sans combattant n'existe plus, que le MJ ait pense a le
    // dire ou non.
    expect($dizaine->fresh()->alive)->toBeFalse();
});

it('rappelle la suite au MJ, et seulement les vivants', function (): void {
    Companion::factory()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Faelon',
    ]);

    Companion::factory()->create([
        'campaign_id' => $this->partie->id,
        'name' => 'Berion',
        'alive' => false,
    ]);

    $contexte = app(ContextBuilder::class)->construire($this->tour->fresh());
    $assemble = collect($contexte->blocs)->map->contenu->implode("\n");

    expect($assemble)->toContain('Faelon')
        ->and($assemble)->not->toContain('Berion');
});

it('fait baisser la loyaute d un cran, et dit quand elle a rompu', function (): void {
    expect(Loyaute::Amical->enDessous())->toBe(Loyaute::Neutre)
        ->and(Loyaute::Neutre->enDessous())->toBe(Loyaute::Mefiant)
        // Au plus bas, on y reste : il n'y a rien sous l'ennemi jure.
        ->and(Loyaute::EnnemiJure->enDessous())->toBe(Loyaute::EnnemiJure)
        // « A Hostile, la troupe deserte ou se retourne contre lui. »
        ->and(Loyaute::Hostile->aRompu())->toBeTrue()
        ->and(Loyaute::Mefiant->aRompu())->toBeFalse();
});
