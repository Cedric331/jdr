<?php

declare(strict_types=1);

use App\Systemes\Dnd5e\FicheDnd5e;
use App\Systemes\Dnd5e\NormaliseurDnd5e;
use App\Systemes\Dnd5e\SystemeDnd5e;

/**
 * La fiche de D&D 5e : ce qui s'y trouve, et ce qui s'en deduit.
 *
 * La regle du projet s'applique ici comme ailleurs : le MJ raconte, le
 * serveur compte. Un modificateur, un bonus de maitrise, un degre de
 * difficulte de sort sont des calculs que le MJ ferait mal et qu'il
 * faudrait lui faire renvoyer en tokens de SORTIE, les plus chers.
 */
beforeEach(function (): void {
    $this->normaliseur = new NormaliseurDnd5e;
});

function ficheBrute(array $champs = []): array
{
    return [
        'nom' => 'Thalin',
        'race' => 'Nain',
        'classe' => 'Guerrier',
        'de_de_vie' => 10,
        'maitrises' => ['sauvegardes' => ['force', 'constitution']],
        'caracteristiques' => [
            'force' => 15, 'dexterite' => 13, 'constitution' => 14,
            'intelligence' => 12, 'sagesse' => 10, 'charisme' => 8,
        ],
        ...$champs,
    ];
}

function tirageBrut(array $champs = []): array
{
    return ['valeurs' => [15, 14, 13, 12, 10, 8], ...$champs];
}

/**
 * Le mode « joueur ayant repondu » : depuis la delegation totale
 * (6 decembre 2026), des reponses vides signifient AU CHOIX DU MJ, et le
 * bonus suivrait alors la race de la fiche. Ces tests-ci verifient l'autre
 * mode, celui ou le tirage a fige les chiffres du choix du joueur.
 */
function reponsesBrutes(): array
{
    return ['race' => 'Nain', 'classe' => 'Guerrier'];
}

/*
|--------------------------------------------------------------------------
| Les calculs que le MJ ne doit pas faire
|--------------------------------------------------------------------------
*/

/**
 * `(valeur - 10) / 2` arrondi vers le BAS, y compris sous 10 : 9 donne -1,
 * pas 0. L'arrondi de PHP sur un entier negatif va vers zero, et s'en
 * remettre a lui aurait rendu tous les personnages faibles meilleurs qu'ils
 * ne sont.
 */
it('calcule le modificateur, y compris sous dix', function (int $valeur, int $attendu): void {
    expect(FicheDnd5e::modificateur($valeur))->toBe($attendu);
})->with([
    [1, -5], [3, -4], [7, -2], [8, -1], [9, -1], [10, 0], [11, 0],
    [12, 1], [15, 2], [18, 4], [20, 5], [30, 10],
]);

it('donne le bonus de maitrise de chaque niveau', function (): void {
    expect(FicheDnd5e::bonusDeMaitrise(1))->toBe(2)
        ->and(FicheDnd5e::bonusDeMaitrise(4))->toBe(2)
        ->and(FicheDnd5e::bonusDeMaitrise(5))->toBe(3)
        ->and(FicheDnd5e::bonusDeMaitrise(17))->toBe(6)
        ->and(FicheDnd5e::bonusDeMaitrise(20))->toBe(6)
        // Hors bornes : on ne leve pas, on borne. Un niveau aberrant ne
        // doit pas faire echouer tout un tour de table.
        ->and(FicheDnd5e::bonusDeMaitrise(0))->toBe(2)
        ->and(FicheDnd5e::bonusDeMaitrise(99))->toBe(6);
});

it('deduit sauvegardes, competences et perception passive', function (): void {
    $deduit = FicheDnd5e::deduit([
        'niveau' => 5,
        'caracteristiques' => [
            'force' => 16, 'dexterite' => 14, 'constitution' => 14,
            'intelligence' => 10, 'sagesse' => 12, 'charisme' => 8,
        ],
        'maitrises' => [
            'sauvegardes' => ['force', 'constitution'],
            'competences' => ['athletisme', 'perception'],
        ],
    ]);

    expect($deduit['bonus_maitrise'])->toBe(3)
        ->and($deduit['modificateurs']['force'])->toBe(3)
        // Maitrisee : +3 de modificateur, +3 de maitrise.
        ->and($deduit['sauvegardes']['force'])->toBe(6)
        // Pas maitrisee : le modificateur seul.
        ->and($deduit['sauvegardes']['dexterite'])->toBe(2)
        ->and($deduit['competences']['athletisme'])->toBe(6)
        ->and($deduit['competences']['discretion'])->toBe(2)
        // 10 + Sagesse (+1) + maitrise (+3).
        ->and($deduit['perception_passive'])->toBe(14)
        ->and($deduit['initiative'])->toBe(2);
});

/**
 * L'expertise double le bonus de maitrise. C'est l'aptitude du roublard et
 * du barde, et le MJ l'oublierait un jet sur deux.
 */
it('double le bonus de maitrise sur une expertise', function (): void {
    $deduit = FicheDnd5e::deduit([
        'niveau' => 1,
        'caracteristiques' => ['dexterite' => 16] + array_fill_keys(FicheDnd5e::CARACTERISTIQUES, 10),
        'maitrises' => [
            'competences' => ['discretion'],
            'expertises' => ['discretion'],
        ],
    ]);

    expect($deduit['competences']['discretion'])->toBe(3 + 2 * 2);
});

/*
|--------------------------------------------------------------------------
| Ce que le serveur impose
|--------------------------------------------------------------------------
*/

/*
 * Depuis le 5 decembre 2026, le tirage est un CAPITAL : la somme des six
 * jets. Une repartition qui la depasse est ramenee au capital exact, dans
 * les bornes, et non plus remise sur les six valeurs une a une.
 */
it('impose le capital tire, quelle que soit la repartition rendue', function (): void {
    [$fiche, $corrections] = $this->normaliseur->normaliser(
        ficheBrute(['caracteristiques' => array_fill_keys(FicheDnd5e::CARACTERISTIQUES, 18)]),
        tirageBrut(),
        reponsesBrutes(),
    );

    expect(array_sum($fiche['caracteristiques']))->toBe(15 + 14 + 13 + 12 + 10 + 8)
        ->and(max($fiche['caracteristiques']))->toBeLessThanOrEqual(18)
        ->and(min($fiche['caracteristiques']))->toBeGreaterThanOrEqual(3)
        ->and(implode(' ', $corrections))->toContain('capital');
});

it('laisse passer une repartition valable sans la corriger', function (): void {
    [$fiche, $corrections] = $this->normaliseur->normaliser(ficheBrute(), tirageBrut(), reponsesBrutes());

    expect($fiche['caracteristiques']['force'])->toBe(15)
        ->and($corrections)->toBe([]);
});

/**
 * Le bonus de race est ajoute par le SERVEUR, depuis le tirage qu'il a
 * fige. Le laisser a l'IA, c'est accepter qu'un joueur qui demande un nain
 * reçoive les chiffres d'un humain.
 */
it('ajoute le bonus de race apres la repartition', function (): void {
    [$fiche] = $this->normaliseur->normaliser(
        ficheBrute(),
        tirageBrut(['bonus_race' => ['constitution' => 2]]),
        reponsesBrutes(),
    );

    expect($fiche['caracteristiques']['constitution'])->toBe(16)
        ->and($fiche['caracteristiques']['force'])->toBe(15);
});

it('plafonne une caracteristique a vingt a la creation', function (): void {
    [$fiche] = $this->normaliseur->normaliser(
        ficheBrute(),
        tirageBrut(['valeurs' => [19, 14, 13, 12, 10, 8], 'bonus_race' => ['force' => 4]]),
        reponsesBrutes(),
    );

    expect(max($fiche['caracteristiques']))->toBeLessThanOrEqual(20);
});

/**
 * La race et la classe REPONDUES par le joueur s'imposent : sinon les
 * chiffres de sa fiche ne seraient pas ceux de son choix.
 */
it('remet la race et la classe sur la reponse du joueur', function (): void {
    [$fiche, $corrections] = $this->normaliseur->normaliser(
        ficheBrute(['race' => 'Humain', 'classe' => 'Magicien']),
        tirageBrut(),
        ['race' => 'Nain', 'classe' => 'Guerrier'],
    );

    expect($fiche['race'])->toBe('Nain')
        ->and($fiche['classe'])->toBe('Guerrier')
        ->and($corrections)->toHaveCount(2);
});

/*
|--------------------------------------------------------------------------
| Points de vie, armure, magie
|--------------------------------------------------------------------------
*/

it('calcule les points de vie du niveau un et au-dela', function (): void {
    // d10, Constitution 14 (+2) : 10 + 2 au niveau 1.
    [$niveau1] = $this->normaliseur->normaliser(ficheBrute(), tirageBrut(), reponsesBrutes());

    expect($niveau1['pv']['max'])->toBe(12)
        ->and($niveau1['pv']['actuels'])->toBe(12)
        ->and($niveau1['des_de_vie'])->toBe(['face' => 10, 'total' => 1, 'restants' => 1]);

    // Niveau 3 : 12 au premier, puis deux fois (6 + 2).
    [$niveau3] = $this->normaliseur->normaliser(
        ficheBrute(['niveau' => 3]), tirageBrut(), reponsesBrutes(),
    );

    expect($niveau3['pv']['max'])->toBe(12 + 2 * 8)
        ->and($niveau3['des_de_vie']['total'])->toBe(3);
});

it('refuse un de de vie qui n existe pas', function (): void {
    // Classe inconnue expres : une classe du document imposerait SON de
    // avant que le repli d8 ait quoi que ce soit a rattraper.
    [$fiche, $corrections] = $this->normaliseur->normaliser(
        ficheBrute(['de_de_vie' => 7, 'classe' => 'Mystificateur']),
        tirageBrut(),
        ['race' => 'Nain'],
    );

    expect($fiche['de_de_vie'])->toBe(8)
        ->and($corrections)->toContain('De de vie impossible (d7), ramene a d8.');
});

it('calcule la classe d armure depuis l armure portee', function (): void {
    // Cotte de mailles : base 16, aucun bonus de Dexterite, plus bouclier.
    [$lourde] = $this->normaliseur->normaliser(
        ficheBrute(['armure' => ['nom' => 'Cotte de mailles', 'base' => 16, 'dex_max' => 0, 'bouclier' => true]]),
        tirageBrut(),
        reponsesBrutes(),
    );

    expect($lourde['ca'])->toBe(18);

    // Armure de cuir : base 11, Dexterite entiere (13 → +1).
    [$legere] = $this->normaliseur->normaliser(
        ficheBrute(['armure' => ['nom' => 'Armure de cuir', 'base' => 11]]),
        tirageBrut(),
        reponsesBrutes(),
    );

    expect($legere['ca'])->toBe(12);
});

it('retombe sur dix plus Dexterite sans armure connue', function (): void {
    [$fiche] = $this->normaliseur->normaliser(ficheBrute(), tirageBrut(), reponsesBrutes());

    expect($fiche['ca'])->toBe(11);
});

/**
 * Le degre de difficulte et le bonus d'attaque d'un sort se CALCULENT. Les
 * laisser au MJ, c'est deux nombres a retenir d'un tour sur l'autre et a
 * renvoyer, payes en tokens de sortie.
 */
it('calcule le DD et le bonus d attaque des sorts', function (): void {
    [$fiche] = $this->normaliseur->normaliser(
        ficheBrute([
            'niveau' => 5,
            'classe' => 'Magicien',
            'de_de_vie' => 6,
            'caracteristiques' => [
                'force' => 8, 'dexterite' => 14, 'constitution' => 13,
                'intelligence' => 18, 'sagesse' => 12, 'charisme' => 10,
            ],
            'sorts' => [
                'caracteristique' => 'intelligence',
                'emplacements' => [1 => 4, 2 => 3, 3 => 2],
            ],
        ]),
        tirageBrut(['valeurs' => [18, 14, 13, 12, 10, 8]]),
        // La reponse du joueur doit dire Magicien elle aussi : elle
        // s'impose a la fiche, et un Guerrier impose verrait ses
        // emplacements retires par le verrou d'incantation (8 decembre
        // 2026), ce qui est un autre test.
        ['race' => 'Nain', 'classe' => 'Magicien'],
    );

    // Intelligence 18 (+4) et maitrise +3 au niveau 5.
    expect($fiche['sorts']['dd_sauvegarde'])->toBe(8 + 3 + 4)
        ->and($fiche['sorts']['bonus_attaque'])->toBe(3 + 4)
        ->and($fiche['sorts']['emplacements'][1])->toBe(['max' => 4, 'restants' => 4]);
});

/**
 * Au banc du 8 decembre 2026, Haiku a rendu huit objets sous la cle
 * `objet` au lieu de `nom` : survol, garde des acquisitions, charge et
 * livre devenaient muets sans que rien n'echoue. Le schema exige `nom`
 * desormais, et le serveur redresse les synonymes, ceinture et bretelles.
 */
it('redresse les objets dont la cle du nom a derive', function (): void {
    [$fiche] = $this->normaliseur->normaliser(
        ficheBrute([
            'inventaire' => [
                ['objet' => 'Épée longue', 'note' => '1d8 tranchant'],
                ['name' => 'Bouclier'],
                ['nom' => 'Rations (1 jour)', 'quantite' => 3],
                'Vêtements communs',
            ],
        ]),
        tirageBrut(),
        reponsesBrutes(),
    );

    expect($fiche['inventaire'][0])->toBe(['note' => '1d8 tranchant', 'nom' => 'Épée longue'])
        ->and($fiche['inventaire'][1])->toBe(['nom' => 'Bouclier'])
        ->and($fiche['inventaire'][2]['nom'])->toBe('Rations (1 jour)')
        // Une chaine nue reste une chaine : elle est toleree partout.
        ->and($fiche['inventaire'][3])->toBe('Vêtements communs');
});

it('redresse aussi l objet ramasse en cours de partie', function (): void {
    $corrections = [];

    $inventaire = app(SystemeDnd5e::class)->normaliserLInventaire(
        [['objet' => 'Corde de chanvre (15 mètres)']],
        $corrections,
    );

    expect($inventaire[0]['nom'])->toBe('Corde de chanvre (15 mètres)');
});

it('efface la rubrique magie d un personnage qui ne lance rien', function (): void {
    [$fiche] = $this->normaliseur->normaliser(ficheBrute(), tirageBrut(), reponsesBrutes());

    expect($fiche['sorts'])->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Ce qui n'existe pas n'entre pas
|--------------------------------------------------------------------------
*/

it('retire les competences et les etats inventes', function (): void {
    [$fiche, $corrections] = $this->normaliseur->normaliser(
        ficheBrute([
            'maitrises' => [
                'competences' => ['athletisme', 'pilotage-de-dragon'],
                'sauvegardes' => ['force', 'constitution'],
            ],
            'etats' => ['a-terre', 'maudit'],
        ]),
        tirageBrut(),
        reponsesBrutes(),
    );

    expect($fiche['maitrises']['competences'])->toBe(['athletisme'])
        ->and($fiche['etats'])->toBe(['a-terre'])
        ->and($corrections)->toHaveCount(2);
});

/** L'expertise ne porte que sur une competence DEJA maitrisee. */
it('ne garde une expertise que sur une competence maitrisee', function (): void {
    [$fiche] = $this->normaliseur->normaliser(
        ficheBrute([
            'maitrises' => [
                'competences' => ['discretion'],
                'expertises' => ['discretion', 'arcanes'],
            ],
        ]),
        tirageBrut(),
        reponsesBrutes(),
    );

    expect($fiche['maitrises']['expertises'])->toBe(['discretion']);
});

it('borne l epuisement et ferme une concentration vide', function (): void {
    [$fiche] = $this->normaliseur->normaliser(
        ficheBrute(['epuisement' => 42, 'concentration' => ['sort' => '  ']]),
        tirageBrut(),
        reponsesBrutes(),
    );

    expect($fiche['epuisement'])->toBe(6)
        ->and($fiche['concentration'])->toBeNull();
});

/*
 * Les choix du joueur s'imposent a ce que rend l'IA : ses competences de
 * classe, et ses choix d'aptitudes de niveau 1 (ennemi jure, terrain,
 * style, ancetre). Laisser l'IA les reinterpreter, c'est un joueur qui
 * choisit Perception et recoit Dressage sans moyen de s'en apercevoir.
 */
it('impose les competences choisies par le joueur sans perdre celles de l historique', function (): void {
    [$fiche, $corrections] = $this->normaliseur->normaliser(
        ficheBrute(['maitrises' => ['competences' => ['histoire', 'dressage']]]),
        tirageBrut(),
        ['competences' => ['perception', 'survie']],
    );

    expect(data_get($fiche, 'maitrises.competences'))
        ->toContain('perception')->toContain('survie')
        // L'historique ajoute ses propres maitrises : elles restent.
        ->toContain('histoire')->toContain('dressage')
        ->and(implode(' ', $corrections))->toContain('choix du joueur');
});

it('pose le choix de classe dans la note de l aptitude, ou cree l aptitude', function (): void {
    // L'aptitude existe : sa note recoit le choix du joueur.
    [$avecAptitude] = $this->normaliseur->normaliser(
        ficheBrute(['aptitudes' => [['nom' => 'Ennemi juré (1 ennemi)', 'note' => 'gobelins']]]),
        tirageBrut(),
        ['ennemi_jure' => 'morts-vivants'],
    );

    // L'aptitude manque : elle est creee, le choix ne se perd pas.
    [$sansAptitude] = $this->normaliseur->normaliser(
        ficheBrute(),
        tirageBrut(),
        ['terrain' => 'forêt'],
    );

    expect($avecAptitude['aptitudes'][0]['note'])->toBe('morts-vivants')
        ->and(collect($sansAptitude['aptitudes'])->firstWhere('nom', 'Explorateur-né (1 type d\'environnement)')['note'])
        ->toBe('forêt');
});
