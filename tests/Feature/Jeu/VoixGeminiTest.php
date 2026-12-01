<?php

declare(strict_types=1);

use App\Enums\AuthorType;
use App\Enums\CampaignRole;
use App\Enums\MessageChannel;
use App\Models\Campaign;
use App\Models\Message;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Ai\Gemini\GeminiSpeechProvider;
use App\Services\Ai\Piper\PiperSpeechProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * La voix facturee.
 *
 * Elle existe parce que la voix locale LIT le texte quand il faudrait le
 * JOUER : meme ton pour le decor et pour la replique du garde. Mais elle se
 * paie au caractere, ce que le projet refusait jusqu'ici, et c'est la seule
 * depense du jeu qui ne passe pas par `CostGuard`. Ce que ce fichier
 * surveille, c'est donc moins le son que la facture.
 */
const AUDIO_FEINT = 'RIFF-faux-wav';

beforeEach(function (): void {
    Storage::fake('local');
    Cache::flush();

    config([
        'jdr.voix.moteur' => 'gemini',
        'jdr.voix.disque' => 'local',
        'jdr.voix.plafond_caracteres' => 1000000,
        'jdr.voix.gemini.defaut' => 'conteur',
        'jdr.voix.gemini.modele' => 'gemini-3.8-flash-tts',
        'jdr.voix.gemini.style_recit' => 'Conteur grave et pose.',
        'jdr.voix.gemini.style_dialogue' => 'Replique incarnee.',
        'services.gemini.key' => 'cle-de-test',
    ]);

    $this->app->singleton(SpeechProvider::class, fn () => new GeminiSpeechProvider);

    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    $this->partie = Campaign::factory()->create();
    $this->partie->members()->attach($this->joueur->id, ['role' => CampaignRole::Joueur->value]);
});

function narrationDuMj(Campaign $partie, string $contenu): Message
{
    return Message::factory()->create([
        'campaign_id' => $partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::Public,
        'content' => $contenu,
    ]);
}

function reponseAudio(): array
{
    return ['output_audio' => ['data' => base64_encode(AUDIO_FEINT)]];
}

/*
|--------------------------------------------------------------------------
| La direction de jeu
|--------------------------------------------------------------------------
*/

it('dirige le recit et la replique differemment, en un seul appel', function (): void {
    Http::fake(['*' => Http::response(reponseAudio())]);

    $message = narrationDuMj(
        $this->partie,
        'L’aubergiste pose la chope. « Ne montez pas ce soir. » Il se détourne.'
    );

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk()
        ->assertHeader('Content-Type', 'audio/wav');

    Http::assertSent(function ($requete): bool {
        $parties = $requete->data()['input'][0]['content'];

        expect($parties)->toHaveCount(3)
            ->and($parties[0]['text'])->toBe('L’aubergiste pose la chope.')
            ->and($parties[0]['annotations'][0]['style'])->toBe('Conteur grave et pose.')
            ->and($parties[1]['text'])->toBe('Ne montez pas ce soir.')
            ->and($parties[1]['annotations'][0]['style'])->toBe('Replique incarnee.')
            ->and($parties[2]['annotations'][0]['style'])->toBe('Conteur grave et pose.');

        return true;
    });

    // Un seul appel : decouper le texte en autant de requetes donnerait des
    // morceaux a recoller, des silences aux jointures, et autant d'allers-
    // retours factures.
    Http::assertSentCount(1);
});

it('ne demande pas le catalogue avant de parler', function (): void {
    Http::fake(['*' => Http::response(reponseAudio())]);

    $message = narrationDuMj($this->partie, 'Un texte precis.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message, 'voix' => 'oracle']))
        ->assertOk();

    // Le catalogue est fige dans le code : contrairement au service local,
    // verifier une preference ne coute pas un aller-retour.
    Http::assertSentCount(1);
    Http::assertSent(fn ($requete) => $requete->data()['generation_config']['speech_config'][0]['voice'] === 'Leda');
});

it('fait parler la voix par defaut quand la preference est inconnue', function (): void {
    Http::fake(['*' => Http::response(reponseAudio())]);

    $service = new GeminiSpeechProvider;

    // Une preference perimee ne doit pas rendre la table muette.
    expect($service->synthetiser('Bonsoir.', 'timbre-disparu'))->toBe(AUDIO_FEINT);

    Http::assertSent(fn ($requete) => $requete->data()['generation_config']['speech_config'][0]['voice'] === 'Charon');
});

/*
|--------------------------------------------------------------------------
| La facture
|--------------------------------------------------------------------------
*/

it('ne paie qu une fois une narration ecoutee par plusieurs joueurs', function (): void {
    Http::fake(['*' => Http::response(reponseAudio())]);

    $tiers = User::factory()->create();
    $this->partie->members()->attach($tiers->id, ['role' => CampaignRole::Joueur->value]);

    $message = narrationDuMj($this->partie, 'Un texte precis.');
    $url = route('parties.voix', [$this->partie, $message]);

    $this->actingAs($this->joueur)->get($url)->assertOk();
    $this->actingAs($tiers)->get($url)->assertOk();
    $this->actingAs($this->joueur)->get($url)->assertOk();

    Http::assertSentCount(1);
    Storage::disk('local')->assertExists('voix/defaut/'.hash('sha256', 'Un texte precis.').'.wav');
});

it('se tait plutot que de depasser le plafond du mois', function (): void {
    Http::fake(['*' => Http::response(reponseAudio())]);

    config(['jdr.voix.plafond_caracteres' => 20]);
    Cache::put('voix.caracteres.'.now()->format('Y-m'), 15);

    $message = narrationDuMj($this->partie, 'Une narration bien trop longue pour ce qu il reste.');

    // Le serveur se tait, le navigateur reprend la main : une facture ne
    // doit pas pouvoir surprendre.
    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertStatus(503);

    Http::assertNothingSent();
});

it('compte les caracteres reellement synthetises', function (): void {
    Http::fake(['*' => Http::response(reponseAudio())]);

    $message = narrationDuMj($this->partie, 'Douze mots.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    expect(Cache::get('voix.caracteres.'.now()->format('Y-m')))
        ->toBe(mb_strlen('Douze mots.'));
});

it('n entame pas le plafond quand l appel a echoue', function (): void {
    Http::fake(['*' => Http::response(['error' => 'quota'], 429)]);

    $message = narrationDuMj($this->partie, 'Douze mots.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertStatus(503);

    // Sinon une panne du service finirait par fermer la voix pour tous.
    expect(Cache::get('voix.caracteres.'.now()->format('Y-m')))->toBeNull();
    expect(Storage::disk('local')->files('voix'))->toBeEmpty();
});

it('refuse un texte demesure sans meme appeler', function (): void {
    Http::fake(['*' => Http::response(reponseAudio())]);

    $service = new GeminiSpeechProvider;

    expect($service->synthetiser(str_repeat('a', 5001)))->toBeNull();

    Http::assertNothingSent();
});

/*
|--------------------------------------------------------------------------
| Quand la cle manque
|--------------------------------------------------------------------------
*/

it('se tait sans cle, sans rien envoyer', function (): void {
    config(['services.gemini.key' => '']);
    Http::fake();

    $service = new GeminiSpeechProvider;

    expect($service->estActif())->toBeFalse()
        ->and($service->synthetiser('Bonsoir.'))->toBeNull();

    Http::assertNothingSent();
});

it('retombe sur la voix locale quand la cle manque', function (): void {
    config(['services.gemini.key' => '', 'jdr.voix.url' => 'http://tts:5000']);

    (new AppServiceProvider($this->app))->register();
    $this->app->forgetInstance(SpeechProvider::class);

    expect(app(SpeechProvider::class))->toBeInstanceOf(PiperSpeechProvider::class);
});

it('ne choisit jamais la voix facturee pendant les tests', function (): void {
    config(['jdr.voix.url' => 'http://tts:5000']);

    // La cle est pourtant la : c'est l'environnement qui refuse. Une cle
    // restee dans un `.env` de developpement ne doit pas pouvoir faire
    // payer une suite de tests.
    (new AppServiceProvider($this->app))->register();
    $this->app->forgetInstance(SpeechProvider::class);

    expect(app(SpeechProvider::class))->toBeInstanceOf(PiperSpeechProvider::class);
});

/*
|--------------------------------------------------------------------------
| La forme de la reponse
|--------------------------------------------------------------------------
*/

it('retrouve l audio range au fond des etapes de l interaction', function (): void {
    // Le son arrive tantot sous `output_audio`, tantot au fond des etapes :
    // on accepte les deux plutot que de rendre la table muette sur un
    // detail de forme.
    Http::fake(['*' => Http::response([
        'steps' => [['content' => [['type' => 'audio', 'data' => base64_encode(AUDIO_FEINT)]]]],
    ])]);

    $service = new GeminiSpeechProvider;

    expect($service->synthetiser('Bonsoir.'))->toBe(AUDIO_FEINT);
});

it('se tait sur une reponse sans audio, sans rien ecrire sur disque', function (): void {
    Http::fake(['*' => Http::response(['steps' => []])]);

    $message = narrationDuMj($this->partie, 'Bonsoir.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertStatus(503);

    expect(Storage::disk('local')->files('voix'))->toBeEmpty();
});

/*
|--------------------------------------------------------------------------
| Ce que la salle annonce
|--------------------------------------------------------------------------
*/

it('annonce a la salle quelle voix parle, et laquelle', function (): void {
    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('partie.voixServeur', true)
            // Le panneau de reglages ne peut pas promettre la meme chose
            // d'une voix locale et d'une voix distante : il doit savoir
            // laquelle parle.
            ->where('partie.voixMoteur', 'gemini')
            ->where('partie.voixNom', 'conteur')
            ->where('partie.voixCatalogue.0.id', 'conteur')
            ->where('partie.voixCatalogue.0.libelle', 'Conteur (voix masculine, grave)')
            // Quatre voix, pas trente : chaque timbre ecoute est une
            // synthese de plus a payer pour le MEME texte.
            ->has('partie.voixCatalogue', 4));
});
