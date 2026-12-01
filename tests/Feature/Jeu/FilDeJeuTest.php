<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\ImageStatus;
use App\Events\DiceRolled;
use App\Events\ImageReady;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\DiceRoll;
use App\Models\Image;
use App\Models\User;

/**
 * Ce que le fil doit montrer.
 *
 * Les regles (section 1) sont explicites : tous les jets sont faits avec un
 * script ET AFFICHES. Un total sans son detail ne se verifie pas, il faut
 * les des, le modificateur et la difficulte annoncee.
 */
beforeEach(function (): void {
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);

    $this->pj = Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'name' => 'Elwen',
    ]);
});

it('expose chaque jet avec son detail complet', function (): void {
    DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'character_id' => $this->pj->id,
        'expression' => '1d20+4',
        'results' => [['des' => 20, 'resultats' => [13]]],
        'modifier' => 4,
        'total' => 17,
        'difficulty' => 15,
        'critical_success' => false,
        'critical_failure' => false,
        'reason' => 'Crochetage',
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->has('jets', 1)
            ->where('jets.0.expression', '1d20+4')
            ->where('jets.0.des', [13])
            ->where('jets.0.modificateur', 4)
            ->where('jets.0.total', 17)
            ->where('jets.0.difficulte', 15)
            ->where('jets.0.reussi', true)
            ->where('jets.0.personnage', 'Elwen')
            ->where('jets.0.raison', 'Crochetage')
            // La date permet au fil de replacer le jet entre l'action qui
            // l'a provoque et la narration qui en decoule.
            ->has('jets.0.date'));
});

it('signale une reussite critique et un echec critique', function (): void {
    DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'character_id' => $this->pj->id,
        'expression' => '1d20',
        'results' => [['des' => 20, 'resultats' => [20]]],
        'modifier' => 0,
        'total' => 20,
        'difficulty' => 12,
        'critical_success' => true,
    ]);

    DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'character_id' => $this->pj->id,
        'expression' => '1d20',
        'results' => [['des' => 20, 'resultats' => [1]]],
        'modifier' => 0,
        'total' => 1,
        'difficulty' => 12,
        'critical_failure' => true,
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->has('jets', 2)
            ->where('jets.0.critique', true)
            ->where('jets.1.echecCritique', true));
});

it('laisse un jet sans difficulte sans verdict', function (): void {
    // Degats, soins, butin : il n'y a rien a reussir ou a rater.
    DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'character_id' => $this->pj->id,
        'expression' => '1d8+2',
        'results' => [['des' => 8, 'resultats' => [5]]],
        'modifier' => 2,
        'total' => 7,
        'difficulty' => null,
        'reason' => 'Degats',
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('jets.0.reussi', null)
            ->where('jets.0.difficulte', null));
});

it('donne au fil la meme forme pour un jet relu et un jet recu en direct', function (): void {
    $jet = DiceRoll::factory()->create([
        'campaign_id' => $this->partie->id,
        'character_id' => $this->pj->id,
        'expression' => '1d20+4',
        'results' => [['des' => 20, 'resultats' => [13]]],
        'modifier' => 4,
        'total' => 17,
        'difficulty' => 15,
    ]);

    $diffuse = (new DiceRolled($jet))->broadcastWith()['jet'];

    $relu = null;
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(function ($page) use (&$relu) {
            $relu = $page->toArray()['props']['jets'][0];
        });

    // Si les deux formes divergeaient, un jet changerait d'apparence au
    // rechargement de la page.
    expect(array_keys($relu))->toEqualCanonicalizing(array_keys($diffuse))
        ->and($relu['total'])->toBe($diffuse['total'])
        ->and($relu['des'])->toBe($diffuse['des']);
});

it('expose les illustrations generees avec leur date', function (): void {
    $image = Image::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => ImageStatus::Generee,
        'path' => 'illustrations/test.png',
        'prompt' => 'dark fantasy painting of a rainy inn',
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->has('images', 1)
            ->where('images.0.prompt', 'dark fantasy painting of a rainy inn')
            ->has('images.0.url')
            ->has('images.0.date'));

    expect((new ImageReady($image))->broadcastWith()['image'])
        ->toHaveKeys(['id', 'url', 'prompt', 'date']);
});

it('ne montre pas une illustration qui n est pas encore generee', function (): void {
    Image::factory()->create([
        'campaign_id' => $this->partie->id,
        'status' => ImageStatus::EnAttente,
        'path' => null,
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->has('images', 0));
});

/*
|--------------------------------------------------------------------------
| La charge portee
|--------------------------------------------------------------------------
*/

it('joint a la fiche le compte des emplacements occupes', function (): void {
    // L'inventaire sans son compte ne dit pas ce qui compte vraiment : la
    // surcharge vaut -3 a tous les jets (regles, section 7).
    $this->pj->update(['sheet' => [
        'caracteristiques' => ['force' => 12],
        'pv' => ['actuels' => 24, 'max' => 24],
        'inventaire' => [
            ['nom' => 'Épée', 'degats' => '1d8'],
            ['nom' => 'Armure de cuir', 'protection' => 1],
            ['nom' => 'Rations', 'quantite' => 3],
        ],
    ]]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('maFiche.sheet.charge.occupes', 3)
            ->where('maFiche.sheet.charge.max', 11)
            ->where('maFiche.sheet.charge.surcharge', false));
});
