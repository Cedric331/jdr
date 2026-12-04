<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Jeu\FilDeLaPartie;

/**
 * Le fil se charge par FENETRE de tours.
 *
 * Il arrivait en entier, ou presque : deux cents messages a chaque
 * ouverture de la page. Au vingt-neuvieme tour d'une vraie partie, cela
 * fait venir trois heures de recit dont on lit le dernier quart, et la
 * charge ne fait que grossir de seance en seance.
 *
 * Rien de tout cela ne touche la memoire du MJ, qui a ses propres bornes.
 * Les deux fenetres n'ont ni la meme taille ni la meme raison d'etre.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create();
    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id, [
        'role' => CampaignRole::Hote->value,
    ]);

    $this->scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);

    // La scene d'ouverture n'appartient a AUCUN tour : elle est ecrite
    // avant le premier.
    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => null,
        'author_type' => AuthorType::Mj,
        'user_id' => null,
        'content' => 'La scene s\'ouvre sur Bree.',
    ]);

    // Vingt-cinq tours, un message chacun.
    foreach (range(1, 25) as $numero) {
        $tour = Turn::factory()->create([
            'campaign_id' => $this->partie->id,
            'scene_id' => $this->scene->id,
            'number' => $numero,
        ]);

        Message::factory()->create([
            'campaign_id' => $this->partie->id,
            'turn_id' => $tour->id,
            'user_id' => $this->joueur->id,
            'content' => "Action du tour {$numero}.",
        ]);
    }

    $this->fil = app(FilDeLaPartie::class);
});

it('ne sert que les dix derniers tours a l ouverture', function (): void {
    $fenetre = $this->fil->fenetre($this->partie, $this->joueur);

    $tours = collect($fenetre['messages'])->pluck('tour')->unique()->sort()->values();

    expect($tours->all())->toBe(range(16, 25))
        ->and($fenetre['premierTour'])->toBe(16)
        ->and($fenetre['plusAncien'])->toBeTrue();
});

it('rend les tours precedents quand on remonte', function (): void {
    $fenetre = $this->fil->fenetre($this->partie, $this->joueur, avantTour: 16);

    $tours = collect($fenetre['messages'])->pluck('tour')->unique()->sort()->values();

    expect($tours->all())->toBe(range(6, 15))
        ->and($fenetre['premierTour'])->toBe(6)
        ->and($fenetre['plusAncien'])->toBeTrue();
});

/**
 * La scene d'ouverture n'appartient a aucun tour. Sans ce rattrapage au
 * plancher, elle serait la seule chose de la partie qu'on ne pourrait
 * jamais relire.
 */
it('ramasse la scene d ouverture en arrivant au debut', function (): void {
    $fenetre = $this->fil->fenetre($this->partie, $this->joueur, avantTour: 6);

    $contenus = collect($fenetre['messages'])->pluck('contenu');

    expect($contenus)->toContain('La scene s\'ouvre sur Bree.')
        // Et on annonce qu'il n'y a plus rien au-dessus : sans cela, le
        // navigateur redemanderait la meme page indefiniment.
        ->and($fenetre['plusAncien'])->toBeFalse();
});

it('sert la fenetre a la salle, et dit ce qui reste au-dessus', function (): void {
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('filPremierTour', 16)
            ->where('filPlusAncien', true)
            // Dix tours, pas vingt-cinq.
            ->has('messages', 10));
});

/**
 * Deuxieme route du jeu a repondre en JSON, et pour la meme raison que le
 * carnet : une redirection Inertia rendrait la salle entiere et
 * reinitialiserait le fil qu'on est en train de completer.
 */
it('rend les tours precedents en JSON, sans rendre la salle', function (): void {
    $this->actingAs($this->joueur)
        ->getJson(route('parties.fil', [$this->partie, 'avant_tour' => 16]))
        ->assertOk()
        ->assertJsonPath('premierTour', 6)
        ->assertJsonPath('plusAncien', true)
        ->assertJsonCount(10, 'messages');
});

it('refuse le fil a qui n est pas de la partie', function (): void {
    $this->actingAs(User::factory()->create())
        ->getJson(route('parties.fil', [$this->partie, 'avant_tour' => 16]))
        ->assertForbidden();
});

/**
 * Le secret ne se relache pas en paginant : un message prive adresse au MJ
 * par un autre joueur ne doit pas arriver dans une page ancienne.
 */
it('garde le secret des messages prives dans les pages anciennes', function (): void {
    $tiers = User::factory()->create();
    $this->partie->members()->attach($tiers->id, [
        'role' => CampaignRole::Joueur->value,
    ]);

    $tour = $this->partie->turns()->where('number', 10)->first();

    Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'turn_id' => $tour->id,
        'user_id' => $tiers->id,
        'channel' => MessageChannel::PriveMj,
        'content' => 'Je fouille sa bourse en douce.',
    ]);

    $fenetre = $this->fil->fenetre($this->partie, $this->joueur, avantTour: 16);

    expect(collect($fenetre['messages'])->pluck('contenu'))
        ->not->toContain('Je fouille sa bourse en douce.');
});

/*
|--------------------------------------------------------------------------
| Le sommaire : toute la partie, sans son texte
|--------------------------------------------------------------------------
|
| La table des tours en marge du fil ne liste que ce qui est charge, donc
| les dix derniers : au tour cent, elle ne menait pas au tour douze.
*/

it('rend le sommaire de toute la partie, scene par scene', function (): void {
    $sommaire = $this->fil->sommaire($this->partie);

    expect($sommaire)->toHaveCount(1)
        ->and($sommaire[0]['tours'])->toBe(range(1, 25))
        // Des NUMEROS, pas une ligne de texte : mille tours doivent tenir
        // dans quelques kilooctets.
        ->and($sommaire[0])->not->toHaveKey('messages');
});

it('saute a la fenetre qui contient un tour, sans remonter le reste', function (): void {
    $fenetre = $this->fil->fenetre($this->partie, $this->joueur, autourTour: 12);

    $tours = collect($fenetre['messages'])->pluck('tour')->unique()->sort()->values();

    // La fenetre se termine SUR le tour vise : c'est lui qu'on vient lire.
    expect($tours->last())->toBe(12)
        ->and($tours->all())->toBe(range(3, 12))
        ->and($fenetre['plusAncien'])->toBeTrue();
});

it('sert le saut en JSON a qui est de la partie', function (): void {
    $this->actingAs($this->joueur)
        ->getJson(route('parties.fil', [$this->partie, 'autour_tour' => 12]))
        ->assertOk()
        ->assertJsonPath('premierTour', 3);
});

/** Une scene sans aucun tour n'a nulle part ou aller : elle n'y figure pas. */
it('ignore une scene qui n a pas encore de tour', function (): void {
    Scene::factory()->create([
        'campaign_id' => $this->partie->id,
        'number' => 2,
    ]);

    expect($this->fil->sommaire($this->partie))->toHaveCount(1);
});

/*
|--------------------------------------------------------------------------
| Et le retour vers le present
|--------------------------------------------------------------------------
|
| Un saut du sommaire ouvrait la fenetre sur le tour vise, et s'arretait
| la : il passait pour le dernier de la partie, redescendre ne menait nulle
| part, et le lecteur restait enferme dans le passe sans que rien ne le
| dise. Une fenetre ouverte au milieu doit se completer DANS LES DEUX SENS.
*/

it('annonce qu il reste des tours sous la fenetre d un saut', function (): void {
    $fenetre = $this->fil->fenetre($this->partie, $this->joueur, autourTour: 12);

    expect($fenetre['dernierTour'])->toBe(12)
        ->and($fenetre['plusRecent'])->toBeTrue();
});

/** La fenetre par defaut touche le present : il n'y a rien sous elle. */
it('ne promet aucun tour plus recent sur la fenetre vivante', function (): void {
    $fenetre = $this->fil->fenetre($this->partie, $this->joueur);

    expect($fenetre['dernierTour'])->toBe(25)
        ->and($fenetre['plusRecent'])->toBeFalse();
});

/**
 * Les tours les PLUS PROCHES, et non les dix derniers de la partie : trie a
 * l'envers, la limite aurait saute tout l'entre-deux.
 */
it('sert les dix tours qui suivent, dans l ordre', function (): void {
    $fenetre = $this->fil->fenetre($this->partie, $this->joueur, apresTour: 12);

    $tours = collect($fenetre['messages'])->pluck('tour')->unique()->sort()->values();

    expect($tours->all())->toBe(range(13, 22))
        ->and($fenetre['dernierTour'])->toBe(22)
        ->and($fenetre['plusRecent'])->toBeTrue();
});

it('voit la fin de la partie quand il ne reste rien dessous', function (): void {
    $fenetre = $this->fil->fenetre($this->partie, $this->joueur, apresTour: 20);

    expect($fenetre['dernierTour'])->toBe(25)
        ->and($fenetre['plusRecent'])->toBeFalse();
});

it('sert la suite en JSON a qui est de la partie', function (): void {
    $this->actingAs($this->joueur)
        ->getJson(route('parties.fil', [$this->partie, 'apres_tour' => 12]))
        ->assertOk()
        ->assertJsonPath('dernierTour', 22)
        ->assertJsonPath('plusRecent', true);
});
