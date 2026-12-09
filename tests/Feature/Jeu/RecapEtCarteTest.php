<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\SheetStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;
use App\Services\Gm\ToolRegistry;

/**
 * Trois petits soins du 9 decembre 2026 : le recap s'efface, la carte est
 * un objet du jeu, et la meteo a un vocabulaire ferme.
 */
beforeEach(function (): void {
    $this->hote = User::factory()->create();
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create([
        'owner_id' => $this->hote->id,
        'status' => CampaignStatus::EnCours,
    ]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
});

it('laisse l hote effacer le recapitulatif, et lui seul', function (): void {
    $this->partie->forceFill([
        'settings' => [
            ...$this->partie->settings,
            'recap_seance' => 'Vous etiez a Bree.',
            'recap_seance_titre' => 'Précédemment',
        ],
    ])->save();

    $this->actingAs($this->joueur)
        ->delete(route('parties.recap.supprimer', $this->partie))
        ->assertForbidden();

    $this->actingAs($this->hote)
        ->delete(route('parties.recap.supprimer', $this->partie))
        ->assertRedirect();

    expect($this->partie->fresh()->reglage('recap_seance'))->toBeNull();
});

it('reconnait une carte dans l inventaire, au mot entier', function (): void {
    $avec = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'sheet' => ['inventaire' => [
            ['nom' => 'Corde de chanvre'],
            ['nom' => 'Carte de la région'],
        ]],
    ]);

    $sans = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        // « Pancarte » n'est pas une carte : la comparaison est au mot.
        'sheet' => ['inventaire' => [['nom' => 'Pancarte de bois'], 'Torche']],
    ]);

    expect($avec->possedeUneCarte())->toBeTrue()
        ->and($sans->possedeUneCarte())->toBeFalse();
});

it('dit a la salle qui tient une carte, et le serveur continue de la dresser pour tous', function (): void {
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'sheet_status' => SheetStatus::Prete,
        'sheet' => ['inventaire' => [['nom' => 'Carte marine']]],
    ]);
    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        'sheet_status' => SheetStatus::Prete,
        'sheet' => ['inventaire' => [['nom' => 'Torche']]],
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('partie.carteEnMain', true));

    $this->actingAs($this->hote)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('partie.carteEnMain', false));

    // La route du JSON, elle, reste ouverte a tout membre : c'est
    // l'AFFICHAGE qui est gage par l'objet, jamais la collecte.
    $this->actingAs($this->hote)
        ->get(route('parties.carte', $this->partie))
        ->assertOk();
});

it('ferme le vocabulaire de la meteo dans le schema de cloture', function (): void {
    $schema = app(ToolRegistry::class)->definitionCloture($this->partie);

    $meteo = $schema['input_schema']['properties']['temps']['properties']['meteo'];

    expect($meteo['enum'])->toContain('pluie', 'orage', 'neige', 'soleil')
        ->and($meteo['description'])->toContain('CHAQUE changement');
});
