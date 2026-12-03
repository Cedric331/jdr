<?php

declare(strict_types=1);

use App\Services\Dice\DiceRoller;
use App\Systemes\Dnd5e\CreationDnd5e;
use App\Systemes\Dnd5e\NormaliseurDnd5e;
use App\Systemes\Dnd5e\NoticesDnd5e;
use App\Systemes\Dnd5e\SystemeDnd5e;
use App\Systemes\Dnd5e\TourDnd5e;
use App\Systemes\TerreDuMilieu\CompactLineBuilder;
use App\Systemes\TerreDuMilieu\SheetSchema;
use App\Systemes\TerreDuMilieu\SystemeTerreDuMilieu;

/**
 * Le serveur compose les jets des personnages.
 *
 * La raison est mesuree, pas theorique : sur un tour reel, le MJ a lance
 * une Discretion a +0 quand la fiche disait +1, sans le desavantage de
 * l'armure. Laisser l'arithmetique au MJ, c'est accepter qu'elle soit
 * fausse sans que personne le voie : un 1d20+0 a l'air aussi legitime
 * qu'un 1d20+1.
 */
beforeEach(function (): void {
    $this->dnd = new SystemeDnd5e(
        new NormaliseurDnd5e,
        new CreationDnd5e(new DiceRoller),
        new TourDnd5e,
        new NoticesDnd5e,
    );
    $this->tdm = new SystemeTerreDuMilieu(new SheetSchema(new DiceRoller), new CompactLineBuilder);
});

function ficheDeMagicienne(): array
{
    return [
        'niveau' => 3,
        'caracteristiques' => [
            'force' => 8, 'dexterite' => 14, 'constitution' => 14,
            'intelligence' => 16, 'sagesse' => 12, 'charisme' => 10,
        ],
        'maitrises' => [
            'sauvegardes' => ['intelligence', 'sagesse'],
            'competences' => ['arcanes', 'discretion'],
            'expertises' => ['discretion'],
        ],
    ];
}

/*
|--------------------------------------------------------------------------
| D&D : competences, sauvegardes, avantage
|--------------------------------------------------------------------------
*/

it('compose une competence maitrisee avec son detail verifiable', function (): void {
    $jet = $this->dnd->composerUnJet(ficheDeMagicienne(), ['competence' => 'arcanes']);

    // INT +3, maitrise +2 au niveau 3.
    expect($jet['expression'])->toBe('1d20+5')
        ->and($jet['detail'])->toBe('Arcanes +5 : INT +3, maitrise +2');
});

it('double la maitrise sur une expertise', function (): void {
    $jet = $this->dnd->composerUnJet(ficheDeMagicienne(), ['competence' => 'discretion']);

    // DEX +2, expertise 2 x 2.
    expect($jet['expression'])->toBe('1d20+6')
        ->and($jet['detail'])->toContain('expertise +4');
});

/** LE cas observe en reel : Discretion en armure lourde, a desavantage. */
it('pose le desavantage que le MJ demande, sans lui laisser les des', function (): void {
    $jet = $this->dnd->composerUnJet(
        ficheDeMagicienne(),
        ['competence' => 'discretion', 'avantage' => 'desavantage'],
    );

    expect($jet['expression'])->toBe('2d20kl1+6')
        ->and($jet['detail'])->toContain('desavantage');
});

it('compose une sauvegarde, maitrisee ou non', function (): void {
    $sagesse = $this->dnd->composerUnJet(ficheDeMagicienne(), ['sauvegarde' => 'sagesse']);
    $force = $this->dnd->composerUnJet(ficheDeMagicienne(), ['sauvegarde' => 'force']);

    expect($sagesse['expression'])->toBe('1d20+3')
        ->and($sagesse['detail'])->toContain('maitrisee')
        ->and($force['expression'])->toBe('1d20-1')
        ->and($force['detail'])->not->toContain('maitrisee');
});

it('accepte les noms accentues tels que le MJ les ecrit', function (): void {
    $jet = $this->dnd->composerUnJet(ficheDeMagicienne(), ['competence' => 'Discrétion']);

    expect($jet['expression'])->toBe('1d20+6');
});

/**
 * Une competence inventee est REFUSEE : lancer un de quand meme cacherait
 * la faute sous un resultat plausible.
 */
it('refuse une competence qui n existe pas, en listant les vraies', function (): void {
    $jet = $this->dnd->composerUnJet(ficheDeMagicienne(), ['competence' => 'pilotage']);

    expect($jet)->toHaveKey('erreur')
        ->and($jet['erreur'])->toContain('athletisme');
});

it('ne compose rien quand rien n est demande', function (): void {
    expect($this->dnd->composerUnJet(ficheDeMagicienne(), ['raison' => 'degats']))->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Terre du Milieu : caracteristique, talent, et les deux malus oublies
|--------------------------------------------------------------------------
*/

function ficheDeRodeur(array $champs = []): array
{
    return [
        'caracteristiques' => [
            'force' => 12, 'endurance' => 13, 'dexterite' => 15,
            'intelligence' => 10, 'perception' => 14, 'charisme' => 8,
        ],
        'pv' => ['actuels' => 20, 'max' => 24],
        'talents' => ['Pistage', 'Arc'],
        'inventaire' => [],
        ...$champs,
    ];
}

it('ajoute la valeur de la fiche et le talent', function (): void {
    $jet = $this->tdm->composerUnJet(ficheDeRodeur(), [
        'caracteristique' => 'perception',
        'talent' => 'Pistage',
    ]);

    expect($jet['expression'])->toBe('1d20+17')
        ->and($jet['detail'])->toContain('Perception +14')
        ->and($jet['detail'])->toContain('talent Pistage +3');
});

/**
 * Les deux malus que le MJ oublie, et que les regles imposent a TOUS les
 * jets : la blessure grave (section 5) et la surcharge (section 7).
 */
it('applique seul le malus de blessure grave', function (): void {
    $jet = $this->tdm->composerUnJet(
        ficheDeRodeur(['pv' => ['actuels' => 6, 'max' => 24]]),
        ['caracteristique' => 'dexterite'],
    );

    expect($jet['expression'])->toBe('1d20+12')
        ->and($jet['detail'])->toContain('blesse -3');
});

it('applique seul le malus de surcharge', function (): void {
    $surchargee = ficheDeRodeur([
        'caracteristiques' => [
            'force' => 1, 'endurance' => 13, 'dexterite' => 15,
            'intelligence' => 10, 'perception' => 14, 'charisme' => 8,
        ],
        'inventaire' => [
            ['nom' => 'Epee', 'degats' => '1d8'],
            ['nom' => 'Bouclier', 'protection' => 2],
            ['nom' => 'Armure de mailles', 'protection' => 3],
            ['nom' => 'Hache', 'degats' => '1d6'],
            ['nom' => 'Arc', 'degats' => '1d6'],
            ['nom' => 'Lance', 'degats' => '1d6'],
        ],
    ]);

    // La fiche est bien surchargee ? Sinon le test ne teste rien.
    expect(SheetSchema::charge($surchargee)['surcharge'])->toBeTrue();

    $jet = $this->tdm->composerUnJet($surchargee, ['caracteristique' => 'dexterite']);

    expect($jet['detail'])->toContain('surcharge -3');
});

/** Un talent absent de la fiche est refuse, pas ignore. */
it('refuse un talent qui n est pas sur la fiche', function (): void {
    $jet = $this->tdm->composerUnJet(ficheDeRodeur(), [
        'caracteristique' => 'perception',
        'talent' => 'Forge',
    ]);

    expect($jet)->toHaveKey('erreur')
        ->and($jet['erreur'])->toContain('Pistage, Arc');
});

it('refuse un talent donne sans caracteristique', function (): void {
    expect($this->tdm->composerUnJet(ficheDeRodeur(), ['talent' => 'Pistage']))
        ->toHaveKey('erreur');
});

it('ne compose rien pour une Terre du Milieu sans demande', function (): void {
    expect($this->tdm->composerUnJet(ficheDeRodeur(), []))->toBeNull();
});
