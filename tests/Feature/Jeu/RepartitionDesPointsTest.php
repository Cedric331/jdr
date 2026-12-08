<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\SheetStatus;
use App\Jobs\CreerFicheJob;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Rules\PackImporter;
use App\Systemes\Dnd5e\NormaliseurDnd5e;
use Illuminate\Support\Facades\Queue;

/**
 * Le tirage de D&D est un CAPITAL (decision du 5 decembre 2026) : la somme
 * des six 4d6, que le joueur repartit lui-meme avant l'envoi au MJ, ou que
 * le MJ repartit s'il delegue. Rien ne part a l'API tant que le joueur n'a
 * pas tranche. La Terre du Milieu, elle, ne bouge pas : ses regles ecrites
 * placent les six d20 tels quels.
 */
beforeEach(function (): void {
    Queue::fake();

    $this->joueur = User::factory()->create(['name' => 'Cedric']);

    $this->partie = Campaign::factory()->create([
        'ruleset_id' => app(PackImporter::class)->importer(
            dossier: base_path('tests/Fixtures/pack'),
            slug: 'pack-repartition',
            label: 'Pack repartition',
            systeme: 'dnd5e',
        )->id,
    ]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);
});

function demanderUnOccultiste($test): void
{
    $test->actingAs($test->joueur)
        ->post(route('parties.personnage.store', $test->partie->slug), [
            'race' => 'Humain',
            'classe' => 'Occultiste',
            'genre' => 'homme',
        ])
        ->assertSessionHasNoErrors();
}

it('tire les des et attend la repartition sans rien envoyer au MJ', function (): void {
    demanderUnOccultiste($this);

    $personnage = $this->partie->characters()->sole();

    expect($personnage->sheet_status)->toBe(SheetStatus::Repartition)
        ->and($personnage->creation_roll['valeurs'])->toHaveCount(6);

    // Rien ne part tant que le joueur n'a pas tranche : c'est tout le point.
    Queue::assertNothingPushed();
});

it('envoie au MJ la repartition du joueur quand la somme fait le capital', function (): void {
    demanderUnOccultiste($this);

    $personnage = $this->partie->characters()->sole();
    $capital = array_sum($personnage->creation_roll['valeurs']);

    // Une repartition valide quel que soit le tirage : tout au minimum,
    // puis le reste verse de gauche a droite sans depasser 18.
    $placees = array_fill_keys(
        ['force', 'dexterite', 'constitution', 'intelligence', 'sagesse', 'charisme'],
        3,
    );
    $reste = $capital - 18;

    foreach ($placees as $carac => $valeur) {
        $ajout = min(15, $reste);
        $placees[$carac] += $ajout;
        $reste -= $ajout;
    }

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.repartir', $this->partie->slug), [
            'caracteristiques' => $placees,
        ])
        ->assertSessionHasNoErrors();

    $personnage->refresh();

    // `toEqual` et non `toBe` : l'ordre des cles est celui du jeu, pas
    // celui du formulaire, et seules les paires comptent.
    expect($personnage->sheet_status)->toBe(SheetStatus::EnAttente)
        ->and($personnage->creation_answers['repartition'])->toEqual($placees);

    Queue::assertPushed(CreerFicheJob::class, 1);
});

it('refuse une somme qui ne fait pas le capital, sans rien payer', function (): void {
    demanderUnOccultiste($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.repartir', $this->partie->slug), [
            'caracteristiques' => [
                'force' => 18, 'dexterite' => 18, 'constitution' => 18,
                'intelligence' => 18, 'sagesse' => 18, 'charisme' => 18,
            ],
        ])
        ->assertSessionHasErrors('caracteristiques');

    expect($this->partie->characters()->sole()->sheet_status)
        ->toBe(SheetStatus::Repartition);

    Queue::assertNothingPushed();
});

it('refuse une caracteristique hors bornes', function (): void {
    demanderUnOccultiste($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.repartir', $this->partie->slug), [
            'caracteristiques' => [
                'force' => 20, 'dexterite' => 3, 'constitution' => 3,
                'intelligence' => 3, 'sagesse' => 3, 'charisme' => 3,
            ],
        ])
        ->assertSessionHasErrors();

    Queue::assertNothingPushed();
});

it('laisse le MJ placer quand le joueur delegue', function (): void {
    demanderUnOccultiste($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.repartir', $this->partie->slug), [
            'deleguer' => true,
        ])
        ->assertSessionHasNoErrors();

    $personnage = $this->partie->characters()->sole();

    expect($personnage->sheet_status)->toBe(SheetStatus::EnAttente)
        ->and($personnage->creation_answers)->not->toHaveKey('repartition');

    Queue::assertPushed(CreerFicheJob::class, 1);
});

/*
 * L'ecran de repartition permet de rouvrir ses reponses, et c'est le seul
 * moment ou l'on peut renvoyer le formulaire a volonte : si ce renvoi
 * retirait les des, ce serait une relance deguisee, celle que les deux jeux
 * interdisent. Changer de race change le bonus, jamais les des.
 */
it('ne retire jamais les des, meme en modifiant ses reponses pendant la repartition', function (): void {
    demanderUnOccultiste($this);

    $premierTirage = $this->partie->characters()->sole()->creation_roll;

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $this->partie->slug), [
            'race' => 'Nain',
            'sous_race' => 'Nain des collines',
            'classe' => 'Magicien',
            'genre' => 'homme',
        ])
        ->assertSessionHasNoErrors();

    $personnage = $this->partie->characters()->sole();

    expect($personnage->sheet_status)->toBe(SheetStatus::Repartition)
        ->and($personnage->creation_roll['valeurs'])->toEqual($premierTirage['valeurs'])
        ->and($personnage->creation_roll['jets'])->toEqual($premierTirage['jets'])
        // Le bonus, lui, suit la nouvelle race : c'est tout ce qui bouge.
        ->and($personnage->creation_roll['bonus_race'])
        ->not->toEqual($premierTirage['bonus_race']);

    Queue::assertNothingPushed();
});

it('garde a la Terre du Milieu son envoi direct au MJ', function (): void {
    $tdm = Campaign::factory()->create();
    $tdm->members()->attach($this->joueur->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $tdm->slug), [
            'peuple' => 'Nain',
            'role' => 'artisan',
            'genre' => 'femme',
            'age' => 120,
            'talents' => ['Forge', 'Hache'],
        ])
        ->assertSessionHasNoErrors();

    expect($tdm->characters()->sole()->sheet_status)->toBe(SheetStatus::EnAttente);

    Queue::assertPushed(CreerFicheJob::class, 1);
});

/*
|--------------------------------------------------------------------------
| Le normaliseur, verrou final
|--------------------------------------------------------------------------
*/

it('impose la repartition du joueur a ce que rend le MJ', function (): void {
    [$fiche] = app(NormaliseurDnd5e::class)->normaliser(
        fiche: [
            'race' => 'Humain', 'classe' => 'Occultiste', 'de_de_vie' => 8,
            // Le MJ a ignore le placement du joueur : il est redresse.
            'caracteristiques' => [
                'force' => 18, 'dexterite' => 3, 'constitution' => 3,
                'intelligence' => 3, 'sagesse' => 3, 'charisme' => 3,
            ],
        ],
        tirage: ['valeurs' => [15, 14, 13, 12, 10, 8], 'bonus_race' => []],
        reponses: ['race' => 'Humain', 'classe' => 'Occultiste', 'repartition' => [
            'force' => 3, 'dexterite' => 10, 'constitution' => 14,
            'intelligence' => 12, 'sagesse' => 15, 'charisme' => 18,
        ]],
    );

    expect($fiche['caracteristiques'])->toBe([
        'force' => 3, 'dexterite' => 10, 'constitution' => 14,
        'intelligence' => 12, 'sagesse' => 15, 'charisme' => 18,
    ]);
});

it('ramene au capital exact une repartition trop genereuse du MJ', function (): void {
    [$fiche, $corrections] = app(NormaliseurDnd5e::class)->normaliser(
        fiche: [
            'race' => 'Humain', 'classe' => 'Occultiste', 'de_de_vie' => 8,
            // 90 points places pour un capital de 72 : l'exces se reprend.
            'caracteristiques' => [
                'force' => 18, 'dexterite' => 18, 'constitution' => 18,
                'intelligence' => 12, 'sagesse' => 12, 'charisme' => 12,
            ],
        ],
        tirage: ['valeurs' => [15, 14, 13, 12, 10, 8], 'bonus_race' => []],
        // Race et classe repondues : le bonus reste celui du tirage, fige
        // vide ici expres. Des reponses vides seraient une DELEGATION, et
        // le bonus suivrait la race de la fiche.
        reponses: ['race' => 'Humain', 'classe' => 'Occultiste'],
    );

    expect(array_sum($fiche['caracteristiques']))->toBe(72)
        ->and(max($fiche['caracteristiques']))->toBeLessThanOrEqual(18)
        ->and(min($fiche['caracteristiques']))->toBeGreaterThanOrEqual(3)
        ->and(implode(' ', $corrections))->toContain('capital');
});

it('accepte une repartition libre du MJ qui respecte le capital', function (): void {
    [$fiche, $corrections] = app(NormaliseurDnd5e::class)->normaliser(
        fiche: [
            'race' => 'Humain', 'classe' => 'Occultiste', 'de_de_vie' => 8,
            // 72 points, places librement : plus une permutation du tirage,
            // et c'est desormais permis.
            'caracteristiques' => [
                'force' => 8, 'dexterite' => 12, 'constitution' => 12,
                'intelligence' => 12, 'sagesse' => 10, 'charisme' => 18,
            ],
        ],
        tirage: ['valeurs' => [15, 14, 13, 12, 10, 8], 'bonus_race' => []],
        // Race et classe repondues : le bonus reste celui du tirage, fige
        // vide ici expres. Des reponses vides seraient une DELEGATION, et
        // le bonus suivrait la race de la fiche.
        reponses: ['race' => 'Humain', 'classe' => 'Occultiste'],
    );

    expect($fiche['caracteristiques']['charisme'])->toBe(18)
        ->and(array_sum($fiche['caracteristiques']))->toBe(72)
        ->and(implode(' ', $corrections))->not->toContain('capital');
});
