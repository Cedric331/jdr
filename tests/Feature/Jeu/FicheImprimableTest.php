<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;

/**
 * La fiche sur papier : chacun n'imprime que la sienne.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create([
        'owner_id' => $this->joueur->id,
        'status' => CampaignStatus::EnCours,
    ]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);

    $this->fiche = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Haldor',
    ]);
});

it('rend la fiche du joueur, prete a imprimer', function (): void {
    $this->actingAs($this->joueur)
        ->get(route('parties.personnage.imprimer', $this->partie))
        ->assertOk()
        ->assertSee('Haldor')
        ->assertSee('Caractéristiques')
        // Les PV laissent un blanc : les actuels se vivent au crayon.
        ->assertSee('Points de vie');
});

it('ne rend rien a qui n a pas de personnage ici', function (): void {
    $sansFiche = User::factory()->create();
    $this->partie->members()->attach($sansFiche->id, ['role' => CampaignRole::Joueur->value]);

    $this->actingAs($sansFiche)
        ->get(route('parties.personnage.imprimer', $this->partie))
        ->assertNotFound();
});

it('refuse la fiche a qui n est pas a la table', function (): void {
    $etranger = User::factory()->create();

    $this->actingAs($etranger)
        ->get(route('parties.personnage.imprimer', $this->partie))
        ->assertForbidden();
});
