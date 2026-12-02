<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\SceneStatus;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Ruleset;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Gm\ContextBuilder;
use App\Services\Gm\TurnOutcomeApplier;

/**
 * Les jauges secretes des menaces (regles, sections 16 et 22).
 *
 * « Chaque grande menace a une jauge secrete de 4 a 6 etapes, qui avance
 * avec le temps et les echecs du joueur. Quand elle est pleine, la menace
 * frappe, que le joueur s'y soit prepare ou non. »
 *
 * C'est le seul secret du jeu sans echeance : un jet cache finit toujours
 * par etre revele, une jauge ne se revele pas, elle frappe.
 */
beforeEach(function (): void {
    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => Ruleset::factory()->create([
            'core_prompt' => str_repeat('Regle condensee. ', 50),
        ])->id,
    ]);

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

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
    ]);
});

function avancer(array $menaces): void
{
    app(TurnOutcomeApplier::class)->appliquer(test()->tour, ['menaces' => $menaces]);
}

it('tient le total a la place du MJ', function (): void {
    avancer([['cle' => 'siege', 'titre' => 'Le siège d’Osgiliath', 'etapes' => 5]]);
    avancer([['cle' => 'siege', 'avance_de' => 2]]);
    avancer([['cle' => 'siege', 'avance_de' => 1]]);

    // Le MJ dit de combien elle progresse, jamais le total : sans cela il
    // devrait s'en souvenir d'un tour sur l'autre.
    expect($this->partie->fresh()->menaces()[0])
        ->toMatchArray(['cle' => 'siege', 'avancement' => 3, 'etapes' => 5]);
});

it('ne laisse pas une jauge depasser ses etapes', function (): void {
    avancer([['cle' => 'siege', 'etapes' => 4]]);
    avancer([['cle' => 'siege', 'avance_de' => 99]]);

    expect($this->partie->fresh()->menaces()[0]['avancement'])->toBe(4);
});

it('ramene l avancement quand la jauge retrecit', function (): void {
    avancer([['cle' => 'siege', 'etapes' => 6]]);
    avancer([['cle' => 'siege', 'avance_de' => 5]]);
    avancer([['cle' => 'siege', 'etapes' => 4]]);

    // Une jauge 5/4 ne veut rien dire : retrecir la jauge ramene aussi
    // l'avancement sous son nouveau plafond.
    expect($this->partie->fresh()->menaces()[0])
        ->toMatchArray(['etapes' => 4, 'avancement' => 4]);
});

it('refuse une jauge hors des bornes du document', function (): void {
    $resultat = app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'menaces' => [['cle' => 'eclair', 'etapes' => 2]],
    ]);

    // « De 4 a 6 etapes » : une jauge de deux crans frapperait avant que la
    // table ait eu le temps de la voir venir.
    expect($this->partie->fresh()->menaces()[0]['etapes'])->toBe(4)
        ->and($resultat['rejete'])->not->toBeEmpty();
});

it('efface une menace ecartee', function (): void {
    avancer([['cle' => 'siege', 'etapes' => 4]]);
    avancer([['cle' => 'siege', 'ecartee' => true]]);

    expect($this->partie->fresh()->menaces())->toBeEmpty();
});

it('previent le MJ quand la jauge est pleine', function (): void {
    avancer([['cle' => 'siege', 'titre' => 'Le siège', 'etapes' => 4]]);
    avancer([['cle' => 'siege', 'avance_de' => 4]]);

    $contexte = app(ContextBuilder::class)->construire($this->tour->fresh());
    $assemble = collect($contexte->blocs)->map->contenu->implode("\n");

    expect($assemble)->toContain('Le siège')
        ->and($assemble)->toContain('PLEINE');
});

it('ne laisse jamais une menace atteindre les joueurs', function (): void {
    avancer([[
        'cle' => 'traitre',
        'titre' => 'Dorgil vend la barricade',
        'etapes' => 5,
        'note' => 'Il a deja parle a un messager',
    ]]);

    // Une jauge qui partirait au navigateur cesserait d'etre une menace :
    // elle serait lisible dans la console avant d'avoir frappe.
    $reponse = $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie));

    expect($reponse->content())->not->toContain('Dorgil vend la barricade')
        ->and($reponse->content())->not->toContain('traitre');
});
