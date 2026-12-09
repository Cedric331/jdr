<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\CampaignStatus;
use App\Enums\SheetStatus;
use App\Events\MessagePosted;
use App\Events\PlayerReady;
use App\Jobs\ResoudreTourJob;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Invitation;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;

/**
 * Critere de passage de la phase 1 :
 * « deux joueurs echangent en direct dans une partie ».
 *
 * Ce test parcourt le chemin complet, de la creation de la partie a
 * l'echange : invitation, creation des personnages, scene d'ouverture,
 * puis les trois canaux. Il ne touche jamais la vraie API, le faux
 * fournisseur rend des reponses programmees.
 */
it('fait jouer deux joueurs ensemble, de l invitation a l echange', function (): void {
    Event::fake([MessagePosted::class, PlayerReady::class]);

    // La resolution du tour a ses propres tests : ici on verifie seulement
    // qu'elle est DECLENCHEE.
    Bus::fake([ResoudreTourJob::class]);

    $mj = new FakeNarrationProvider;
    app()->instance(NarrationProvider::class, $mj);

    AiModel::factory()
        ->pour(AiUsage::Narration)
        ->defautPour(AiUsage::Narration)
        ->avecPrix(3, 15)
        ->create(['model_id' => 'modele-test', 'min_cacheable_tokens' => 10]);

    Ruleset::factory()->create();

    /*
    |----------------------------------------------------------------------
    | 1. L'hote cree sa partie. Elle nait en brouillon.
    |----------------------------------------------------------------------
    */
    $hote = User::factory()->create(['name' => 'Cedric']);

    $this->actingAs($hote)->post(route('parties.store'), [
        'title' => 'Les Ombres de Bree',
        'world_prompt' => 'Troisieme Age, ton sombre.',
    ]);

    $partie = Campaign::firstWhere('title', 'Les Ombres de Bree');

    expect($partie->status)->toBe(CampaignStatus::Brouillon)
        ->and($partie->tourCourant())->toBeNull();

    /*
    |----------------------------------------------------------------------
    | 2. Il fabrique un lien d'invitation.
    |----------------------------------------------------------------------
    */
    $this->actingAs($hote)->post(route('parties.invitations.store', $partie));

    // Le lien se prend tel qu'il est envoye a l'hote : la base, elle, ne
    // garde que l'empreinte du jeton.
    $jeton = basename(parse_url(session('invitation')['lien'], PHP_URL_PATH));

    /*
    |----------------------------------------------------------------------
    | 3. Un second joueur s'inscrit par ce lien et entre dans la partie.
    |    Il est sur sa propre machine : la session de l'hote n'est pas la
    |    sienne, sans quoi le middleware `guest` le renverrait.
    |----------------------------------------------------------------------
    */
    auth()->logout();

    $this->post(route('inscription.store', $jeton), [
        'name' => 'Elwen',
        'email' => 'elwen@exemple.fr',
        'password' => 'motdepasse-solide',
        'password_confirmation' => 'motdepasse-solide',
        'cgu' => true,
        'age_minimum' => true,
    ])->assertRedirect(route('parties.show', $partie));

    $joueur = User::firstWhere('email', 'elwen@exemple.fr');

    expect($partie->members()->count())->toBe(2);

    /*
    |----------------------------------------------------------------------
    | 4. Chacun decrit son personnage. Un appel par fiche, pas un de plus.
    |----------------------------------------------------------------------
    */
    $mj->repondra(narration: '', cloture: ficheDeTest('Cedric le Pisteur'));
    $mj->repondra(narration: '', cloture: ficheDeTest('Elwen des Bois'));

    $this->actingAs($hote)->post(route('parties.personnage.store', $partie), [
        'peuple' => 'Homme',
        'role' => 'pisteur',
        'genre' => 'femme',
        'age' => 34,
        'talents' => ['Pistage', 'Arc'],
        'origine' => 'Le Nord',
        'lieu_depart' => 'Bree',
        'motivation' => 'Veiller sur les routes',
        'description' => 'Taciturne, connait les chemins.',
    ]);

    $this->actingAs($joueur)->post(route('parties.personnage.store', $partie), [
        'peuple' => 'Elfe',
        'role' => 'pisteur',
        'genre' => 'femme',
        'age' => 420,
        'talents' => ['Arc', 'Discrétion'],
        'motivation' => 'Retrouver un frere disparu',
        'description' => 'Archere sylvaine.',
    ]);

    $fiches = $partie->playerCharacters()->get();

    expect($fiches)->toHaveCount(2)
        ->and($fiches->every(fn (Character $c) => $c->sheet_status === SheetStatus::Prete))->toBeTrue()
        // Les des ont ete lances par le serveur, jamais par l'IA.
        ->and($fiches->first()->valeursTirees())->toHaveCount(6);

    /*
    |----------------------------------------------------------------------
    | 5. L'hote lance la partie : la scene d'ouverture s'ecrit.
    |----------------------------------------------------------------------
    */
    $mj->repondra(
        narration: 'La pluie bat les volets du Poney Fringant. Un homme vous attend.',
        cloture: [
            'titre_scene' => 'Au Poney Fringant',
            'journal' => [
                [
                    'type' => 'lieu',
                    'cle' => 'poney-fringant',
                    'titre' => 'Le Poney Fringant',
                    'contenu' => 'Auberge de Bree, salle basse enfumee.',
                ],
                [
                    'type' => 'pnj',
                    'cle' => 'homme-au-capuchon',
                    'titre' => 'L homme au capuchon',
                    'contenu' => 'Attend dans le coin sombre. Sait quelque chose.',
                ],
            ],
        ],
    );

    $this->actingAs($hote)->post(route('parties.lancer', $partie));

    $partie->refresh();

    expect($partie->status)->toBe(CampaignStatus::EnCours)
        ->and($partie->scenes()->count())->toBe(1)
        ->and($partie->sceneCourante()->title)->toBe('Au Poney Fringant')
        ->and($partie->journalEntries()->count())->toBe(2)
        // Le premier tour est ouvert, et les deux joueurs y sont attendus.
        ->and($partie->tourCourant())->not->toBeNull()
        ->and($partie->tourCourant()->participants()->count())->toBe(2);

    /*
    |----------------------------------------------------------------------
    | 6. Les deux joueurs echangent sur les trois canaux.
    |----------------------------------------------------------------------
    */
    $this->actingAs($hote)->post(route('parties.messages.store', $partie), [
        'contenu' => 'Je pousse la porte du Poney Fringant.',
        'canal' => 'public',
    ]);

    $this->actingAs($joueur)->post(route('parties.messages.store', $partie), [
        'contenu' => 'Je reste en arriere et surveille la salle.',
        'canal' => 'public',
    ]);

    $this->actingAs($joueur)->post(route('parties.messages.store', $partie), [
        'contenu' => 'Je glisse la main vers la bourse du marchand.',
        'canal' => 'prive_mj',
    ]);

    $this->actingAs($hote)->post(route('parties.messages.store', $partie), [
        'contenu' => 'On fait une pause dans dix minutes ?',
        'canal' => 'hors_jeu',
    ]);

    /*
    |----------------------------------------------------------------------
    | 7. Chacun voit ce qu'il doit voir, et rien de plus.
    |----------------------------------------------------------------------
    */
    $this->actingAs($hote)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page
            // La scene d'ouverture, les deux publics et le hors-jeu : le
            // prive du second joueur ne lui est pas montre.
            ->has('messages', 4)
            ->where('partie.estHote', true));

    $this->actingAs($joueur)
        ->get(route('parties.show', $partie))
        ->assertInertia(fn ($page) => $page
            // Les memes, plus son propre message prive.
            ->has('messages', 5)
            ->where('partie.estHote', false));

    /*
    |----------------------------------------------------------------------
    | 8. Les deux valident : le tour part en resolution.
    |----------------------------------------------------------------------
    */
    $this->actingAs($hote)->post(route('parties.tour.valider', $partie));

    expect($partie->tourCourant()->tousOntRepondu())->toBeFalse();

    $this->actingAs($joueur)->post(route('parties.tour.valider', $partie));

    expect($partie->tourCourant()->fresh()->tousOntRepondu())->toBeTrue()
        ->and($partie->tourCourant()->fresh()->doitEtreResolu())->toBeTrue();

    Bus::assertDispatched(ResoudreTourJob::class);

    /*
    |----------------------------------------------------------------------
    | 9. Le compte des appels : deux fiches, une ouverture. Pas un de plus.
    |----------------------------------------------------------------------
    */
    expect($partie->aiCalls()->count())->toBe(3);

    Event::assertDispatchedTimes(PlayerReady::class, 2);
});

/**
 * Fiche minimale rendue par le MJ, dans la forme de `rendre_fiche`.
 *
 * @return array<string, mixed>
 */
function ficheDeTest(string $nom): array
{
    return [
        'nom' => $nom,
        'peuple' => 'Homme',
        'origine' => 'Bree',
        'role' => 'Pisteur',
        'genre' => 'femme',
        'caracteristiques' => [
            'force' => 13, 'endurance' => 12, 'dexterite' => 14,
            'intelligence' => 10, 'perception' => 15, 'charisme' => 9,
        ],
        'inventaire' => [
            ['nom' => 'Arc court', 'degats' => '1d6', 'solidite' => 10],
            ['nom' => 'Rations', 'quantite' => 3],
        ],
        'resume' => 'Vous connaissez les routes mieux que les gens qui les empruntent.',
    ];
}
