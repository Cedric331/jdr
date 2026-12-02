<?php

declare(strict_types=1);

use App\Models\Campaign;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Null\NullImageProvider;

/**
 * Le module images est POSE mais ETEINT.
 *
 * L'exigence n'est pas seulement qu'il ne genere rien : c'est qu'il
 * n'ajoute AUCUN token au prompt tant qu'il est eteint.
 */
it('lie l implementation inerte par defaut', function (): void {
    expect(app(ImageProvider::class))->toBeInstanceOf(NullImageProvider::class);
});

it('ne genere rien et ne coute rien', function (): void {
    $partie = Campaign::factory()->avecImages()->create();
    $fournisseur = app(ImageProvider::class);

    expect($fournisseur->estActif($partie))->toBeFalse()
        ->and($fournisseur->generer($partie, 'un pont sur l Anduin'))->toBeNull();
});

it('exige les deux interrupteurs pour s allumer', function (bool $global, bool $partie, bool $attendu): void {
    interrupteurGlobal('images_enabled', $global);

    $campagne = Campaign::factory()->create([
        'settings' => [...Campaign::REGLAGES_PAR_DEFAUT, 'images_enabled' => $partie],
    ]);

    expect($campagne->imagesActivees())->toBe($attendu);
})->with([
    'les deux eteints' => [false, false, false],
    'global seul' => [true, false, false],
    'partie seule' => [false, true, false],
    'les deux allumes' => [true, true, true],
]);

/**
 * Le coeur de l'exigence : eteint, le module ne doit meme pas apparaitre
 * dans le schema de `cloturer_tour`. Un champ `demande_image` decrit dans
 * l'outil serait paye en tokens a chaque tour, pour rien.
 */
it('n ajoute pas demande_image au schema de cloturer_tour quand il est eteint', function (): void {
    interrupteurGlobal('images_enabled', false);

    $partie = Campaign::factory()->create();

    $schema = schemaCloturerTour($partie);

    expect($schema['properties'] ?? [])->not->toHaveKey('demande_image');
});

it('ajoute demande_image seulement quand les deux interrupteurs sont actifs', function (): void {
    interrupteurGlobal('images_enabled', true);

    $partie = Campaign::factory()->avecImages()->create();

    expect(schemaCloturerTour($partie)['properties'])->toHaveKey('demande_image');
});

/**
 * Esquisse du schema de l'outil d'ecriture, reduite a ce que la phase 1 doit
 * garantir. La version complete arrive avec ToolRegistry, en phase 2 ; ce
 * test existe des maintenant pour que la regle « eteint = zero token » ne
 * puisse pas etre perdue en route.
 */
function schemaCloturerTour(Campaign $partie): array
{
    $proprietes = [
        'messages_prives' => ['type' => 'array'],
        'modifications_personnages' => ['type' => 'array'],
        'journal' => ['type' => 'array'],
        'fin_de_scene' => ['type' => 'boolean'],
    ];

    if ($partie->imagesActivees()) {
        $proprietes['demande_image'] = ['type' => 'string'];
    }

    return ['type' => 'object', 'properties' => $proprietes];
}
