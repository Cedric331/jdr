<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;

/**
 * La recherche dans le fil, pour les joueurs : « comment s'appelait le
 * forgeron, deja ? » Elle ne voit que ce que CE joueur peut lire, memes
 * scopes que le fil.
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

    Message::factory()->for($this->partie)->create([
        'user_id' => $this->hote->id,
        'channel' => MessageChannel::Public,
        'content' => 'Le forgeron Brandir vous salue depuis son enclume.',
    ]);
    Message::factory()->for($this->partie)->create([
        'user_id' => $this->hote->id,
        'channel' => MessageChannel::PriveMj,
        'content' => 'Le forgeron cache une dague sous son tablier.',
    ]);
});

it('trouve dans le recit et rend un extrait avec son tour', function (): void {
    $reponse = $this->actingAs($this->joueur)
        ->getJson(route('parties.recherche', $this->partie).'?q=forgeron')
        ->assertOk()
        ->json('resultats');

    expect($reponse)->toHaveCount(1)
        ->and($reponse[0]['extrait'])->toContain('Brandir');
});

it('ne fouille jamais les prives des autres', function (): void {
    $reponse = $this->actingAs($this->joueur)
        ->getJson(route('parties.recherche', $this->partie).'?q=dague')
        ->assertOk()
        ->json('resultats');

    expect($reponse)->toBeEmpty();
});

it('refuse la recherche a qui n est pas a la table', function (): void {
    $etranger = User::factory()->create();

    $this->actingAs($etranger)
        ->getJson(route('parties.recherche', $this->partie).'?q=forgeron')
        ->assertForbidden();
});
