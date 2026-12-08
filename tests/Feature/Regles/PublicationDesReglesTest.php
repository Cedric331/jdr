<?php

declare(strict_types=1);

use App\Filament\Resources\Rulesets\Pages\ListRulesets;
use App\Models\RuleSection;
use App\Models\Ruleset;
use App\Models\User;
use Livewire\Livewire;

/**
 * Une version CREUSE ne se publie pas.
 *
 * Deux versions sans la moindre section, nees d'essais, ont ete publiees en
 * local le 4 decembre 2026 : tout banc d'essai qui s'y est epingle a joue
 * sans regles, et rien ne le signalait. Les importeurs refusent de fabriquer
 * une telle version ; ce garde couvre les autres chemins au moment ou la
 * coquille deviendrait dangereuse, c'est-a-dire a la publication.
 */
it('refuse de publier une version sans section', function (): void {
    $coquille = Ruleset::factory()->brouillon()->create();

    expect($coquille->estPubliable())->toBeFalse()
        ->and($coquille->motifDeNonPublication())->toContain('section');
});

it('refuse de publier une version au prompt condense vide', function (): void {
    $coquille = Ruleset::factory()->brouillon()->create(['core_prompt' => '   ']);
    RuleSection::factory()->create(['ruleset_id' => $coquille->id]);

    expect($coquille->estPubliable())->toBeFalse()
        ->and($coquille->motifDeNonPublication())->toContain('condensé');
});

it('publie une version qui porte un condense et des sections', function (): void {
    $version = Ruleset::factory()->brouillon()->create();
    RuleSection::factory()->create(['ruleset_id' => $version->id]);

    expect($version->estPubliable())->toBeTrue()
        ->and($version->motifDeNonPublication())->toBeNull();
});

it('bloque la publication d une coquille depuis l administration', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $coquille = Ruleset::factory()->brouillon()->create();

    Livewire::test(ListRulesets::class)
        ->callTableAction('publier', $coquille);

    // L'action a refuse : la version reste en brouillon.
    expect($coquille->fresh()->published_at)->toBeNull();
});

it('laisse l administration publier une version saine, et la depublier', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $version = Ruleset::factory()->brouillon()->create();
    RuleSection::factory()->create(['ruleset_id' => $version->id]);

    Livewire::test(ListRulesets::class)
        ->callTableAction('publier', $version);

    expect($version->fresh()->published_at)->not->toBeNull();

    // Depublier reste toujours permis, coquille ou pas : retirer une
    // version de l'offre ne met personne en danger.
    Livewire::test(ListRulesets::class)
        ->callTableAction('publier', $version->fresh());

    expect($version->fresh()->published_at)->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Reserver a l'administration
|--------------------------------------------------------------------------
*/

it('reserve une version publiee, ce qui la depublie, puis la rend au brouillon', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $version = Ruleset::factory()->create();
    RuleSection::factory()->create(['ruleset_id' => $version->id]);

    Livewire::test(ListRulesets::class)
        ->callTableAction('reserver', $version);

    $version->refresh();

    // Les deux etats s'excluent : reservee, elle cesse d'etre publiee,
    // sinon elle serait a la fois offerte a tous et cachee au public.
    expect($version->reserved_at)->not->toBeNull()
        ->and($version->published_at)->toBeNull();

    Livewire::test(ListRulesets::class)
        ->callTableAction('reserver', $version->fresh());

    $version->refresh();

    expect($version->reserved_at)->toBeNull()
        ->and($version->published_at)->toBeNull();
});

it('refuse de reserver une coquille, comme il refuse de la publier', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $coquille = Ruleset::factory()->brouillon()->create();

    Livewire::test(ListRulesets::class)
        ->callTableAction('reserver', $coquille);

    expect($coquille->fresh()->reserved_at)->toBeNull();
});

it('leve la reserve quand la version se publie', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => true]));

    $version = Ruleset::factory()->reservee()->create();
    RuleSection::factory()->create(['ruleset_id' => $version->id]);

    Livewire::test(ListRulesets::class)
        ->callTableAction('publier', $version);

    $version->refresh();

    expect($version->published_at)->not->toBeNull()
        ->and($version->reserved_at)->toBeNull();
});
