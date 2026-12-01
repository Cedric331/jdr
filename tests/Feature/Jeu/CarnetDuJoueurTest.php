<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignRole;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\PlayerNote;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Jeu\TurnService;

/**
 * Le carnet personnel d'un joueur.
 *
 * C'est la troisieme chose du projet a ne JAMAIS entrer dans un prompt,
 * avec le canal hors-jeu et les messages prives des autres. Un joueur doit
 * pouvoir y ecrire « je crois que le forgeron ment » sans que le MJ
 * l'apprenne, et sans que la table le lise par-dessus son epaule.
 */
beforeEach(function (): void {
    $this->hote = User::factory()->create(['name' => 'Cedric']);
    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
});

/*
|--------------------------------------------------------------------------
| Ecrire
|--------------------------------------------------------------------------
*/

it('enregistre le carnet d un joueur', function (): void {
    $this->actingAs($this->joueur)
        ->putJson(route('parties.notes', $this->partie), [
            'contenu' => 'Le forgeron a detourne le regard.',
        ])
        ->assertOk()
        // L'heure vient du serveur : c'est la seule preuve qu'a le joueur
        // que son texte est bien parti.
        ->assertJsonStructure(['enregistreA']);

    $this->assertDatabaseHas('player_notes', [
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'Le forgeron a detourne le regard.',
    ]);
});

it('reecrit le carnet au lieu d en ouvrir un second', function (): void {
    $url = route('parties.notes', $this->partie);

    $this->actingAs($this->joueur)->putJson($url, ['contenu' => 'Premier jet.']);
    $this->actingAs($this->joueur)->putJson($url, ['contenu' => 'Deuxieme jet.'])->assertOk();

    // Un carnet n'a pas d'historique : c'est un brouillon, pas un journal.
    expect(PlayerNote::where('campaign_id', $this->partie->id)->count())->toBe(1)
        ->and(PlayerNote::where('user_id', $this->joueur->id)->value('content'))
        ->toBe('Deuxieme jet.');
});

it('accepte un carnet qu on efface', function (): void {
    PlayerNote::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'A oublier.',
    ]);

    $this->actingAs($this->joueur)
        ->putJson(route('parties.notes', $this->partie), ['contenu' => ''])
        ->assertOk();

    // Laravel ramene une chaine vide a null : un carnet efface est un
    // carnet vide, pas une ligne a supprimer. Le joueur retrouve sa page
    // telle qu'il l'a laissee, blanche.
    expect(PlayerNote::where('user_id', $this->joueur->id)->value('content'))->toBeNull();
});

it('refuse un carnet demesure', function (): void {
    $this->actingAs($this->joueur)
        ->putJson(route('parties.notes', $this->partie), [
            'contenu' => str_repeat('a', 20001),
        ])
        ->assertStatus(422);

    $this->assertDatabaseCount('player_notes', 0);
});

it('refuse le carnet a qui n est pas de la partie', function (): void {
    $this->actingAs(User::factory()->create())
        ->putJson(route('parties.notes', $this->partie), ['contenu' => 'Bonjour.'])
        ->assertForbidden();

    $this->assertDatabaseCount('player_notes', 0);
});

/*
|--------------------------------------------------------------------------
| Lire, et seulement le sien
|--------------------------------------------------------------------------
*/

it('ne sert a chacun que son propre carnet', function (): void {
    PlayerNote::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'Le forgeron ment.',
    ]);
    PlayerNote::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->hote->id,
        'content' => 'Penser a relancer la quete du puits.',
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('notes', 'Le forgeron ment.'));

    $this->actingAs($this->hote)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('notes', 'Penser a relancer la quete du puits.'));
});

it('ne laisse meme pas l hote lire le carnet d un joueur', function (): void {
    PlayerNote::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'Je ne fais pas confiance a Cedric.',
    ]);

    // Il n'existe aucun chemin vers le carnet d'un autre : l'hote n'a pas
    // de privilege ici, le sien est simplement vide.
    $this->actingAs($this->hote)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('notes', ''));
});

/*
|--------------------------------------------------------------------------
| Et surtout : jamais dans le prompt
|--------------------------------------------------------------------------
*/

it('tient le carnet entierement hors du prompt', function (): void {
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->partie->update([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
    ]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);

    PlayerNote::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'content' => 'Je crois que le forgeron ment sur le puits.',
    ]);

    $tour = app(TurnService::class)->ouvrir($this->partie->fresh());

    $tout = collect(app(ContextBuilder::class)->construire($tour)->blocs)
        ->pluck('contenu')
        ->implode("\n");

    // Pas « envoye puis ignore » : jamais charge depuis la base. Un joueur
    // qui soupconne un PNJ ne doit pas voir le MJ reagir a son soupcon.
    expect($tout)->not->toContain('le forgeron ment');
});
