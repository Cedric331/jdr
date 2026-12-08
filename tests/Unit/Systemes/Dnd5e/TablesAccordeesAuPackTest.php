<?php

declare(strict_types=1);

use App\Systemes\Dnd5e\CreationDnd5e;
use App\Systemes\Dnd5e\FicheDnd5e;

/**
 * Les tables recopiees dans le code doivent s'accorder avec le pack.
 *
 * `FicheDnd5e` porte les bonus de race, les des de vie et les sauvegardes
 * des classes. C'est une COPIE, et c'est assume : le serveur doit pouvoir
 * composer une fiche sans lire la base pour chaque point de
 * caracteristique. Mais une copie qui derive est un mensonge, et le joueur
 * n'aurait aucun moyen de s'en apercevoir : sa fiche dirait +2, le document
 * +1, et les deux auraient l'air officiels.
 *
 * Ce test lit le pack et verifie chaque ligne. C'est la meme discipline que
 * les citations du glossaire de la Terre du Milieu : si quelqu'un corrige
 * une table, meme pour l'ameliorer, le test echoue.
 */
function donneesDuPack(string $fichier): array
{
    $chemin = base_path("docs/regles-dnd5e/08_donnees_json/fr-FR/{$fichier}");

    if (! is_file($chemin)) {
        test()->markTestSkipped("Pack absent : {$fichier}.");
    }

    return json_decode((string) file_get_contents($chemin), true, flags: JSON_THROW_ON_ERROR);
}

/** Le pack emploie les abreviations anglaises du SRD. */
const CARAC_SRD = [
    'str' => 'force', 'dex' => 'dexterite', 'con' => 'constitution',
    'int' => 'intelligence', 'wis' => 'sagesse', 'cha' => 'charisme',
];

it('porte exactement les neuf races du pack, avec leurs bonus', function (): void {
    $pack = collect(donneesDuPack('5e-SRD-Races.json'))->keyBy('index');

    expect($pack)->toHaveCount(count(FicheDnd5e::RACES));

    foreach (FicheDnd5e::RACES as $nom => $race) {
        expect($pack->has($race['cle']))
            ->toBeTrue("La race « {$nom} » n'est pas dans le pack.");

        $attendu = [];

        foreach ($pack[$race['cle']]['ability_bonuses'] ?? [] as $bonus) {
            $attendu[CARAC_SRD[$bonus['ability_score']['index']]] = $bonus['bonus'];
        }

        expect($race['bonus'])->toEqualCanonicalizing($attendu);
    }
});

it('porte exactement les quatre sous-races du pack', function (): void {
    $pack = collect(donneesDuPack('5e-SRD-Subraces.json'))->keyBy('index');

    expect($pack)->toHaveCount(count(FicheDnd5e::SOUS_RACES));

    foreach (FicheDnd5e::SOUS_RACES as $nom => $sousRace) {
        expect($pack->has($sousRace['cle']))->toBeTrue();

        $attendu = [];

        foreach ($pack[$sousRace['cle']]['ability_bonuses'] ?? [] as $bonus) {
            $attendu[CARAC_SRD[$bonus['ability_score']['index']]] = $bonus['bonus'];
        }

        expect($sousRace['bonus'])->toEqualCanonicalizing($attendu)
            // Et elle doit appartenir a une race qu'on connait, sinon son
            // bonus ne serait jamais applique.
            ->and(array_key_exists($sousRace['race'], FicheDnd5e::RACES))->toBeTrue();
    }
});

it('porte exactement les douze classes du pack, leurs des et leurs sauvegardes', function (): void {
    $pack = collect(donneesDuPack('5e-SRD-Classes.json'))->keyBy('index');

    expect($pack)->toHaveCount(count(FicheDnd5e::CLASSES));

    foreach (FicheDnd5e::CLASSES as $nom => $classe) {
        expect($pack->has($classe['cle']))
            ->toBeTrue("La classe « {$nom} » n'est pas dans le pack.");

        $attendues = array_map(
            static fn (array $s): string => CARAC_SRD[$s['index']],
            $pack[$classe['cle']]['saving_throws'] ?? [],
        );

        expect($classe['de'])->toBe($pack[$classe['cle']]['hit_die'])
            ->and($classe['sauvegardes'])->toEqualCanonicalizing($attendues);
    }
});

/**
 * Les dix-huit competences, et la caracteristique de chacune. Une
 * competence rattachee a la mauvaise caracteristique donnerait un bonus
 * faux a chaque jet, sans que personne puisse le voir.
 */
it('rattache chaque competence a la caracteristique du pack', function (): void {
    $pack = donneesDuPack('5e-SRD-Skills.json');

    expect($pack)->toHaveCount(count(FicheDnd5e::COMPETENCES));

    $attendu = [];

    foreach ($pack as $competence) {
        $attendu[$competence['name']] = CARAC_SRD[$competence['ability_score']['index']];
    }

    // Le pack nomme les competences en francais accentue ; la fiche les
    // porte sans accent, parce qu'elles servent de cles.
    $parCaracteristique = [];

    foreach ($attendu as $nom => $carac) {
        $sans = mb_strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', $nom));
        $parCaracteristique[trim(preg_replace('/[^a-z ]/', '', $sans) ?? '')] = $carac;
    }

    foreach (FicheDnd5e::COMPETENCES as $competence => $carac) {
        expect(array_key_exists($competence, $parCaracteristique))
            ->toBeTrue("La competence « {$competence} » n'existe pas dans le pack.")
            ->and($parCaracteristique[$competence])
            ->toBe($carac, "« {$competence} » ne depend pas de la bonne caracteristique.");
    }
});

it('porte exactement les quinze etats du pack', function (): void {
    $pack = donneesDuPack('5e-SRD-Conditions.json');

    expect($pack)->toHaveCount(count(FicheDnd5e::ETATS));
});

/**
 * Les libelles accentues doivent etre ceux du document : un « Athletisme »
 * sans accent sur une fiche de jeu francaise se remarque tout de suite.
 */
it('affiche les competences et les caracteristiques sous leur nom du pack', function (): void {
    $attendus = [];

    foreach (donneesDuPack('5e-SRD-Skills.json') as $competence) {
        $attendus[] = $competence['name'];
    }

    foreach (donneesDuPack('5e-SRD-Ability-Scores.json') as $carac) {
        $attendus[] = $carac['full_name'];
    }

    foreach (FicheDnd5e::LIBELLES as $cle => $libelle) {
        expect($attendus)->toContain($libelle);

        // Et la cle doit etre ce libelle sans accent : sinon l'un des deux
        // finirait par deriver de l'autre.
        $sans = mb_strtolower((string) iconv('UTF-8', 'ASCII//TRANSLIT', $libelle));

        expect(trim(preg_replace('/[^a-z ]/', '', $sans) ?? ''))->toBe($cle);
    }
});

it('donne un libelle a chaque caracteristique et a chaque competence', function (): void {
    foreach ([...FicheDnd5e::CARACTERISTIQUES, ...array_keys(FicheDnd5e::COMPETENCES)] as $cle) {
        expect(FicheDnd5e::LIBELLES)->toHaveKey($cle);
    }
});

/*
 * Les listes de choix du joueur sont des COPIES des regles, et une copie
 * qui derive est un mensonge : le formulaire offrirait un choix que le
 * document ne connait pas, ou cacherait un choix qu'il offre.
 */
it('accorde les competences de chaque classe au document du pack', function (): void {
    $fichiers = [
        'barbare' => 'barbarian', 'clerc' => 'cleric', 'druide' => 'druid',
        'guerrier' => 'fighter', 'moine' => 'monk', 'paladin' => 'paladin',
        'rodeur' => 'ranger', 'roublard' => 'rogue', 'ensorceleur' => 'sorcerer',
        'occultiste' => 'warlock', 'magicien' => 'wizard',
    ];

    foreach ($fichiers as $classe => $fichier) {
        $document = file_get_contents(base_path(
            "docs/regles-dnd5e/02_personnages/classes/{$fichier}.md",
        ));

        $attendu = CreationDnd5e::COMPETENCES_PAR_CLASSE[$classe];

        // Chaque competence offerte par le code figure dans la phrase
        // « Choisissez ... parmi » du document, sous son libelle accentue.
        foreach ($attendu['parmi'] as $cle) {
            expect($document)->toContain(FicheDnd5e::LIBELLES[$cle]);
        }
    }

    // Le barde choisit librement : le document dit « de votre choix ».
    expect(file_get_contents(base_path('docs/regles-dnd5e/02_personnages/classes/bard.md')))
        ->toContain('de votre choix');
});

/**
 * Le niveau d'entree en incantation de chaque classe est `spellcasting.level`
 * du pack. Un rodeur a qui le code donnerait des emplacements au niveau 1
 * jouerait avec des sorts que le document lui refuse, et personne a la table
 * n'aurait de quoi s'en apercevoir.
 */
it('accorde le debut d incantation de chaque classe au pack', function (): void {
    $pack = collect(donneesDuPack('5e-SRD-Classes.json'))->keyBy('index');

    foreach (FicheDnd5e::CLASSES as $nom => $classe) {
        $attendu = $pack[$classe['cle']]['spellcasting']['level'] ?? null;

        expect(FicheDnd5e::INCANTATION[$nom] ?? null)->toBe(
            $attendu,
            "Le debut d'incantation de « {$nom} » ne correspond pas au pack.",
        );
    }
});

/**
 * Les langues offertes par un peuple viennent de `language_options` (races)
 * et du trait « Langue supplementaire » (sous-races). L'humain a l'elfe en
 * option ; le demi-elfe et le haut-elfe non, ils le parlent deja.
 */
it('accorde les langues au choix de chaque peuple au pack', function (): void {
    $attendues = [];

    foreach (donneesDuPack('5e-SRD-Races.json') as $race) {
        $options = data_get($race, 'language_options.from.options', []);

        if ($options !== []) {
            $attendues['race'][$race['index']] = array_map(
                static fn (array $o): string => $o['item']['name'],
                $options,
            );
        }
    }

    foreach (donneesDuPack('5e-SRD-Traits.json') as $trait) {
        $options = data_get($trait, 'language_options.from.options', []);

        foreach ($options !== [] ? $trait['subraces'] : [] as $sousRace) {
            $attendues['sous_race'][$sousRace['index']] = array_map(
                static fn (array $o): string => $o['item']['name'],
                $options,
            );
        }
    }

    // Les tables du code, re-indexees par la cle anglaise du pack.
    $portees = [
        'race' => collect(CreationDnd5e::LANGUE_PAR_RACE)
            ->mapWithKeys(fn (array $langues, string $nom) => [FicheDnd5e::RACES[$nom]['cle'] => $langues]),
        'sous_race' => collect(CreationDnd5e::LANGUE_PAR_SOUS_RACE)
            ->mapWithKeys(fn (array $langues, string $nom) => [FicheDnd5e::SOUS_RACES[$nom]['cle'] => $langues]),
    ];

    foreach ($attendues as $famille => $listes) {
        expect($portees[$famille]->all())->toEqualCanonicalizing($listes);
    }
});

it('accorde les choix d aptitudes de niveau 1 au document du pack', function (): void {
    $sources = [
        'rodeur' => 'ranger',
        'guerrier' => 'fighter',
        'ensorceleur' => 'sorcerer',
    ];

    foreach (CreationDnd5e::CHOIX_PAR_CLASSE as $classe => $choix) {
        $document = file_get_contents(base_path(
            'docs/regles-dnd5e/02_personnages/classes/'.$sources[$classe].'.md',
        ));

        foreach ($choix as $unChoix) {
            foreach ($unChoix['options'] as $option) {
                // L'option du formulaire doit exister dans le document, au
                // mot pres : la parenthese d'aide (degats, precision) reste
                // a nous.
                $nue = trim((string) preg_replace('/\s*\([^)]*\)/u', '', $option));

                expect(mb_stripos($document, $nue))->not->toBeFalse(
                    "« {$nue} » ({$classe}/{$unChoix['cle']}) est introuvable dans le document.",
                );
            }
        }
    }
});
