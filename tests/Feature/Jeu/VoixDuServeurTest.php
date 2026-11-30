<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Ai\Null\NullSpeechProvider;
use App\Services\Ai\Piper\PiperSpeechProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * La voix du serveur.
 *
 * Elle existe pour deux raisons : la qualite, les voix du navigateur
 * dependant du systeme de chaque joueur, et le cout, nul ici alors qu'un
 * service de synthese se facture au caractere.
 *
 * Mais elle ouvre une porte : une route qui rend du son. Si cette route ne
 * verifie pas qui demande, elle annule tout ce que la policy protege du
 * cote du texte.
 */
beforeEach(function (): void {
    Storage::fake('local');
    config(['jdr.voix.url' => 'http://tts:5000', 'jdr.voix.disque' => 'local']);

    $this->app->singleton(SpeechProvider::class, fn () => new PiperSpeechProvider);

    $this->joueur = User::factory()->create(['name' => 'Elwen']);
    $this->tiers = User::factory()->create(['name' => 'Thrain']);

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
    $this->partie->members()->attach($this->tiers->id, ['role' => CampaignRole::Joueur->value]);
});

function messagePublic(Campaign $partie, string $contenu = 'La pluie bat les volets.'): Message
{
    return Message::factory()->create([
        'campaign_id' => $partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::Public,
        'content' => $contenu,
    ]);
}

/*
|--------------------------------------------------------------------------
| Le secret, qui vaut aussi pour le son
|--------------------------------------------------------------------------
*/

it('refuse l audio d un message prive a un autre joueur', function (): void {
    Http::fake(['*' => Http::response('RIFF-faux-wav', 200)]);

    $prive = Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::PriveMj,
        'recipient_user_id' => $this->joueur->id,
        'content' => 'Personne ne t a vue prendre la bourse.',
    ]);

    // Le destinataire l'obtient.
    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $prive]))
        ->assertOk()
        ->assertHeader('Content-Type', 'audio/wav');

    // Un autre joueur, non. Sans cette verification, le son contournerait
    // ce que la policy protege du cote du texte.
    $this->actingAs($this->tiers)
        ->get(route('parties.voix', [$this->partie, $prive]))
        ->assertForbidden();
});

it('refuse l audio a qui n est pas de la partie', function (): void {
    Http::fake(['*' => Http::response('RIFF', 200)]);

    $message = messagePublic($this->partie);

    $this->actingAs(User::factory()->create())
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertForbidden();
});

it('refuse un message qui appartient a une autre partie', function (): void {
    Http::fake(['*' => Http::response('RIFF', 200)]);

    // Le joueur est membre des DEUX parties : sans ce cas de figure,
    // l'autorisation refuserait avant meme qu'on verifie la correspondance,
    // et le garde-fou ne serait jamais eprouve.
    $autre = Campaign::factory()->create();
    $autre->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);

    $ailleurs = messagePublic($autre);

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $ailleurs]))
        ->assertNotFound();
});

/*
|--------------------------------------------------------------------------
| Le cout, en temps de calcul
|--------------------------------------------------------------------------
*/

it('ne synthetise qu une fois un texte ecoute par plusieurs joueurs', function (): void {
    Http::fake(['*' => Http::response('RIFF-audio', 200)]);

    $message = messagePublic($this->partie);
    $url = route('parties.voix', [$this->partie, $message]);

    $this->actingAs($this->joueur)->get($url)->assertOk();
    $this->actingAs($this->tiers)->get($url)->assertOk();
    $this->actingAs($this->joueur)->get($url)->assertOk();

    // Le fichier est nomme d'apres l'empreinte du texte : trois ecoutes,
    // une seule synthese.
    Http::assertSentCount(1);
});

it('garde le son sur disque sous l empreinte du texte', function (): void {
    Http::fake(['*' => Http::response('RIFF-audio', 200)]);

    $message = messagePublic($this->partie, 'Un texte precis.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    Storage::disk('local')->assertExists('voix/'.hash('sha256', 'Un texte precis.').'.wav');
});

it('laisse le navigateur garder le son sans limite', function (): void {
    Http::fake(['*' => Http::response('RIFF', 200)]);

    $message = messagePublic($this->partie);

    // L'URL est nommee d'apres une empreinte : le contenu ne changera
    // jamais, inutile de le retelecharger a chaque reecoute.
    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, private');
});

/*
|--------------------------------------------------------------------------
| Quand le service est eteint
|--------------------------------------------------------------------------
*/

it('rend 503 plutot que de faire semblant quand le service est eteint', function (): void {
    $this->app->singleton(SpeechProvider::class, fn () => new NullSpeechProvider);

    $message = messagePublic($this->partie);

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertStatus(503);
});

it('rend 503 quand la synthese echoue, sans rien ecrire sur disque', function (): void {
    Http::fake(['*' => Http::response(['erreur' => 'texte trop long'], 400)]);

    $message = messagePublic($this->partie);

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertStatus(503);

    expect(Storage::disk('local')->files('voix'))->toBeEmpty();
});

it('se tait sans service configure', function (): void {
    config(['jdr.voix.url' => '']);
    Http::fake();

    $service = new PiperSpeechProvider;

    expect($service->estActif())->toBeFalse()
        ->and($service->synthetiser('Bonjour'))->toBeNull();

    Http::assertNothingSent();
});

/*
|--------------------------------------------------------------------------
| Ce que la salle annonce
|--------------------------------------------------------------------------
*/

it('annonce a la salle que le serveur sait parler', function (): void {
    Http::fake(['*/sante' => Http::response(['voix' => 'fr_FR-siwis-medium', 'pret' => true])]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('partie.voixServeur', true)
            ->where('partie.voixNom', 'fr_FR-siwis-medium'));
});

it('annonce que le serveur se tait quand le service est eteint', function (): void {
    $this->app->singleton(SpeechProvider::class, fn () => new NullSpeechProvider);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('partie.voixServeur', false)
            ->where('partie.voixNom', null));
});
