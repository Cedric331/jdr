<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Enums\ImageStatus;
use App\Events\ImageReady;
use App\Jobs\GenererImageJob;
use App\Models\Campaign;
use App\Models\Image;
use App\Models\User;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Null\NullImageProvider;
use App\Services\Ai\OpenAi\OpenAiImageProvider;
use App\Services\Ai\Pricing\CostCalculator;
use App\Services\Jeu\ImageService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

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

    // L'hote est administrateur : les images lui sont reservees depuis le
    // 9 decembre 2026, et c'est InterrupteursTest qui teste la reservation.
    $campagne = Campaign::factory()->create([
        'owner_id' => User::factory()->admin()->create()->id,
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

    $partie = Campaign::factory()->avecImages()->create([
        'owner_id' => User::factory()->admin()->create()->id,
    ]);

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
            'images_quota_seance' => 1,
        ],
    ]);

    // Le quota est de un, et il est consomme.
    Image::factory()->create(['campaign_id' => $pleine->id]);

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

/*
|--------------------------------------------------------------------------
| Le mot pour « qualite » suit le modele
|--------------------------------------------------------------------------
|
| `gpt-image-1` veut low, medium, high ou auto ; les `dall-e-3` veulent
| standard ou hd ; `dall-e-2` n'en veut aucun. Changer de modele dans le
| `.env` suffisait a tomber sur une 400 au mot suivant, alors qu'on venait
| d'en corriger une.
*/
it('traduit la qualite pour le modele demande', function (
    string $modele,
    string $voulue,
    ?string $attendue,
): void {
    interrupteurGlobal('images_enabled', true);
    config(['services.openai.key' => 'cle-de-test', 'jdr.images.modele' => $modele]);
    config(['jdr.images.qualite' => $voulue]);

    Http::fake([
        'api.openai.com/*' => Http::response(['data' => [[]]]),
    ]);

    $partie = Campaign::factory()->create([
        'owner_id' => User::factory()->admin()->create()->id,
        'settings' => [...Campaign::REGLAGES_PAR_DEFAUT, 'images_enabled' => true],
    ]);

    (new OpenAiImageProvider)->generer($partie, 'un pont');

    Http::assertSent(
        function (Request $requete) use ($attendue): bool {
            return ($requete->data()['quality'] ?? null) === $attendue;
        },
    );
})->with([
    'gpt-image-1 garde son mot' => ['gpt-image-1', 'low', 'low'],
    'dall-e-3 veut standard' => ['dall-e-3', 'low', 'standard'],
    'dall-e-3 monte en hd' => ['dall-e-3', 'high', 'hd'],
    'dall-e-2 n en veut aucun' => ['dall-e-2', 'low', null],
]);

/*
|--------------------------------------------------------------------------
| Le plafond de la PARTIE, et le theme
|--------------------------------------------------------------------------
|
| Celui de la seance empeche une soiree de deraper ; celui-ci empeche une
| campagne de couter cher a petit feu, cinq images a la fois.
*/
it('refuse au-dela du plafond de la partie', function (): void {
    interrupteurGlobal('images_enabled', true);

    app()->bind(ImageProvider::class, fn () => new class extends NullImageProvider
    {
        public function estActif(Campaign $campagne): bool
        {
            return true;
        }
    });

    $partie = Campaign::factory()->create([
        'settings' => [
            ...Campaign::REGLAGES_PAR_DEFAUT,
            'images_enabled' => true,
            'images_quota_partie' => 2,
            'images_quota_seance' => 50,
        ],
    ]);

    Image::factory()->count(2)->create(['campaign_id' => $partie->id]);

    expect(app(ImageService::class)->refus($partie))
        ->toContain('de la partie');
});

/** A zero, l'hote a explicitement renonce au plafond de partie. */
it('n impose aucun plafond de partie a zero', function (): void {
    $partie = Campaign::factory()->create([
        'settings' => [
            ...Campaign::REGLAGES_PAR_DEFAUT,
            'images_quota_partie' => 0,
        ],
    ]);

    Image::factory()->count(5)->create(['campaign_id' => $partie->id]);

    expect(app(ImageService::class)->quotaPartieAtteint($partie))
        ->toBeFalse();
});

/**
 * Le theme part au fournisseur d'IMAGES, jamais au MJ : il ne coute pas
 * un token de narration, et se change en pleine partie.
 */
it('ajoute le theme de la partie au prompt de l image', function (): void {
    $partie = Campaign::factory()->create([
        'settings' => [
            ...Campaign::REGLAGES_PAR_DEFAUT,
            'style_visuel' => 'cartoon illustration, bold outlines',
        ],
    ]);

    $enrichir = new ReflectionMethod(ImageService::class, 'enrichir');
    $enrichir->setAccessible(true);

    expect($enrichir->invoke(app(ImageService::class), $partie, 'un pont'))
        ->toContain('cartoon illustration, bold outlines')
        ->toContain('un pont');
});

it('laisse l hote changer le theme et le plafond en pleine partie', function (): void {
    $hote = User::factory()->create();
    $partie = Campaign::factory()->create(['owner_id' => $hote->id]);
    $partie->members()->attach($hote->id, ['role' => CampaignRole::Hote->value]);

    $this->actingAs($hote)
        ->patch(route('parties.reglages', $partie), [
            'images_enabled' => true,
            'images_quota_partie' => 7,
            'style_visuel' => 'arcane style, painterly',
            'voix_openai_enabled' => true,
        ])
        ->assertRedirect();

    $partie->refresh();

    expect((int) $partie->reglage('images_quota_partie'))->toBe(7)
        ->and($partie->reglage('style_visuel'))->toBe('arcane style, painterly');
});
