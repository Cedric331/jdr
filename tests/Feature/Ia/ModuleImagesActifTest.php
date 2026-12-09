<?php

declare(strict_types=1);

use App\Enums\AiUsage;
use App\Enums\ImageStatus;
use App\Jobs\GenererImageJob;
use App\Models\AiCall;
use App\Models\AiModel;
use App\Models\AiPrice;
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

    AiPrice::factory()->create([
        'provider' => 'openai',
        'model' => 'image-test',
        'input_usd_per_mtok' => 8.0,
        'output_usd_per_mtok' => 30.0,
        'image_usd_per_unit' => null,
    ]);

    $this->joueur = User::factory()->create();
    // Les images sont reservees aux tables d'un hote administrateur
    // (9 decembre 2026) : la table d'essai en a un.
    $this->partie = Campaign::factory()->avecImages()->create([
        'owner_id' => User::factory()->admin()->create()->id,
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
        'settings' => [...$this->partie->settings, 'images_quota_seance' => 1],
    ]);
    Image::factory()->create(['campaign_id' => $this->partie->id]);

    $this->actingAs($this->joueur)
        ->post(route('parties.illustrer', $this->partie), ['description' => 'Rien'])
        ->assertSessionHas('erreur');

    expect(Image::count())->toBe(1);
});

/**
 * Zero veut dire SANS PLAFOND, comme pour le quota de partie voisin : les
 * deux reglages se cotoient, et zero y disait deux choses opposees.
 * Couper les images se fait par l'interrupteur du module, pas par un zero.
 */
it('ne prend plus zero pour un quota epuise', function (): void {
    $this->partie->update([
        'settings' => [...$this->partie->settings, 'images_quota_seance' => 0],
    ]);

    expect(app(ImageService::class)->quotaAtteint($this->partie->fresh()))
        ->toBeFalse();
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
            'usage' => ['input_tokens' => 120, 'output_tokens' => 272],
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
    $appel = AiCall::where('purpose', 'image')->sole();

    // Douze images avaient ete produites en production pour 0,00 $ : le
    // tarif etait cherche sous le modele du registre, qui n'etait pas celui
    // qui repondait. Un cout NUL doit faire echouer ce test, parce qu'il
    // rend muet le garde-fou du budget images, qui additionne ce chiffre.
    $attendu = (120 * 8.0 + 272 * 30.0) / 1_000_000;

    expect($appel->model)->toBe('image-test')
        ->and($appel->input_tokens)->toBe(120)
        ->and($appel->output_tokens)->toBe(272)
        ->and((float) $appel->cost_usd)->toBe(round($attendu, 6))
        ->and((float) $image->cost_usd)->toBeGreaterThan(0.0);
});

/**
 * Un modele qui ne renvoie aucun compteur facturait a l'image : la grille
 * garde un prix a l'unite pour lui, et il ne doit pas tomber a zero non
 * plus.
 */
it('retombe sur le prix a l unite quand le fournisseur ne compte rien', function (): void {
    AiPrice::where('model', 'image-test')->update(['image_usd_per_unit' => 0.04]);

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

    expect((float) $image->fresh()->cost_usd)->toBe(0.04);
});

/**
 * Le garde-fou du budget ne vaut que si le cout monte : a zero, il ne se
 * declenche jamais, et seuls les quotas en nombre retiennent la depense.
 */
it('ferme le budget images des que le cout mesure l atteint', function (): void {
    config()->set('jdr.images.budget_usd', 0.01);

    Http::fake([
        'api.openai.com/*' => Http::response([
            'data' => [['b64_json' => base64_encode('image-binaire')]],
            'usage' => ['input_tokens' => 120, 'output_tokens' => 2000],
        ]),
    ]);

    $image = app(ImageService::class)->demander($this->partie, 'A ford at dusk');

    (new GenererImageJob($image->id))->handle(
        app(ImageProvider::class),
        app(CostCalculator::class),
    );

    expect(app(ImageService::class)->budgetAtteint($this->partie))->toBeTrue()
        ->and(app(ImageService::class)->refus($this->partie))
        ->toBe('Budget des illustrations épuisé pour cette séance.');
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
