<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\ImageStatus;
use App\Jobs\GenererImageJob;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\Image;
use App\Models\Scene;
use App\Models\Turn;
use App\Models\User;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\OpenAi\OpenAiImageProvider;
use App\Services\Ai\Pricing\CostCalculator;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\TurnOutcomeApplier;
use App\Services\Jeu\ImageService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Le module images allume.
 *
 * Il reste eteint par defaut ; ces tests verifient qu'une fois allume il se
 * comporte correctement, et surtout qu'il ne peut pas deborder.
 */
beforeEach(function (): void {
    interrupteurGlobal('images_enabled', true);
    config()->set('services.openai.key', 'cle-de-test');
    config()->set('jdr.images.disque', 'images-test');

    Storage::fake('images-test');

    AiModel::factory()->pour(AiUsage::Image)->defautPour(AiUsage::Image)
        ->create(['provider' => 'openai', 'model_id' => 'image-test', 'actif' => true]);

    $this->joueur = User::factory()->create();
    $this->partie = Campaign::factory()->avecImages()->create([
        'session_started_at' => now(),
    ]);
    $this->partie->members()->attach($this->joueur->id);

    $this->scene = Scene::factory()->create(['campaign_id' => $this->partie->id]);
    $this->tour = Turn::factory()->create([
        'campaign_id' => $this->partie->id,
        'scene_id' => $this->scene->id,
    ]);
});

/*
|--------------------------------------------------------------------------
| Interrupteurs
|--------------------------------------------------------------------------
*/

it('n ajoute demande_image au schema que lorsque le module est allume', function (): void {
    $cloture = app(ToolRegistry::class)->definitionCloture($this->partie);

    expect($cloture['input_schema']['properties'])->toHaveKey('demande_image');

    interrupteurGlobal('images_enabled', false);

    $eteint = app(ToolRegistry::class)->definitionCloture($this->partie->fresh());

    // Eteint, le module n'ajoute pas un seul token au prompt.
    expect($eteint['input_schema']['properties'])->not->toHaveKey('demande_image');
});

it('reste inerte sans cle, meme interrupteurs allumes', function (): void {
    config()->set('services.openai.key', '');

    expect(app(ImageProvider::class))->not->toBeInstanceOf(OpenAiImageProvider::class)
        ->and(app(ImageProvider::class)->estActif($this->partie))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Demandes
|--------------------------------------------------------------------------
*/

it('enregistre la demande du MJ et la met en file', function (): void {
    Bus::fake([GenererImageJob::class]);

    app(TurnOutcomeApplier::class)->appliquer($this->tour, [
        'demande_image' => 'A hooded figure at the Prancing Pony',
    ]);

    $image = Image::first();

    expect($image)->not->toBeNull()
        ->and($image->status)->toBe(ImageStatus::EnAttente)
        ->and($image->requested_by)->toBe('mj');

    Bus::assertDispatched(GenererImageJob::class);
});

/**
 * La coherence visuelle d'une image a l'autre se fabrique cote serveur,
 * apres la reponse : elle ne coute aucun token.
 */
it('complete le prompt avec le style et l apparence des personnages', function (): void {
    Bus::fake([GenererImageJob::class]);

    Character::factory()->create([
        'campaign_id' => $this->partie->id,
        'user_id' => $this->joueur->id,
        'appearance' => 'a tall elf with silver hair',
    ]);

    app(ImageService::class)->demander($this->partie, 'A ruined watchtower');

    expect(Image::first()->prompt)
        ->toContain('A ruined watchtower')
        ->toContain('silver hair')
        ->toContain('dark fantasy painting');
});

it('laisse un joueur demander une illustration', function (): void {
    Bus::fake([GenererImageJob::class]);

    $this->actingAs($this->joueur)
        ->post(route('parties.illustrer', $this->partie), ['description' => 'The ford at dusk'])
        ->assertRedirect();

    expect(Image::first()->requested_by)->toBe('joueur');
});

/**
 * Un joueur ne doit pas pouvoir contourner un plafond en cliquant plus
 * vite que le MJ.
 */
it('applique le meme quota au MJ et aux joueurs', function (): void {
    Bus::fake([GenererImageJob::class]);

    $this->partie->update([
        'settings' => [...$this->partie->settings, 'images_quota_seance' => 2],
    ]);

    foreach (range(1, 3) as $i) {
        app(ImageService::class)->demander($this->partie->fresh(), "Scene {$i}");
    }

    expect(Image::count())->toBe(2)
        ->and(app(ImageService::class)->quotaAtteint($this->partie->fresh()))->toBeTrue();
});

it('refuse poliment quand le quota est atteint', function (): void {
    $this->partie->update([
        'settings' => [...$this->partie->settings, 'images_quota_seance' => 0],
    ]);

    $this->actingAs($this->joueur)
        ->post(route('parties.illustrer', $this->partie), ['description' => 'Rien'])
        ->assertSessionHas('erreur');

    expect(Image::count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Generation
|--------------------------------------------------------------------------
*/

it('stocke l image et mesure son cout', function (): void {
    Http::fake([
        'api.openai.com/*' => Http::response([
            'data' => [['b64_json' => base64_encode('image-binaire')]],
        ]),
    ]);

    $image = app(ImageService::class)->demander($this->partie, 'A ford at dusk');

    (new GenererImageJob($image->id))->handle(
        app(ImageProvider::class),
        app(CostCalculator::class),
    );

    $image->refresh();

    expect($image->status)->toBe(ImageStatus::Generee)
        ->and($image->path)->not->toBeNull();

    Storage::disk('images-test')->assertExists($image->path);

    // Le cout des images est mesure au meme endroit que le reste.
    expect(AiCall::where('purpose', 'image')->count())->toBe(1);
});

/**
 * Une image ratee ne doit jamais abimer la partie : la narration est deja
 * affichee et le tour est clos.
 */
it('encaisse un echec de generation sans rien casser', function (): void {
    Http::fake(['api.openai.com/*' => Http::response(['error' => 'surcharge'], 503)]);

    $image = app(ImageService::class)->demander($this->partie, 'A ford at dusk');

    (new GenererImageJob($image->id))->handle(
        app(ImageProvider::class),
        app(CostCalculator::class),
    );

    expect($image->fresh()->status)->toBe(ImageStatus::Echouee)
        ->and(AiCall::where('purpose', 'image')->count())->toBe(0);
});
