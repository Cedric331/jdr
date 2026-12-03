<?php

declare(strict_types=1);

use App\Systemes\TerreDuMilieu\SheetGlossaire;

/**
 * Les infobulles de la fiche ne doivent RIEN inventer.
 *
 * Les regles sont etablies et ne se reinterpretent pas. Une glose
 * approximative dans une infobulle serait une reinterpretation qui ne dit
 * pas son nom, et le joueur n'aurait aucun moyen de savoir qu'il lit autre
 * chose que la regle.
 *
 * Ce test lit `docs/regles.md` directement : si quelqu'un reecrit une
 * citation, meme pour l'ameliorer, il echoue.
 */
function regles(): string
{
    return (string) file_get_contents(base_path('docs/regles.md'));
}

it('ne cite que des phrases presentes dans les regles', function (string $cle): void {
    $document = regles();

    foreach (SheetGlossaire::TERMES[$cle]['extraits'] as $extrait) {
        expect(str_contains($document, $extrait))->toBeTrue(
            "L'extrait « {$extrait} » (terme {$cle}) ne figure pas dans docs/regles.md.",
        );
    }
})->with(array_keys(SheetGlossaire::TERMES));

it('renvoie a une section qui existe', function (string $cle): void {
    $section = SheetGlossaire::TERMES[$cle]['section'];

    // Le joueur doit pouvoir retrouver la regle entiere s'il la veut.
    expect(regles())->toContain('## '.$section);
})->with(array_keys(SheetGlossaire::TERMES));

it('explique les six caracteristiques et rien de moins', function (): void {
    $caracs = ['force', 'endurance', 'dexterite', 'intelligence', 'perception', 'charisme'];

    foreach ($caracs as $carac) {
        expect(SheetGlossaire::TERMES)->toHaveKey($carac);
    }
});

it('sert un glossaire pret a afficher', function (): void {
    $glossaire = SheetGlossaire::pourLaFiche();

    expect($glossaire['defense']['texte'])
        ->toBe('12 + Dextérité + bonus du bouclier L\'attaque touche si le total atteint la Défense de la cible.')
        ->and($glossaire['force']['section'])->toBe('2. Création du personnage');
});

/*
|--------------------------------------------------------------------------
| Les paliers d'experience
|--------------------------------------------------------------------------
*/

it('reprend les paliers d experience de la table des regles', function (): void {
    $document = regles();

    foreach (SheetGlossaire::PALIERS_XP as $niveau => $xp) {
        // La table des regles, lue telle qu'elle est ecrite : « | 2 | 100 | ».
        $attendu = '/\|\s*'.$niveau.'\s*\|\s*'.number_format($xp, 0, ',', ' ').'\s*\|/u';

        expect(preg_match($attendu, $document))->toBe(1,
            "Le palier niveau {$niveau} = {$xp} XP ne figure pas dans la table des regles.",
        );
    }

    expect($document)->toContain('+'.SheetGlossaire::PALIER_SUIVANT.' par niveau');
});

it('dit ce qu il reste a gagner avant le niveau suivant', function (): void {
    expect(SheetGlossaire::prochainPalier(1))->toBe(100)
        ->and(SheetGlossaire::prochainPalier(5))->toBe(1000)
        // Au-dela de la table, le +400 par niveau prend le relais.
        ->and(SheetGlossaire::prochainPalier(6))->toBe(1400)
        ->and(SheetGlossaire::prochainPalier(7))->toBe(1800);
});
