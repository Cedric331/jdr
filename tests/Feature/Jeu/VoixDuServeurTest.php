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
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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

/**
 * Une reponse privee se lit, elle ne s'ecoute pas.
 *
 * La policy protege deja l'audio des AUTRES joueurs. Ce refus-ci vise le
 * destinataire lui-meme, et pour une raison que le texte n'a pas : une voix
 * de synthese PARLE, et elle ne choisit pas qui l'entend. Deux joueurs dans
 * la meme piece, ou un salon vocal avec l'audio partage, et le secret que la
 * base, le canal Reverb et le prompt protegent se perd par le haut-parleur.
 */
it('ne synthetise aucun message prive, pas meme pour son destinataire', function (): void {
    Http::fake(['*' => Http::response('RIFF-faux-wav', 200)]);

    $prive = Message::factory()->create([
        'campaign_id' => $this->partie->id,
        'author_type' => AuthorType::Mj,
        'channel' => MessageChannel::PriveMj,
        'recipient_user_id' => $this->joueur->id,
        'content' => 'Personne ne t a vue prendre la bourse.',
    ]);

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $prive]))
        ->assertNotFound();

    // Un autre joueur est arrete plus tot encore, par la policy.
    $this->actingAs($this->tiers)
        ->get(route('parties.voix', [$this->partie, $prive]))
        ->assertForbidden();

    // Et rien n'a ete demande au service de synthese.
    Http::assertNothingSent();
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

    Storage::disk('local')->assertExists(cheminDuSon('Un texte precis.'));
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

it('annonce a la salle que le serveur sait parler, et avec quelles voix', function (): void {
    Http::fake(['*/sante' => Http::response([
        'pret' => true,
        'voix' => 'siwis',
        'disponibles' => [
            ['id' => 'siwis', 'genre' => 'f'],
            ['id' => 'tom', 'genre' => 'm'],
        ],
    ])]);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('partie.voixServeur', true)
            ->where('partie.voixNom', 'siwis')
            // Le libelle est construit ici : le service de synthese
            // s'interdit les accents, l'affichage non.
            // `qualite` part avec chaque voix : le catalogue francais de
            // Piper plafonne a `medium`, c'est un plafond du modele et non
            // un reglage, et le joueur doit pouvoir faire le calcul entre
            // une voix gratuite et une voix jouee avant de choisir.
            ->where('partie.voixCatalogue', [
                [
                    'id' => 'siwis',
                    'libelle' => 'Siwis (voix féminine)',
                    'genre' => 'f',
                    'qualite' => 'gratuite',
                ],
                [
                    'id' => 'tom',
                    'libelle' => 'Tom (voix masculine)',
                    'genre' => 'm',
                    'qualite' => 'gratuite',
                ],
            ]));
});

it('annonce que le serveur se tait quand le service est eteint', function (): void {
    $this->app->singleton(SpeechProvider::class, fn () => new NullSpeechProvider);

    $this->actingAs($this->joueur)
        ->get(route('parties.show', $this->partie))
        ->assertInertia(fn ($page) => $page
            ->where('partie.voixServeur', false)
            ->where('partie.voixNom', null)
            ->where('partie.voixCatalogue', []));
});

/*
|--------------------------------------------------------------------------
| Le choix de la voix
|--------------------------------------------------------------------------
|
| Une voix de narration est affaire de gout, et le catalogue francais de
| Piper s'arrete a la qualite moyenne : aucune ne convient a tout le monde.
| Le timbre est donc une preference d'ecoute, propre a chaque joueur, alors
| que le texte reste celui de toute la table.
|
*/

function catalogue(): PromiseInterface
{
    return Http::response([
        'pret' => true,
        'voix' => 'siwis',
        'disponibles' => [
            ['id' => 'siwis', 'genre' => 'f'],
            ['id' => 'tom', 'genre' => 'm'],
        ],
    ]);
}

it('synthetise avec la voix demandee et la range a part', function (): void {
    Http::fake([
        '*/sante' => catalogue(),
        '*/synthese' => Http::response('RIFF-tom', 200),
    ]);

    $message = messagePublic($this->partie, 'Un texte precis.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message, 'voix' => 'tom']))
        ->assertOk();

    Http::assertSent(fn ($requete) => str_ends_with($requete->url(), '/synthese')
        && $requete['voix'] === 'tom');

    // Deux timbres du meme texte sont deux fichiers : sans cela, le premier
    // joueur a ecouter imposerait sa voix a toute la table.
    Storage::disk('local')->assertExists(cheminDuSon('Un texte precis.', 'tom'));
    Storage::disk('local')->assertMissing(cheminDuSon('Un texte precis.'));
});

it('ignore une voix inconnue plutot que d en faire un repertoire', function (): void {
    Http::fake([
        '*/sante' => catalogue(),
        '*/synthese' => Http::response('RIFF', 200),
    ]);

    $message = messagePublic($this->partie, 'Un texte precis.');

    // Le nom entre dans un chemin de fichier : une valeur libre laisserait
    // un membre de la table remplir le disque d'un repertoire par caprice.
    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message, 'voix' => '../../evasion']))
        ->assertOk();

    $attendu = 'voix/'.(app(SpeechProvider::class)->timbreParDefaut() ?? 'defaut');

    expect(Storage::disk('local')->directories('voix'))->toBe([$attendu]);
});

it('ne demande pas le catalogue quand aucune voix n est choisie', function (): void {
    Http::fake(['*' => Http::response('RIFF', 200)]);

    $message = messagePublic($this->partie);

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    // Un seul appel, celui de la synthese : le cas courant ne paie pas un
    // aller-retour de verification.
    Http::assertSentCount(1);
});

/*
|--------------------------------------------------------------------------
| L'extrait des reglages
|--------------------------------------------------------------------------
*/

it('sert un extrait pour entendre une voix avant de la choisir', function (): void {
    Http::fake([
        '*/sante' => catalogue(),
        '*/synthese' => Http::response('RIFF-essai', 200),
    ]);

    // Sans lui, le joueur devrait attendre la prochaine narration pour
    // savoir si son choix lui convient, et recommencer a chaque essai.
    $this->actingAs($this->joueur)
        ->get(route('parties.voix.essai', [$this->partie, 'voix' => 'tom']))
        ->assertOk()
        ->assertHeader('Content-Type', 'audio/wav');

    Http::assertSent(fn ($requete) => str_ends_with($requete->url(), '/synthese')
        && $requete['voix'] === 'tom');
});

it('refuse l extrait a qui n est pas de la partie', function (): void {
    Http::fake(['*' => Http::response('RIFF', 200)]);

    $this->actingAs(User::factory()->create())
        ->get(route('parties.voix.essai', $this->partie))
        ->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| Le delai accorde a la synthese
|--------------------------------------------------------------------------
*/

/**
 * Le repli gratuit est tombe en production, cURL 28, trente secondes
 * depassees : le delai etait FIXE, et une vraie narration demande plus.
 *
 * Mesure sur 1 768 caracteres : 5 s avec `siwis`, 13 s avec `tom`, dont le
 * modele echantillonne plus haut, sur une machine a seize coeurs. Le VPS en
 * a moins. Un delai qui suit la longueur du texte attend juste assez des
 * deux cotes : il ne coupe pas un long recit, et ne fait pas patienter deux
 * minutes devant un service tombe.
 */
it('accorde a la synthese un delai proportionne au texte', function (): void {
    $voix = new PiperSpeechProvider;

    $court = $voix->delai('Bonjour.');
    $narration = $voix->delai(str_repeat('a', 1768));

    expect($court)->toBeLessThan(20)
        ->and($narration)->toBeGreaterThan(55)
        ->and($voix->delai(str_repeat('a', 20_000)))->toBeGreaterThan($narration);
});

/**
 * Un service injoignable ne doit pas rester muet dans les journaux : c'est
 * par eux qu'on a vu le repli gratuit disparaitre, et il faut y lire la
 * longueur du texte pour savoir si le delai etait en cause.
 */
it('journalise la longueur du texte quand le service ne repond pas', function (): void {
    Http::fake(fn () => throw new ConnectionException('cURL error 28'));

    Log::shouldReceive('warning')
        ->once()
        ->withArgs(function (string $message, array $contexte): bool {
            return $message === 'Service de voix injoignable'
                && $contexte['caracteres'] === 8
                && $contexte['delai'] > 0;
        });

    expect((new PiperSpeechProvider)->synthetiser('Bonjour.'))->toBeNull();
});

/**
 * Le chemin ou le son est garde, empreinte de direction comprise.
 *
 * Derive du fournisseur plutot que recopie : le jour ou l'on retouche la
 * direction de jeu, les tests suivent au lieu de rougir pour une raison
 * qui n'est pas un defaut.
 */
function cheminDuSon(string $texte, ?string $voix = null, string $format = 'wav'): string
{
    $fournisseur = app(SpeechProvider::class);

    return sprintf(
        'voix/%s/%s/%s.%s',
        // « Pas de preference » se resout en voix reelle, comme dans la
        // route : ranger le meme timbre sous deux noms le faisait payer
        // deux fois.
        $voix ?? $fournisseur->timbreParDefaut() ?? 'defaut',
        $fournisseur->empreinteDeDirection(),
        hash('sha256', $texte),
        $format,
    );
}
