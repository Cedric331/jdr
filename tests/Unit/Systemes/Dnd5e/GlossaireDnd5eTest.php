<?php

declare(strict_types=1);

use App\Systemes\Dnd5e\FicheDnd5e;
use App\Systemes\Dnd5e\GlossaireDnd5e;

/**
 * Le glossaire ne dit que le DOCUMENT.
 *
 * Meme discipline que pour la Terre du Milieu : chaque extrait est une
 * citation litterale, et ce test la verifie dans les donnees du pack. Une
 * glose approximative dans une infobulle serait une reinterpretation qui ne
 * dit pas son nom, et le joueur n'aurait aucun moyen de savoir qu'il lit
 * autre chose que la regle.
 *
 * Si quelqu'un reecrit une citation, meme pour l'ameliorer, ce test echoue.
 */
function descriptionsDesCaracteristiques(): array
{
    $chemin = base_path('docs/regles-dnd5e/08_donnees_json/fr-FR/5e-SRD-Ability-Scores.json');

    if (! is_file($chemin)) {
        test()->markTestSkipped('Pack absent.');
    }

    $abreviations = [
        'str' => 'force', 'dex' => 'dexterite', 'con' => 'constitution',
        'int' => 'intelligence', 'wis' => 'sagesse', 'cha' => 'charisme',
    ];

    $textes = [];

    foreach (json_decode((string) file_get_contents($chemin), true, flags: JSON_THROW_ON_ERROR) as $carac) {
        $textes[$abreviations[$carac['index']]] = implode(' ', $carac['desc'] ?? []);
    }

    return $textes;
}

it('ne cite que des fragments presents dans le document', function (string $cle): void {
    $document = descriptionsDesCaracteristiques();

    expect($document)->toHaveKey($cle);

    foreach (GlossaireDnd5e::TERMES[$cle]['extraits'] as $extrait) {
        expect($document[$cle])->toContain($extrait);
    }
})->with(array_keys(GlossaireDnd5e::TERMES));

/**
 * Les chapitres de regles sont une source comme une autre, et la meme
 * garantie s'y applique : chaque extrait doit se retrouver MOT POUR MOT
 * dans le fichier inscrit a cote de lui.
 *
 * Sans ces citations-la, l'initiative, les sauvegardes et le DD des sorts
 * n'avaient aucune infobulle, alors que le pack les decrit et que ce sont
 * des lignes qu'on regarde a chaque round.
 */
it('ne cite que des phrases presentes dans les chapitres du pack', function (string $cle): void {
    $terme = GlossaireDnd5e::REGLES[$cle];
    $chemin = base_path('docs/regles-dnd5e/'.$terme['fichier']);

    if (! is_file($chemin)) {
        test()->markTestSkipped('Pack absent.');
    }

    $document = (string) file_get_contents($chemin);

    foreach ($terme['extraits'] as $extrait) {
        expect($document)->toContain($extrait);
    }
})->with(array_keys(GlossaireDnd5e::REGLES));

it('explique chacune des six caracteristiques', function (): void {
    foreach (FicheDnd5e::CARACTERISTIQUES as $carac) {
        expect(GlossaireDnd5e::TERMES)->toHaveKey($carac);
    }
});

/**
 * Trois choses echappent a la citation, et c'est assume : elles se
 * CALCULENT ou vivent dans un chapitre de regles, pas dans une fiche de
 * donnees. Elles sont rangees a part pour qu'on ne les prenne pas pour des
 * citations.
 */
it('range a part ce qui ne se cite pas', function (): void {
    expect(GlossaireDnd5e::CALCULES)->toHaveKeys([
        'bonus_maitrise', 'perception_passive', 'ca', 'pv',
        'pv_temporaires', 'des_de_vie', 'emplacements', 'concentration', 'epuisement',
    ]);

    // Et aucune cle n'est dans deux groupes a la fois : une entree a la
    // fois citee et redigee laisserait croire que la redaction vient du
    // document.
    expect(array_intersect_key(GlossaireDnd5e::TERMES, GlossaireDnd5e::CALCULES))->toBe([])
        ->and(array_intersect_key(GlossaireDnd5e::REGLES, GlossaireDnd5e::CALCULES))->toBe([])
        ->and(array_intersect_key(GlossaireDnd5e::TERMES, GlossaireDnd5e::REGLES))->toBe([]);
});

/**
 * Le but de tout ceci : qu'un joueur n'ait jamais a demander au MJ ce
 * qu'une ligne de sa fiche veut dire. Une question posee en jeu coute un
 * tour, et une question posee au MJ coute des tokens.
 *
 * Ce test enumere ce que la fiche de D&D AFFICHE. Ajouter une ligne a
 * l'ecran sans lui donner de quoi s'expliquer le fera echouer, ce qui est
 * exactement le moment ou il faut le savoir.
 */
it('explique chaque ligne que la fiche affiche', function (): void {
    $glossaire = GlossaireDnd5e::pourLaFiche();

    $attendues = [
        // L'en-tete et les deux chiffres de chaque round.
        'pv', 'pv_temporaires', 'ca', 'initiative', 'perception_passive',
        // Les six caracteristiques, leur sauvegarde et le bonus commun.
        ...FicheDnd5e::CARACTERISTIQUES,
        'sauvegarde', 'bonus_maitrise',
        // La magie, ligne par ligne.
        'emplacements', 'concentration', 'dd_sorts', 'attaque_sort',
        // Le repos et l'usure.
        'des_de_vie', 'epuisement',
    ];

    expect(array_diff($attendues, array_keys($glossaire)))->toBe([]);
});

/**
 * La ligne la plus importante du glossaire de ce jeu : a 0 PV on tombe,
 * on ne meurt pas. Un joueur qui lit l'inverse abandonnerait son
 * personnage vivant.
 */
it('dit qu a zero point de vie on tombe et on ne meurt pas', function (): void {
    expect(GlossaireDnd5e::pourLaFiche()['pv']['texte'])
        ->toContain('inconscient')
        ->toContain('vous ne mourez');
});

it('rend un glossaire pret a afficher', function (): void {
    $glossaire = GlossaireDnd5e::pourLaFiche();

    foreach ($glossaire as $cle => $terme) {
        expect($terme)->toHaveKeys(['titre', 'section', 'texte'])
            ->and($terme['texte'])->not->toBe('');
    }
});
