<?php

declare(strict_types=1);

use App\Enums\CampaignRole;
use App\Models\AppSetting;
use App\Models\Campaign;
use App\Models\Ruleset;
use App\Models\User;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Ai\Null\NullSpeechProvider;
use App\Services\Ai\OpenAi\OpenAiSpeechProvider;
use App\Services\Ai\Piper\PiperSpeechProvider;
use App\Services\Voix\VoixDeLaPartie;

/**
 * Les interrupteurs des deux depenses optionnelles : illustrations et voix
 * payante.
 *
 * Deux etages, et chacun a son maitre : l'administration tient le global,
 * en base et pilote depuis Filament, et l'hote tient celui de sa table,
 * modifiable en pleine partie. Il suffit qu'un etage coupe pour que rien ne
 * parte.
 */
beforeEach(function (): void {
    $this->hote = User::factory()->create();
    $this->joueur = User::factory()->create();

    $this->partie = Campaign::factory()->create(['owner_id' => $this->hote->id]);
    $this->partie->members()->attach($this->hote->id, ['role' => CampaignRole::Hote->value]);
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
});

/*
|--------------------------------------------------------------------------
| Les illustrations
|--------------------------------------------------------------------------
*/

it('ne genere rien tant que le global ou la partie refuse', function (): void {
    interrupteurGlobal('images_enabled', true);

    // La partie n'a rien demande : rien ne part.
    expect($this->partie->imagesActivees())->toBeFalse();

    $this->partie->update([
        'settings' => [...$this->partie->settings, 'images_enabled' => true],
    ]);

    expect($this->partie->fresh()->imagesActivees())->toBeTrue();

    // L'administration coupe : le reglage de la partie n'a plus rien a
    // autoriser, quel qu'il soit.
    interrupteurGlobal('images_enabled', false);

    expect($this->partie->fresh()->imagesActivees())->toBeFalse();
});

it('laisse l hote basculer les illustrations en pleine partie', function (): void {
    interrupteurGlobal('images_enabled', true);

    $this->actingAs($this->hote)
        ->patch(route('parties.reglages', $this->partie), [
            'images_enabled' => true,
            'voix_openai_enabled' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('succes');

    // Le MJ en tient compte des le tour suivant : c'est ce reglage que le
    // schema de cloturer_tour lit pour proposer demande_image.
    expect($this->partie->fresh()->imagesActivees())->toBeTrue();
});

it('refuse les reglages de la partie a un simple joueur', function (): void {
    $this->actingAs($this->joueur)
        ->patch(route('parties.reglages', $this->partie), [
            'images_enabled' => true,
            'voix_openai_enabled' => true,
        ])
        ->assertForbidden();
});

it('ne perd pas les autres reglages en basculant', function (): void {
    $maxTokens = $this->partie->reglage('max_tokens');

    $this->actingAs($this->hote)
        ->patch(route('parties.reglages', $this->partie), [
            'images_enabled' => true,
            'voix_openai_enabled' => false,
        ]);

    expect($this->partie->fresh()->reglage('max_tokens'))->toBe($maxTokens);
});

/*
|--------------------------------------------------------------------------
| La voix payante
|--------------------------------------------------------------------------
*/

it('retombe sur la voix gratuite quand l hote coupe la voix payante', function (): void {
    config(['services.openai.key' => 'cle-de-test', 'jdr.voix.url' => 'http://tts:5000']);
    $this->app->singleton(SpeechProvider::class, fn () => new OpenAiSpeechProvider);

    $this->partie->update([
        'settings' => [...$this->partie->settings, 'voix_openai_enabled' => false],
    ]);

    // La voix de CETTE partie n'est plus OpenAI : la marche gratuite
    // reprend la main, exactement comme si la payante n'existait pas.
    expect(app(VoixDeLaPartie::class)->pour($this->partie->fresh()))
        ->toBeInstanceOf(PiperSpeechProvider::class);
});

it('se tait pour la partie quand la voix payante est coupee sans repli local', function (): void {
    config(['services.openai.key' => 'cle-de-test', 'jdr.voix.url' => '']);
    $this->app->singleton(SpeechProvider::class, fn () => new OpenAiSpeechProvider);

    $this->partie->update([
        'settings' => [...$this->partie->settings, 'voix_openai_enabled' => false],
    ]);

    expect(app(VoixDeLaPartie::class)->pour($this->partie->fresh()))
        ->toBeInstanceOf(NullSpeechProvider::class);
});

it('sert la voix payante a la table qui l accepte', function (): void {
    config(['services.openai.key' => 'cle-de-test']);
    $this->app->singleton(SpeechProvider::class, fn () => new OpenAiSpeechProvider);

    // Le defaut : proposee tant que l'hote ne la coupe pas.
    expect(app(VoixDeLaPartie::class)->pour($this->partie))
        ->toBeInstanceOf(OpenAiSpeechProvider::class);
});

/*
|--------------------------------------------------------------------------
| L'interrupteur global, en base
|--------------------------------------------------------------------------
*/

it('bascule et se souvient, cache compris', function (): void {
    // Les deux interrupteurs naissent avec la migration : celui des images
    // amorce sur le .env, celui de la voix sur actif.
    expect(AppSetting::actif('voix_openai_enabled'))->toBeTrue();

    interrupteurGlobal('voix_openai_enabled', false);

    // La bascule invalide le cache : la lecture suivante dit la verite.
    expect(AppSetting::actif('voix_openai_enabled'))->toBeFalse();
});

it('rend son defaut quand l interrupteur n existe pas', function (): void {
    expect(AppSetting::actif('inconnu', true))->toBeTrue()
        ->and(AppSetting::actif('inconnu', false))->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Ce que la salle montre a l hote
|--------------------------------------------------------------------------
*/

it('montre les reglages de la partie a l hote, et a lui seul', function (): void {
    $this->actingAs($this->hote)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('partie.reglages.images', false)
            ->where('partie.reglages.voixOpenai', true));

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page->where('partie.reglages', null));
});

it('accepte les deux options des la creation de la partie', function (): void {
    Ruleset::factory()->create(['published_at' => now()]);

    $this->actingAs($this->hote)->post(route('parties.store'), [
        'title' => 'Les Ombres de Bree',
        'settings' => [
            'images_enabled' => true,
            'voix_openai_enabled' => false,
        ],
    ]);

    $partie = Campaign::firstWhere('title', 'Les Ombres de Bree');

    expect((bool) $partie->reglage('images_enabled'))->toBeTrue()
        ->and($partie->voixOpenAiActivee())->toBeFalse();
});
