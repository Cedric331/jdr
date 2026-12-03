<?php

declare(strict_types=1);

use App\Services\Dice\DiceRoller;
use App\Systemes\TerreDuMilieu\SheetSchema;

/**
 * Le schema est la derniere barriere entre ce que l'IA propose et ce qui
 * finit en base. Ces tests disent exactement ou passe la frontiere.
 */
beforeEach(function (): void {
    $this->schema = new SheetSchema(new DiceRoller);
});

/*
|--------------------------------------------------------------------------
| Tirage
|--------------------------------------------------------------------------
*/

it('tire six valeurs entre 1 et 20', function (): void {
    $tirage = $this->schema->tirageDeDepart('pisteur');

    expect($tirage['valeurs'])->toHaveCount(6);

    foreach ($tirage['valeurs'] as $valeur) {
        expect($valeur)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(20);
    }
});

it('applique le multiplicateur de fortune du role', function (string $role, float $attendu): void {
    expect($this->schema->multiplicateurDeRole($role))->toBe($attendu);
})->with([
    ['vagabond', 0.5],
    ['Soldat', 1.0],
    ['marchand itinerant', 3.0],
    ['Capitaine de la garde', 10.0],
    ['roi', 50.0],
    // Un role que les regles ne listent pas ne doit ni enrichir ni appauvrir.
    ['jongleur', 1.0],
]);

it('calcule la fortune a partir du jet et du multiplicateur', function (): void {
    $tirage = $this->schema->tirageDeDepart('noble');

    expect($tirage['fortune'])->toBe(
        (int) floor($tirage['jets']['fortune_brute'] * 10.0),
    );
});

/*
|--------------------------------------------------------------------------
| Normalisation, ce que l'IA ne peut pas decider
|--------------------------------------------------------------------------
*/

it('impose les valeurs tirees quand l IA en invente d autres', function (): void {
    [$fiche, $corrections] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'caracteristiques' => [
                'force' => 18, 'endurance' => 18, 'dexterite' => 18,
                'intelligence' => 18, 'perception' => 18, 'charisme' => 18,
            ],
        ],
        valeursTirees: [14, 12, 11, 9, 16, 8],
        fortune: 42,
    );

    $obtenues = array_values($fiche['caracteristiques']);
    sort($obtenues);

    expect($obtenues)->toBe([8, 9, 11, 12, 14, 16])
        ->and($corrections)->toContain('Repartition des caracteristiques remise sur les valeurs tirees.');
});

it('garde la repartition proposee quand elle respecte le tirage', function (): void {
    [$fiche, $corrections] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'caracteristiques' => [
                'force' => 16, 'endurance' => 14, 'dexterite' => 12,
                'intelligence' => 11, 'perception' => 9, 'charisme' => 8,
            ],
        ],
        valeursTirees: [14, 12, 11, 9, 16, 8],
        fortune: 42,
    );

    expect($fiche['caracteristiques']['force'])->toBe(16)
        ->and($fiche['caracteristiques']['charisme'])->toBe(8)
        ->and($corrections)->not->toContain('Repartition des caracteristiques remise sur les valeurs tirees.');
});

it('respecte l intention de l IA en reinjectant les vraies valeurs par rang', function (): void {
    // L'IA veut un personnage fort et peu charismatique, mais s'est servie
    // dans des valeurs qu'elle n'avait pas.
    [$fiche] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'caracteristiques' => [
                'force' => 20, 'endurance' => 17, 'dexterite' => 15,
                'intelligence' => 13, 'perception' => 11, 'charisme' => 5,
            ],
        ],
        valeursTirees: [14, 12, 11, 9, 16, 8],
        fortune: 42,
    );

    expect($fiche['caracteristiques']['force'])->toBe(16)
        ->and($fiche['caracteristiques']['charisme'])->toBe(8);
});

it('applique les bonus de peuple apres la repartition', function (): void {
    [$fiche] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Nain',
            'caracteristiques' => [
                'force' => 14, 'endurance' => 12, 'dexterite' => 11,
                'intelligence' => 9, 'perception' => 16, 'charisme' => 8,
            ],
        ],
        valeursTirees: [14, 12, 11, 9, 16, 8],
        fortune: 42,
    );

    // Nain : +3 Endurance, +2 Force, -1 Charisme.
    expect($fiche['caracteristiques']['force'])->toBe(16)
        ->and($fiche['caracteristiques']['endurance'])->toBe(15)
        ->and($fiche['caracteristiques']['charisme'])->toBe(7);
});

it('plafonne une caracteristique a 20 apres bonus', function (): void {
    [$fiche] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Uruk-hai',
            'caracteristiques' => [
                'force' => 19, 'endurance' => 19, 'dexterite' => 11,
                'intelligence' => 9, 'perception' => 16, 'charisme' => 8,
            ],
        ],
        valeursTirees: [19, 19, 11, 9, 16, 8],
        fortune: 42,
    );

    // Uruk-hai : +3 Force, +3 Endurance. 19 + 3 serait 22.
    expect($fiche['caracteristiques']['force'])->toBe(20)
        ->and($fiche['caracteristiques']['endurance'])->toBe(20);
});

it('calcule les PV a dix plus l endurance', function (): void {
    [$fiche] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Homme',
            // L'IA s'offre des PV genereux.
            'pv' => ['actuels' => 99, 'max' => 99],
            'caracteristiques' => [
                'force' => 14, 'endurance' => 16, 'dexterite' => 11,
                'intelligence' => 9, 'perception' => 12, 'charisme' => 8,
            ],
        ],
        valeursTirees: [14, 12, 11, 9, 16, 8],
        fortune: 42,
    );

    expect($fiche['pv'])->toBe(['actuels' => 26, 'max' => 26]);
});

it('calcule la defense a douze plus la dexterite, bouclier compris', function (): void {
    [$fiche] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'defense' => 40,
            'caracteristiques' => [
                'force' => 14, 'endurance' => 12, 'dexterite' => 16,
                'intelligence' => 9, 'perception' => 11, 'charisme' => 8,
            ],
            'inventaire' => [['nom' => 'Bouclier rond'], ['nom' => 'Hache']],
        ],
        valeursTirees: [14, 12, 11, 9, 16, 8],
        fortune: 42,
    );

    expect($fiche['defense'])->toBe(30); // 12 + 16 + 2
});

it('remet la fortune sur la valeur tiree par le serveur', function (): void {
    [$fiche, $corrections] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'argent_pa' => 5000,
            'caracteristiques' => [
                'force' => 14, 'endurance' => 12, 'dexterite' => 11,
                'intelligence' => 9, 'perception' => 16, 'charisme' => 8,
            ],
        ],
        valeursTirees: [14, 12, 11, 9, 16, 8],
        fortune: 42,
    );

    expect($fiche['argent_pa'])->toBe(42)
        ->and($corrections)->toContain('Fortune de depart remise a la valeur tiree.');
});

it('ne descend jamais le niveau ni l xp sous leur plancher', function (): void {
    [$fiche] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'niveau' => 0,
            'xp' => -50,
            'caracteristiques' => [
                'force' => 14, 'endurance' => 12, 'dexterite' => 11,
                'intelligence' => 9, 'perception' => 16, 'charisme' => 8,
            ],
        ],
        valeursTirees: [14, 12, 11, 9, 16, 8],
        fortune: 42,
    );

    expect($fiche['niveau'])->toBe(1)
        ->and($fiche['xp'])->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Charge portee (regles, section 7)
|--------------------------------------------------------------------------
|
| « Le personnage porte au maximum 5 + Force / 2 emplacements (arrondi a
| l'inferieur). Une arme, une armure ou un objet encombrant occupe
| 1 emplacement ; les petits objets se rangent par lots de 5 dans un
| emplacement. Au-dela : -3 a tous les jets. »
|
*/

function ficheAvec(int $force, array $inventaire): array
{
    return [
        'caracteristiques' => ['force' => $force],
        'inventaire' => $inventaire,
    ];
}

it('compte les emplacements portables a partir de la Force', function (int $force, int $attendu): void {
    expect(SheetSchema::charge(ficheAvec($force, []))['max'])->toBe($attendu);
})->with([
    'Force 8' => [8, 9],
    'Force 11, arrondi a l inferieur' => [11, 10],
    'Force 17' => [17, 13],
]);

it('donne un emplacement a chaque arme et chaque armure', function (): void {
    $charge = SheetSchema::charge(ficheAvec(10, [
        ['nom' => 'Épée', 'degats' => '1d8'],
        ['nom' => 'Arc', 'degats' => '1d6'],
        ['nom' => 'Cotte de mailles', 'protection' => 2],
    ]));

    expect($charge['occupes'])->toBe(3)
        ->and($charge['max'])->toBe(10)
        ->and($charge['surcharge'])->toBeFalse();
});

it('range les petits objets par lots de cinq', function (): void {
    // Six petits objets : un lot plein, et un second a peine entame.
    $charge = SheetSchema::charge(ficheAvec(10, [
        ['nom' => 'Rations', 'quantite' => 3],
        ['nom' => 'Corde'],
        ['nom' => 'Silex'],
        ['nom' => 'Médaillon'],
    ]));

    expect($charge['occupes'])->toBe(2);
});

it('compte les armes identiques une par une, sans les empiler', function (): void {
    // Cinq epees ne se rangent pas comme cinq cailloux.
    $charge = SheetSchema::charge(ficheAvec(10, [
        ['nom' => 'Javelot', 'degats' => '1d6', 'quantite' => 5],
    ]));

    expect($charge['occupes'])->toBe(5);
});

it('suit le drapeau encombrant quand le MJ le pose', function (): void {
    $charge = SheetSchema::charge(ficheAvec(10, [
        ['nom' => 'Coffre de voyage', 'encombrant' => true],
        ['nom' => 'Plume'],
    ]));

    expect($charge['occupes'])->toBe(2);
});

it('signale la surcharge, qui vaut -3 a tous les jets', function (): void {
    // Force 8 : neuf emplacements, dix armes portees.
    $armes = array_fill(0, 10, ['nom' => 'Hache', 'degats' => '1d8']);

    $charge = SheetSchema::charge(ficheAvec(8, $armes));

    expect($charge['occupes'])->toBe(10)
        ->and($charge['max'])->toBe(9)
        ->and($charge['surcharge'])->toBeTrue();
});

it('ne trebuche pas sur un inventaire absent ou mal forme', function (): void {
    expect(SheetSchema::charge([])['occupes'])->toBe(0)
        ->and(SheetSchema::charge([])['max'])->toBe(5)
        // Une entree rendue comme simple chaine reste un objet porte.
        ->and(SheetSchema::charge(ficheAvec(10, ['Une corde', 'Un silex']))['occupes'])->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Age, talents, langues et barre Ombre et Lumiere (version 2 des regles)
|--------------------------------------------------------------------------
|
| Ces quatre-la sont tenus par le SERVEUR, comme les six des et les bonus
| de peuple : l'IA habille, elle ne decide pas de ces nombres.
*/

it('classe un age dans sa categorie, peuple par peuple', function (
    string $peuple, int $age, ?string $attendue,
): void {
    expect($this->schema->categorieDAge($peuple, $age))->toBe($attendue);
})->with([
    // Homme : majeur a 16, age a 60, venerable a 80, mort a 100.
    ['Homme', 15, null],
    ['Homme', 16, 'jeune'],
    ['Homme', 30, 'adulte'],
    ['Homme', 50, 'mur'],
    ['Homme', 60, 'age'],
    ['Homme', 80, 'venerable'],
    ['Homme', 101, null],
    // Nain : les bornes sont tout autres, et c'est bien le sujet.
    ['Nain', 39, null],
    ['Nain', 100, 'adulte'],
    ['Nain', 240, 'venerable'],
    // L'Elfe ne vieillit pas : pas de venerable, pas de maximum.
    ['Elfe', 42, null],
    ['Elfe', 120, 'jeune'],
    ['Elfe', 500, 'adulte'],
    ['Elfe', 1500, 'ancien'],
    ['Elfe', 5000, 'tres-ancien'],
    ['Elfe', 100000, 'tres-ancien'],
]);

it('explique en une phrase pourquoi un age est refuse', function (): void {
    expect($this->schema->refusDAge('Homme', 800))->toContain('100')
        ->and($this->schema->refusDAge('Hobbit', 12))->toContain('33')
        // Un age valable ne donne aucune phrase : c'est ce qui permet a
        // l'appelant de ne tester que le refus.
        ->and($this->schema->refusDAge('Nain', 150))->toBeNull()
        // L'Elfe est immortel : aucun maximum ne peut le refuser.
        ->and($this->schema->refusDAge('Elfe', 9000))->toBeNull();
});

it('applique les effets de l age APRES les bonus de peuple', function (): void {
    // Un Nain venerable : +3 Endurance de peuple, puis −2 Endurance de
    // l'age. L'ordre compte, les regles le disent.
    [$fiche] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Nain',
            'age' => 245,
            'caracteristiques' => [
                'force' => 10, 'endurance' => 10, 'dexterite' => 10,
                'intelligence' => 10, 'perception' => 10, 'charisme' => 10,
            ],
        ],
        valeursTirees: [10, 10, 10, 10, 10, 10],
        fortune: 50,
    );

    expect($fiche['age_categorie'])->toBe('venerable')
        ->and($fiche['caracteristiques']['endurance'])->toBe(11)   // 10 +3 −2
        ->and($fiche['caracteristiques']['force'])->toBe(10)       // 10 +2 −2
        ->and($fiche['caracteristiques']['charisme'])->toBe(12)    // 10 −1 +3
        ->and($fiche['caracteristiques']['intelligence'])->toBe(13); // 10 +3
});

it('ne touche a rien quand l age est impossible', function (): void {
    // L'age a deja ete refuse a la saisie. En inventer un effet ici
    // fabriquerait un personnage que le joueur n'a pas demande.
    [$fiche] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Homme',
            'age' => 800,
            'caracteristiques' => [
                'force' => 10, 'endurance' => 10, 'dexterite' => 10,
                'intelligence' => 10, 'perception' => 10, 'charisme' => 10,
            ],
        ],
        valeursTirees: [10, 10, 10, 10, 10, 10],
        fortune: 50,
    );

    expect($fiche['age_categorie'])->toBeNull()
        ->and($fiche['caracteristiques']['intelligence'])->toBe(10);
});

it('borne les talents a deux et pose langues et barre d ame', function (): void {
    [$fiche, $corrections] = $this->schema->normaliser(
        fiche: [
            'peuple' => 'Hobbit',
            'age' => 50,
            'talents' => ['Cuisine', 'Discrétion', 'Marchandage'],
            'caracteristiques' => [
                'force' => 10, 'endurance' => 10, 'dexterite' => 10,
                'intelligence' => 10, 'perception' => 10, 'charisme' => 10,
            ],
        ],
        valeursTirees: [10, 10, 10, 10, 10, 10],
        fortune: 50,
    );

    expect($fiche['talents'])->toBe(['Cuisine', 'Discrétion'])
        ->and($corrections)->not->toBeEmpty()
        // Une langue de depart est maitrisee, et porte deja les points
        // qui correspondent a ce niveau.
        ->and($fiche['langues'])->toBe([
            ['nom' => 'Parler commun', 'niveau' => 'maitrise', 'points' => 70],
        ])
        // Hobbit : +3 au depart sur la barre (section 20).
        ->and($fiche['ombre_lumiere'])->toBe(3);
});

it('borne la barre Ombre et Lumiere a ses extremes', function (): void {
    foreach ([-99 => -10, 99 => 10, 0 => 0] as $pose => $attendu) {
        [$fiche] = $this->schema->normaliser(
            fiche: [
                'peuple' => 'Homme',
                'ombre_lumiere' => $pose,
                'caracteristiques' => [
                    'force' => 10, 'endurance' => 10, 'dexterite' => 10,
                    'intelligence' => 10, 'perception' => 10, 'charisme' => 10,
                ],
            ],
            valeursTirees: [10, 10, 10, 10, 10, 10],
            fortune: 50,
        );

        expect($fiche['ombre_lumiere'])->toBe($attendu);
    }
});
