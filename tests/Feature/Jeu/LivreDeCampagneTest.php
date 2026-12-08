<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\CampaignStatus;
use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;

/**
 * Le livre de la campagne : l'histoire PARTAGEE, reliee pour le papier.
 * Seul le recit public y entre ; un livre se prete.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create([
        'owner_id' => $this->joueur->id,
        'status' => CampaignStatus::Terminee,
        'title' => 'Les Cendres de Fornost',
    ]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);

    $scene = Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'number' => 1,
        'title' => 'La Lampe Borgne',
    ]);
    $tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $scene->id,
        'number' => 1,
    ]);

    Message::factory()->for($this->partie)->create([
        'turn_id' => $tour->id,
        'author_type' => AuthorType::Mj,
        'user_id' => null,
        'channel' => MessageChannel::Public,
        'content' => "La salle sent la biere et la tourbe.\n\n« Fermez la porte », grogne l'aubergiste.",
    ]);
    Message::factory()->for($this->partie)->create([
        'turn_id' => $tour->id,
        'user_id' => $this->joueur->id,
        'channel' => MessageChannel::PriveMj,
        'content' => 'Je glisse la carte volee sous la table.',
    ]);
});

it('relie le recit public en chapitres, repliques marquees', function (): void {
    $this->actingAs($this->joueur)
        ->get(route('parties.livre', $this->partie))
        ->assertOk()
        ->assertSee('Les Cendres de Fornost')
        ->assertSee('La Lampe Borgne')
        ->assertSee('la biere et la tourbe', false)
        ->assertSee('replique', false)
        // Les prives n'entrent pas dans un livre : il se prete.
        ->assertDontSee('la carte volee');
});

/**
 * Une histoire en cours se relie aussi (8 decembre 2026) : une campagne
 * de trois mois se relit en route, le livre n'est pas une recompense de
 * fin. La page de titre dit alors qu'elle se poursuit, au lieu de faire
 * croire qu'elle est close.
 */
it('relie aussi une histoire qui s ecrit encore, sans la dire finie', function (): void {
    $this->partie->update(['status' => CampaignStatus::EnCours]);

    $this->actingAs($this->joueur)
        ->get(route('parties.livre', $this->partie))
        ->assertOk()
        ->assertSee('Une chronique commencée', false)
        ->assertSee('qui se poursuit')
        ->assertDontSee('Une chronique jouée', false);
});

it('ne relie rien tant qu aucune scene n est ouverte', function (): void {
    $vierge = Campaign::factory()->create();
    $vierge->members()->attach($this->joueur->id, ['role' => 'joueur']);

    $this->actingAs($this->joueur)
        ->get(route('parties.livre', $vierge))
        ->assertNotFound();
});

it('refuse le livre a qui n etait pas a la table', function (): void {
    $etranger = User::factory()->create();

    $this->actingAs($etranger)
        ->get(route('parties.livre', $this->partie))
        ->assertForbidden();
});
