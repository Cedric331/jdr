<?php

declare(strict_types=1);

use App\Services\Rules\PackImporter;
use App\Systemes\Dnd5e\NormaliseurDnd5e;
use App\Systemes\Registre;

/**
 * Aucun emplacement de sorts avant le niveau ou la classe les gagne.
 *
 * Constate sur une fiche reelle le 8 decembre 2026 : un Haut-elfe rodeur de
 * niveau 1 rendu avec « Incantation », deux sorts prepares et deux
 * emplacements de rang 1, quand la table de progression du rodeur ne lui
 * donne rien avant le niveau 2. Le tour de magie racial (« Sort mineur »
 * du haut-elfe) reste legitime : il vit dans `mineurs`, sans emplacement.
 *
 * Deux etages, comme pour le reste des chiffres : le refus revient au MJ
 * dans la boucle de creation, et le normaliseur retire ce qui resterait,
 * parce qu'une regle qui depend de la vigilance du modele n'est pas une
 * regle.
 */
beforeEach(function (): void {
    $this->dnd = app(Registre::class)->pour('dnd5e');
    // Un pack avec de vrais sorts : depuis le 9 decembre 2026, un sort qui
    // ne resout aucune entree est refuse par la garde des lignes muettes,
    // et ce fichier ne teste QUE les emplacements par niveau.
    $this->rulesetId = app(PackImporter::class)->importer(
        dossier: base_path('tests/Fixtures/pack'),
        slug: 'pack-incantation',
        label: 'Pack du test',
        systeme: 'dnd5e',
    )->id;
});

it('refuse les emplacements d un rodeur de niveau 1', function (): void {
    $refus = $this->dnd->refusDeFiche(
        fiche: [
            'classe' => 'Rôdeur',
            'niveau' => 1,
            'sorts' => [
                'caracteristique' => 'sagesse',
                'mineurs' => ['Lumière'],
                'prepares' => ['Boule de feu', 'Main du mage'],
                'emplacements' => ['1' => 2],
            ],
        ],
        tirage: [],
        reponses: ['repartition' => ['force' => 10]],
        rulesetId: $this->rulesetId,
    );

    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('niveau 2')
        ->and($refus[0])->toContain('mineurs');
});

it('refuse aussi les emplacements d une classe qui ne lance jamais', function (): void {
    $refus = $this->dnd->refusDeFiche(
        fiche: [
            'classe' => 'Guerrier',
            'niveau' => 1,
            'sorts' => ['caracteristique' => 'intelligence', 'emplacements' => ['1' => 1]],
        ],
        tirage: [],
        reponses: ['repartition' => ['force' => 10]],
        rulesetId: $this->rulesetId,
    );

    expect($refus)->toHaveCount(1)
        ->and($refus[0])->toContain('jamais');
});

it('laisse au rodeur de niveau 1 son tour de magie racial, sans emplacement', function (): void {
    $refus = $this->dnd->refusDeFiche(
        fiche: [
            'classe' => 'Rôdeur',
            'niveau' => 1,
            // Le trait « Sort mineur » du haut-elfe : un tour de magie,
            // aucun emplacement, aucun sort prepare. Rien a refuser.
            'sorts' => ['caracteristique' => 'intelligence', 'mineurs' => ['Lumière']],
        ],
        tirage: [],
        reponses: ['repartition' => ['force' => 10]],
        rulesetId: $this->rulesetId,
    );

    expect($refus)->toBe([]);
});

it('laisse ses emplacements a un magicien de niveau 1', function (): void {
    $refus = $this->dnd->refusDeFiche(
        fiche: [
            'classe' => 'Magicien',
            'niveau' => 1,
            'sorts' => [
                'caracteristique' => 'intelligence',
                'prepares' => ['Boule de feu'],
                'emplacements' => ['1' => 2],
            ],
        ],
        tirage: [],
        reponses: ['repartition' => ['force' => 10]],
        rulesetId: $this->rulesetId,
    );

    expect($refus)->toBe([]);
});

it('retire au normaliseur ce que le refus n a pas obtenu', function (): void {
    [$fiche, $corrections] = app(NormaliseurDnd5e::class)->normaliser(
        fiche: [
            'classe' => 'Rôdeur',
            'niveau' => 1,
            'caracteristiques' => [
                'force' => 12, 'dexterite' => 15, 'constitution' => 13,
                'intelligence' => 12, 'sagesse' => 14, 'charisme' => 8,
            ],
            'sorts' => [
                'caracteristique' => 'sagesse',
                'mineurs' => ['Prestidigitation'],
                'prepares' => ['Marque du chasseur'],
                'emplacements' => ['1' => 2],
            ],
        ],
        tirage: [],
        reponses: [],
    );

    expect($fiche['sorts']['emplacements'])->toBe([])
        ->and($fiche['sorts']['prepares'])->toBe([])
        // Le tour de magie racial survit : il ne passe pas par un
        // emplacement.
        ->and($fiche['sorts']['mineurs'])->toBe(['Prestidigitation'])
        ->and(implode(' ', $corrections))->toContain('niveau 2');
});

it('ne touche pas aux emplacements d un rodeur de niveau 2', function (): void {
    [$fiche] = app(NormaliseurDnd5e::class)->normaliser(
        fiche: [
            'classe' => 'Rôdeur',
            'niveau' => 2,
            'caracteristiques' => [
                'force' => 12, 'dexterite' => 15, 'constitution' => 13,
                'intelligence' => 12, 'sagesse' => 14, 'charisme' => 8,
            ],
            'sorts' => [
                'caracteristique' => 'sagesse',
                'prepares' => ['Marque du chasseur'],
                'emplacements' => ['1' => 2],
            ],
        ],
        tirage: [],
        reponses: [],
    );

    expect($fiche['sorts']['emplacements'])->toBe([1 => ['max' => 2, 'restants' => 2]])
        ->and($fiche['sorts']['prepares'])->toBe(['Marque du chasseur']);
});
