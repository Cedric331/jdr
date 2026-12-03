<?php

declare(strict_types=1);

use App\Enums\ImageStatus;
use App\Events\ImageReady;
use App\Jobs\GenererImageJob;
use App\Models\Campaign;
use App\Models\Image;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Null\NullImageProvider;
use App\Services\Ai\Pricing\CostCalculator;
use App\Services\Jeu\ImageService;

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

/*
|--------------------------------------------------------------------------
| Un refus NOMME le verrou, et un echec se dit
|--------------------------------------------------------------------------
|
| Quatre verrous s'opposent a une illustration, et le message les
| enumerait tous les quatre a chaque refus, ce qui revient a n'en nommer
| aucun. Un plafond atteint s'attend ; un interrupteur eteint se rallume ;
| les deux ne se corrigent pas au meme endroit, ni par la meme personne.
*/
it('dit lequel des verrous refuse l illustration', function (): void {
    $service = app(ImageService::class);

    // Module eteint pour la partie : c'est a l'hote de le rallumer.
    $partie = Campaign::factory()->create();

    expect($service->refus($partie))->toContain('cette partie');

    // Allume partout, mais le quota de la seance est epuise.
    interrupteurGlobal('images_enabled', true);

    $pleine = Campaign::factory()->create([
        'settings' => [
            ...Campaign::REGLAGES_PAR_DEFAUT,
            'images_enabled' => true,
            'images_quota_seance' => 0,
        ],
    ]);

    app()->bind(ImageProvider::class, fn () => new class extends NullImageProvider
    {
        public function estActif(Campaign $campagne): bool
        {
            return true;
        }
    });

    expect(app(ImageService::class)->refus($pleine))
        ->toContain('Quota');
});

/**
 * Le joueur vient de lire « elle arrivera sans interrompre la partie ».
 * Marquee ratee en silence, l'illustration le laissait attendre une image
 * qui ne viendrait jamais.
 */
it('previent la table quand une illustration echoue', function (): void {
    Event::fake([ImageReady::class]);

    $partie = Campaign::factory()->create();

    $image = Image::factory()->create([
        'campaign_id' => $partie->id,
        'status' => ImageStatus::EnAttente,
    ]);

    // Le fournisseur inerte refuse : c'est le chemin d'echec le plus court.
    app(GenererImageJob::class, ['imageId' => $image->id])
        ->handle(app(ImageProvider::class), app(CostCalculator::class));

    expect($image->fresh()->status)->toBe(ImageStatus::Echouee);

    Event::assertDispatched(
        ImageReady::class,
        fn (ImageReady $e): bool => $e->broadcastWith()['image']['echouee'] === true,
    );
});
