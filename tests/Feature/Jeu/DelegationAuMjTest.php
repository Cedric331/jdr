<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\SheetStatus;
use App\Jobs\CreerFicheJob;
use App\Models\Campaign;
use App\Models\User;
use App\Services\Rules\PackImporter;
use App\Systemes\Dnd5e\NormaliseurDnd5e;
use App\Systemes\Dnd5e\SystemeDnd5e;
use App\Systemes\TerreDuMilieu\SystemeTerreDuMilieu;
use Illuminate\Support\Facades\Queue;

/**
 * Le MJ peut creer le personnage EN ENTIER, ou completer ce qui manque
 * (demande de Cedric, 6 decembre 2026). Un formulaire vide est une demande
 * valable ; ce qui en depend ne se delegue pas a moitie (une sous-race sans
 * race, des competences sans classe, un age sans peuple) ; et quand la race,
 * la classe ou le role viennent du MJ, leurs chiffres restent ceux des
 * regles : bonus suivant la race de la fiche, fortune suivant son role, et
 * une invention hors document est refusee en boucle.
 */
beforeEach(function (): void {
    Queue::fake();

    $this->joueur = User::factory()->create();
});

function partieDnd($test): Campaign
{
    $partie = Campaign::factory()->create([
        'ruleset_id' => app(PackImporter::class)->importer(
            dossier: base_path('tests/Fixtures/pack'),
            slug: 'pack-delegation',
            label: 'Pack delegation',
            systeme: 'dnd5e',
        )->id,
    ]);
    $partie->members()->attach($test->joueur->id, ['role' => CampaignRole::Hote->value]);

    return $partie;
}

function partieTdm($test): Campaign
{
    $partie = Campaign::factory()->create();
    $partie->members()->attach($test->joueur->id, ['role' => CampaignRole::Hote->value]);

    return $partie;
}

/**
 * Trois choix ne se deleguent plus (8 decembre 2026) : la race, la classe
 * et le genre disent QUI l'on incarne, et le joueur les garde. Tout le
 * reste se delegue encore.
 */
it('refuse un formulaire de D&D sans race, sans classe et sans genre', function (): void {
    $partie = partieDnd($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $partie->slug), [])
        ->assertSessionHasErrors(['race', 'classe', 'genre']);

    expect($partie->characters()->count())->toBe(0);

    Queue::assertNothingPushed();
});

it('accepte les trois choix seuls en D&D, et delegue tout le reste', function (): void {
    $partie = partieDnd($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $partie->slug), [
            'race' => 'Humain',
            'classe' => 'Guerrier',
            'genre' => 'femme',
        ])
        ->assertSessionHasNoErrors();

    // Les des sont tires et la repartition reste au joueur (ou se delegue
    // a son tour) : la delegation du reste ne saute pas cette marche.
    expect($partie->characters()->sole()->sheet_status)->toBe(SheetStatus::Repartition);

    Queue::assertNothingPushed();
});

/**
 * Depuis que la race est exigee (8 decembre 2026), une sous-race
 * orpheline ne peut plus venir d'une race deleguee : c'est la race
 * manquante que le formulaire refuse, et la dependance n'a plus
 * d'occasion de parler. On garde le cas, le refus a seulement change de
 * champ.
 */
it('refuse une sous-race sans sa race', function (): void {
    $partie = partieDnd($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $partie->slug), [
            'classe' => 'Guerrier',
            'genre' => 'homme',
            'sous_race' => 'Haut-elfe',
        ])
        ->assertSessionHasErrors('race');
});

it('refuse des competences sans classe', function (): void {
    $partie = partieDnd($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $partie->slug), [
            'race' => 'Humain',
            'genre' => 'homme',
            'competences' => ['perception'],
        ])
        ->assertSessionHasErrors('classe');
});

it('applique a la fiche le bonus de la race choisie par le MJ', function (): void {
    // Race deleguee : le bonus ne peut pas venir du tirage, qui a ete fige
    // sans reponse. Il suit la race rendue sur la fiche.
    $tirage = [
        'valeurs' => [15, 14, 13, 12, 10, 8],
        'bonus_race' => [],
    ];

    [$fiche] = app(NormaliseurDnd5e::class)->normaliser(
        fiche: [
            'race' => 'Nain',
            'classe' => 'Guerrier',
            'genre' => 'homme',
            'de_de_vie' => 10,
            'caracteristiques' => [
                'force' => 15, 'dexterite' => 12, 'constitution' => 14,
                'intelligence' => 8, 'sagesse' => 13, 'charisme' => 10,
            ],
        ],
        tirage: $tirage,
        reponses: [],
    );

    // 14 places en Constitution + 2 du nain.
    expect($fiche['caracteristiques']['constitution'])->toBe(16);
});

it('remet le de de vie et les sauvegardes sur ceux de la classe', function (): void {
    [$fiche, $corrections] = app(NormaliseurDnd5e::class)->normaliser(
        fiche: [
            'race' => 'Humain',
            'classe' => 'Guerrier',
            'genre' => 'homme',
            // Le MJ s'est trompe de de et de sauvegardes : la table de la
            // classe s'impose, qu'elle soit choisie par lui ou le joueur.
            'de_de_vie' => 6,
            'maitrises' => ['sauvegardes' => ['intelligence', 'charisme']],
            'caracteristiques' => [
                'force' => 15, 'dexterite' => 12, 'constitution' => 14,
                'intelligence' => 8, 'sagesse' => 13, 'charisme' => 10,
            ],
        ],
        tirage: ['valeurs' => [15, 14, 13, 12, 10, 8], 'bonus_race' => []],
        reponses: [],
    );

    expect($fiche['de_de_vie'])->toBe(10)
        ->and(data_get($fiche, 'maitrises.sauvegardes'))->toBe(['force', 'constitution'])
        ->and(implode(' ', $corrections))->toContain('classe');
});

it('remet la langue supplementaire sur le choix du joueur', function (): void {
    [$fiche, $corrections] = app(NormaliseurDnd5e::class)->normaliser(
        fiche: [
            'race' => 'Elfe',
            'sous_race' => 'Haut-elfe',
            'classe' => 'Magicien',
            'genre' => 'homme',
            // Le MJ a pose « Nain » d'office (constate le 8 decembre 2026) :
            // le choix du joueur s'impose, sans perdre les langues acquises.
            'langues' => ['Commun', 'Elfe', 'Nain'],
            'caracteristiques' => [
                'force' => 8, 'dexterite' => 14, 'constitution' => 12,
                'intelligence' => 15, 'sagesse' => 13, 'charisme' => 10,
            ],
        ],
        tirage: ['valeurs' => [15, 14, 13, 12, 10, 8], 'bonus_race' => []],
        reponses: ['langue_supplementaire' => 'Draconique'],
    );

    expect($fiche['langues'])->toContain('Draconique')
        ->and($fiche['langues'])->toContain('Commun')
        ->and(implode(' ', $corrections))->toContain('Draconique');
});

it('refuse en boucle une race hors document quand elle est deleguee', function (): void {
    $refus = app(SystemeDnd5e::class)->refusDeFiche(
        fiche: ['race' => 'Pixie', 'classe' => 'Guerrier'],
        tirage: ['valeurs' => [15, 14, 13, 12, 10, 8]],
        reponses: [],
        rulesetId: partieDnd($this)->ruleset_id,
    );

    expect(implode(' ', $refus))->toContain('Pixie')
        ->and(implode(' ', $refus))->toContain('n\'est pas');
});

it('ne refuse pas la race du joueur deja imposee a la fiche', function (): void {
    $refus = app(SystemeDnd5e::class)->refusDeFiche(
        fiche: ['race' => 'Nain', 'classe' => 'Guerrier'],
        tirage: ['valeurs' => [15, 14, 13, 12, 10, 8]],
        reponses: ['race' => 'Nain', 'classe' => 'Guerrier'],
        rulesetId: partieDnd($this)->ruleset_id,
    );

    expect($refus)->toBe([]);
});

it('refuse un questionnaire sans peuple, sans role et sans genre', function (): void {
    $partie = partieTdm($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $partie->slug), [
            'talents' => ['', ''],
        ])
        ->assertSessionHasErrors(['peuple', 'role', 'genre']);

    Queue::assertNothingPushed();
});

it('accepte les trois choix seuls a la Terre du Milieu, et delegue le reste', function (): void {
    $partie = partieTdm($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $partie->slug), [
            'peuple' => 'Nain',
            'role' => 'artisan',
            'genre' => 'femme',
            'talents' => ['', ''],
        ])
        ->assertSessionHasNoErrors();

    // Pas de marche de repartition dans ce jeu : la demande part au MJ.
    Queue::assertPushed(CreerFicheJob::class);
});

it('refuse un age sans son peuple', function (): void {
    $partie = partieTdm($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $partie->slug), [
            'role' => 'artisan',
            'genre' => 'homme',
            'age' => 40,
        ])
        ->assertSessionHasErrors('peuple');
});

it('fait suivre la fortune au role choisi par le MJ', function (): void {
    // Role delegue : le tirage portait le multiplicateur ordinaire, et la
    // fiche rend un roi. La bourse suit le roi, pas le vagabond.
    [$fiche] = app(SystemeTerreDuMilieu::class)->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'role' => 'Roi en exil',
            'genre' => 'femme',
            'caracteristiques' => [
                'force' => 16, 'endurance' => 14, 'dexterite' => 12,
                'intelligence' => 11, 'perception' => 9, 'charisme' => 8,
            ],
        ],
        tirage: [
            'valeurs' => [14, 12, 11, 9, 16, 8],
            'fortune' => 42,
            'jets' => ['fortune_brute' => 42, 'multiplicateur' => 1.0],
        ],
        reponses: [],
    );

    expect($fiche['argent_pa'])->toBe(42 * 50);
});

it('garde la fortune du tirage quand le role vient du joueur', function (): void {
    [$fiche] = app(SystemeTerreDuMilieu::class)->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'role' => 'Roi en exil',
            'genre' => 'femme',
            'caracteristiques' => [
                'force' => 16, 'endurance' => 14, 'dexterite' => 12,
                'intelligence' => 11, 'perception' => 9, 'charisme' => 8,
            ],
        ],
        tirage: [
            'valeurs' => [14, 12, 11, 9, 16, 8],
            'fortune' => 42,
            'jets' => ['fortune_brute' => 42, 'multiplicateur' => 1.0],
        ],
        reponses: ['role' => 'soldat'],
    );

    expect($fiche['argent_pa'])->toBe(42);
});

it('refuse en boucle un age delegue hors des bornes du peuple', function (): void {
    $refus = app(SystemeTerreDuMilieu::class)->refusDeFiche(
        fiche: ['peuple' => 'Hobbit', 'age' => 999, 'talents' => ['Pistage', 'Cuisine']],
        tirage: ['valeurs' => [14, 12, 11, 9, 16, 8]],
        reponses: [],
        rulesetId: partieTdm($this)->ruleset_id,
    );

    expect(implode(' ', $refus))->toContain('age');
});

it('refuse un genre hors des deux proposes', function (): void {
    $partie = partieDnd($this);

    $this->actingAs($this->joueur)
        ->post(route('parties.personnage.store', $partie->slug), [
            'genre' => 'autre chose',
        ])
        ->assertSessionHasErrors('genre');
});

it('transmet le genre choisi au brief, et le delegue sinon', function (): void {
    $systeme = app(SystemeDnd5e::class);
    $tirage = ['valeurs' => [15, 14, 13, 12, 10, 8]];

    expect($systeme->briefDeCreation($tirage, ['genre' => 'femme']))
        ->toContain('femme')
        ->not->toContain('Genre : AU CHOIX DU MJ')
        ->and($systeme->briefDeCreation($tirage, []))
        ->toContain('Genre : AU CHOIX DU MJ');
});

it('marque au brief ce qui est au choix du MJ', function (): void {
    $brief = app(SystemeDnd5e::class)->briefDeCreation(
        tirage: ['valeurs' => [15, 14, 13, 12, 10, 8]],
        reponses: [],
    );

    expect($brief)->toContain('Race : AU CHOIX DU MJ')
        ->and($brief)->toContain('Classe : AU CHOIX DU MJ');

    $briefTdm = app(SystemeTerreDuMilieu::class)->briefDeCreation(
        tirage: [
            'valeurs' => [14, 12, 11, 9, 16, 8],
            'fortune' => 42,
            'jets' => ['fortune_brute' => 42, 'multiplicateur' => 1.0],
        ],
        reponses: [],
    );

    expect($briefTdm)->toContain('Peuple : AU CHOIX DU MJ')
        ->and($briefTdm)->toContain('jet brut de 42');
});
