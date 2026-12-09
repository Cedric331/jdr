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
use App\Services\Ai\OpenAi\OpenAiSpeechProvider;
use App\Services\Ai\Piper\PiperSpeechProvider;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * La voix facturee.
 *
 * Elle existe parce que la voix locale LIT le texte quand il faudrait le
 * JOUER : meme ton pour le decor et pour la replique du garde. Mais elle se
 * paie a l'usage, ce que le projet refusait jusqu'ici, et c'est la seule
 * depense du jeu qui ne passe pas par `CostGuard`. Ce que ce fichier
 * surveille, c'est donc moins le son que la facture.
 */
const AUDIO_FEINT = 'RIFF-faux-wav';

beforeEach(function (): void {
    Storage::fake('local');
    Cache::flush();

    config([
        'jdr.voix.moteur' => 'openai',
        'jdr.voix.disque' => 'local',
        'jdr.voix.plafond_caracteres' => 1000000,
        'jdr.voix.openai.defaut' => 'cedar',
        'jdr.voix.openai.modele' => 'gpt-4o-mini-tts',
        'jdr.voix.openai.style_recit' => 'Conteur grave et pose.',
        'jdr.voix.openai.style_dialogue' => 'Replique incarnee.',
        'services.openai.key' => 'cle-de-test',
    ]);

    $this->app->singleton(SpeechProvider::class, fn () => new OpenAiSpeechProvider);

    $this->joueur = User::factory()->create(['name' => 'Elwen']);

    // La voix payante est reservee aux tables d'un hote administrateur
    // (9 decembre 2026) : la table d'essai en a un, sinon tout ce fichier
    // testerait le repli Piper au lieu d'OpenAI.
    $this->partie = Campaign::factory()->create([
        'owner_id' => User::factory()->admin()->create()->id,
    ]);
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

/** La reponse d'OpenAI EST l'audio : pas d'enveloppe JSON, pas de base64. */
function reponseAudio(): PromiseInterface
{
    return Http::response(AUDIO_FEINT, 200, ['Content-Type' => 'audio/wav']);
}

/*
|--------------------------------------------------------------------------
| La direction de jeu
|--------------------------------------------------------------------------
*/

it('part en un seul appel, texte entier et direction de jeu comprise', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $texte = 'L’aubergiste pose la chope. « Ne montez pas ce soir. » Il se détourne.';
    $message = narrationDuMj($this->partie, $texte);

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk()
        // MP3 et non WAV : une narration ordinaire faisait huit
        // megaoctets et demi, mesures sur un fichier de production, et le
        // joueur attendait le telechargement autant que la synthese.
        ->assertHeader('Content-Type', 'audio/mpeg');

    Http::assertSent(function ($requete) use ($texte): bool {
        $donnees = $requete->data();

        // Le texte part ENTIER, guillemets compris : c'est la consigne qui
        // dit au moteur d'incarner ce qui est entre guillemets. Decouper en
        // un appel par segment donnerait des morceaux a recoller et autant
        // d'appels factures.
        expect($donnees['model'])->toBe('gpt-4o-mini-tts')
            ->and($donnees['input'])->toBe($texte)
            ->and($donnees['response_format'])->toBe('mp3')
            ->and($donnees['instructions'])->toContain('Conteur grave et pose.')
            ->and($donnees['instructions'])->toContain('guillemets')
            ->and($donnees['instructions'])->toContain('Replique incarnee.');

        return true;
    });

    Http::assertSentCount(1);
});

it('sert le timbre choisi sans demander de catalogue', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $message = narrationDuMj($this->partie, 'Un texte precis.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message, 'voix' => 'marin']))
        ->assertOk();

    // Le catalogue est fige dans le code : contrairement au service local,
    // verifier une preference ne coute pas un aller-retour.
    Http::assertSentCount(1);
    Http::assertSent(fn ($requete) => $requete->data()['voice'] === 'marin');
});

it('fait parler la voix par defaut quand la preference est inconnue', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $service = new OpenAiSpeechProvider;

    // Une preference perimee ne doit pas rendre la table muette.
    expect($service->synthetiser('Bonsoir.', 'timbre-disparu'))->toBe(AUDIO_FEINT);

    Http::assertSent(fn ($requete) => $requete->data()['voice'] === 'cedar');
});

/*
|--------------------------------------------------------------------------
| La facture
|--------------------------------------------------------------------------
*/

it('ne paie qu une fois une narration ecoutee par plusieurs joueurs', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $tiers = User::factory()->create();
    $this->partie->members()->attach($tiers->id, ['role' => CampaignRole::Joueur->value]);

    $message = narrationDuMj($this->partie, 'Un texte precis.');
    $url = route('parties.voix', [$this->partie, $message]);

    $this->actingAs($this->joueur)->get($url)->assertOk();
    $this->actingAs($tiers)->get($url)->assertOk();
    $this->actingAs($this->joueur)->get($url)->assertOk();

    Http::assertSentCount(1);
    // Le chemin porte le FORMAT du moteur : changer de moteur ne doit pas
    // faire servir un MP3 sous une extension `.wav`, ni relire le fichier
    // d'un autre format comme s'il etait du sien.
    Storage::disk('local')->assertExists(cheminDuSon('Un texte precis.', null, 'mp3'));
});

it('dit au joueur que le credit est epuise plutot que de se taire', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    config(['jdr.voix.plafond_caracteres' => 20]);
    Cache::put('voix.caracteres.'.now()->format('Y-m'), 15);

    $message = narrationDuMj($this->partie, 'Une narration bien trop longue pour ce qu il reste.');

    // 402 et pas 503 : ce n'est pas une panne, c'est le credit. Le joueur
    // doit le LIRE au lieu d'entendre la voix du navigateur sans comprendre
    // pourquoi la bonne s'est tue.
    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertStatus(402);

    Http::assertNothingSent();
});

it('traduit un refus de facturation du fournisseur en credit epuise', function (): void {
    Http::fake(['api.openai.com/*' => Http::response(
        ['error' => ['type' => 'insufficient_quota']], 429,
    )]);

    $message = narrationDuMj($this->partie, 'Douze mots.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertStatus(402);

    // Rien n'a ete servi : le plafond du mois n'est pas entame non plus.
    expect(Cache::get('voix.caracteres.'.now()->format('Y-m')))->toBeNull();
});

it('compte les caracteres reellement synthetises', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $message = narrationDuMj($this->partie, 'Douze mots.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    expect(Cache::get('voix.caracteres.'.now()->format('Y-m')))
        ->toBe(mb_strlen('Douze mots.'));
});

it('n entame pas le plafond quand l appel a echoue', function (): void {
    Http::fake(['api.openai.com/*' => Http::response(['error' => 'quota'], 429)]);

    $message = narrationDuMj($this->partie, 'Douze mots.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertStatus(503);

    // Sinon une panne du service finirait par fermer la voix pour tous.
    expect(Cache::get('voix.caracteres.'.now()->format('Y-m')))->toBeNull();
    expect(Storage::disk('local')->files('voix'))->toBeEmpty();
});

/**
 * CE TEST A CHANGE DE SENS, et c'est une decision.
 *
 * Il verifiait qu'un texte de plus de 4 096 caracteres etait refuse sans
 * appel. C'etait prendre la limite d'OpenAI pour la notre : le joueur
 * perdait la voix sur une narration un peu longue, en silence, et les
 * narrations de la table montent a 4 026 caracteres.
 *
 * Une narration ne se tronque jamais. On decoupe, on recolle, et le texte
 * passe en entier.
 */
it('fait passer un texte demesure en plusieurs appels', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $service = new OpenAiSpeechProvider;

    expect($service->synthetiser(str_repeat('a', 4097)))->not->toBeNull();

    Http::assertSent(fn ($requete) => mb_strlen($requete->data()['input']) <= 4096);
});

/*
|--------------------------------------------------------------------------
| Quand la cle manque
|--------------------------------------------------------------------------
*/

it('se tait sans cle, sans rien envoyer', function (): void {
    config(['services.openai.key' => '']);
    Http::fake();

    $service = new OpenAiSpeechProvider;

    expect($service->estActif())->toBeFalse()
        ->and($service->synthetiser('Bonsoir.'))->toBeNull();

    Http::assertNothingSent();
});

it('retombe sur la voix locale quand la cle manque', function (): void {
    config(['services.openai.key' => '', 'jdr.voix.url' => 'http://tts:5000']);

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

it('se tait sur une reponse vide, sans rien ecrire sur disque', function (): void {
    Http::fake(['api.openai.com/*' => Http::response('', 200)]);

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
            ->where('partie.voixMoteur', 'openai')
            ->where('partie.voixNom', 'cedar')
            ->where('partie.voixCatalogue.0.id', 'cedar')
            // Le NIVEAU part avec le catalogue : le joueur doit savoir ce
            // qu'il va entendre avant de depenser un essai par voix, et une
            // voix decevante doit pouvoir etre mise en cause, pas le
            // service.
            ->where('partie.voixCatalogue.0.qualite', 'superieure')
            // Quatre voix sur treize : le catalogue d'OpenAI melange deux
            // generations, et chaque timbre ecoute est une synthese de plus
            // a payer pour le MEME texte.
            ->has('partie.voixCatalogue', 4));
});

/**
 * Les onze voix de generation precedente recitent au lieu de jouer : la
 * table en a essaye deux (`onyx`, `echo`) et a mis le service en cause.
 * Celles qu'on garde sont donc annoncees pour ce qu'elles sont.
 */
it('annonce le niveau de chaque voix, et garde les recommandees en tete', function (): void {
    $catalogue = collect((new OpenAiSpeechProvider)->voixDisponibles());

    expect($catalogue)->toHaveCount(4)
        // Les deux seules que la documentation recommande, et elles
        // passent devant : c'est la premiere qu'on entend sans choisir.
        ->and($catalogue->take(2)->pluck('id')->all())->toBe(['cedar', 'marin'])
        ->and($catalogue->where('qualite', 'superieure'))->toHaveCount(2)
        ->and($catalogue->where('qualite', 'moyenne'))->toHaveCount(2)
        // Chaque voix dit son niveau : sans lui, le panneau ne peut pas
        // l'afficher, et le joueur choisit a l'aveugle.
        ->and($catalogue->whereNull('qualite'))->toBeEmpty()
        // Plus un seul nom de role herite du fournisseur retire.
        ->and($catalogue->pluck('id')->all())
        ->not->toContain('conteur', 'barde', 'conteuse', 'oracle');
});

/**
 * HUIT MEGAOCTETS ET DEMI pour une narration ordinaire : c'est ce qu'un
 * fichier de production pesait en WAV, et le joueur attendait son
 * telechargement autant que la synthese. Il le payait a chaque timbre,
 * puisque le chemin du cache porte la voix.
 *
 * Le format n'est pas un detail de stockage : c'est la moitie du temps
 * d'attente avant le premier mot.
 */
it('sert un audio compresse, et par plages', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $message = narrationDuMj($this->partie, 'Un texte a entendre.');

    $reponse = $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk()
        ->assertHeader('Content-Type', 'audio/mpeg');

    // Les requetes de PLAGE : sans elles, un element `audio` attend le
    // telechargement complet avant de jouer la premiere seconde, et ne
    // sait pas se deplacer dans la piste.
    expect($reponse->headers->get('Accept-Ranges'))->toBe('bytes')
        // Et prive : l'audio d'une partie n'a rien a faire dans le cache
        // d'un intermediaire partage.
        ->and($reponse->headers->get('Cache-Control'))->toContain('private');
});

/**
 * Le moteur local ne sait rendre que du WAV : c'est son modele, pas un
 * reglage. Le chemin du cache doit donc suivre le moteur, sinon un
 * changement de moteur ferait relire un MP3 sous une extension `.wav`.
 */
it('garde a chaque moteur son format', function (): void {
    expect((new OpenAiSpeechProvider)->format())->toBe('mp3')
        ->and((new PiperSpeechProvider)->format())->toBe('wav');
});

/*
|--------------------------------------------------------------------------
| Une narration, une synthese
|--------------------------------------------------------------------------
|
| Le son est garde sous l'empreinte du texte ET du timbre. Deux joueurs sur
| la meme voix ne paient donc qu'une synthese ; deux joueurs sur deux voix
| en paient deux pour le MEME texte, et a cinq joueurs libres de choisir,
| une narration peut se payer cinq fois.
*/

it('paie deux fois le meme texte quand les timbres different', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $tiers = User::factory()->create();
    $this->partie->members()->attach($tiers->id, [
        'role' => CampaignRole::Joueur->value,
    ]);

    $message = narrationDuMj($this->partie, 'Un texte unique.');
    $url = route('parties.voix', [$this->partie, $message]);

    $this->actingAs($this->joueur)->get($url.'?voix=cedar')->assertOk();
    $this->actingAs($tiers)->get($url.'?voix=marin')->assertOk();

    // C'est le constat, pas un souhait : il justifie le timbre impose.
    Http::assertSentCount(2);
});

/**
 * Le seul vrai levier d'economie sur la voix : l'hote fixe le timbre, et
 * le fichier devient le meme pour toute la table.
 */
it('ne paie qu une fois quand l hote impose le timbre', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $this->partie->forceFill([
        'settings' => [...$this->partie->settings, 'voix_imposee' => 'cedar'],
    ])->save();

    $tiers = User::factory()->create();
    $this->partie->members()->attach($tiers->id, [
        'role' => CampaignRole::Joueur->value,
    ]);

    $message = narrationDuMj($this->partie, 'Un texte unique.');
    $url = route('parties.voix', [$this->partie, $message]);

    // Chacun demande SA voix : le reglage de l'hote passe devant.
    $this->actingAs($this->joueur)->get($url.'?voix=marin')->assertOk();
    $this->actingAs($tiers)->get($url.'?voix=ballad')->assertOk();

    Http::assertSentCount(1);
    Http::assertSent(fn ($requete) => $requete->data()['voice'] === 'cedar');

    // Un seul fichier sur le disque, et non trois.
    expect(Storage::disk('local')->allFiles('voix'))->toHaveCount(1);
});

/**
 * Un timbre retire du catalogue ne doit pas rendre la table muette, ni
 * creer un repertoire a son nom : le reglage est relu contre le moteur en
 * service, qui peut avoir change depuis.
 */
it('ignore un timbre impose que le moteur ne connait plus', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $this->partie->forceFill([
        'settings' => [...$this->partie->settings, 'voix_imposee' => 'timbre-disparu'],
    ])->save();

    $message = narrationDuMj($this->partie, 'Un texte unique.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    Http::assertSent(fn ($requete) => $requete->data()['voice'] === 'cedar');
});

/*
|--------------------------------------------------------------------------
| Une narration ne se tronque jamais
|--------------------------------------------------------------------------
|
| Le point de terminaison d'OpenAI refuse au-dela de 4 096 caracteres. Ce
| n'est pas notre limite, et on ne peut pas la lever : on DECOUPE et on
| recolle. Les narrations de la table montent a 4 026 caracteres, soit
| soixante-dix de marge, et au premier texte plus long la voix se taisait
| sans que personne sache pourquoi.
|
| Cela ne coute rien de plus : la facturation est au caractere, pas a
| l'appel.
*/

it('decoupe un texte trop long au lieu de se taire', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    // Six mille signes, en phrases : au-dela de la limite, sous le double.
    $texte = trim(str_repeat(
        'La pluie bat les volets de l’auberge et personne ne sort. ',
        105,
    ));

    expect(mb_strlen($texte))->toBeGreaterThan(4096);

    $message = narrationDuMj($this->partie, $texte);

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    // Deux appels, pas vingt : on coupe au plafond, pas a la replique.
    Http::assertSentCount(2);

    // Et chaque morceau respecte la limite du fournisseur, sinon il
    // refuserait l'appel.
    Http::assertSent(fn ($requete) => mb_strlen($requete->data()['input']) <= 4096);
});

/** Le cas courant ne paie pas le decoupage : un texte court, un appel. */
it('n envoie qu un appel pour une narration ordinaire', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $message = narrationDuMj($this->partie, str_repeat('Un mot. ', 100));

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    Http::assertSentCount(1);
});

/**
 * Un paragraphe sans ponctuation forte plus long que le plafond existe.
 * Le coupe-t-on mal ? Oui, au caractere. Mais la voix parle, et c'est ce
 * qui compte : refuser l'appel entier la ferait taire.
 */
it('coupe meme une phrase interminable', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    $message = narrationDuMj($this->partie, str_repeat('mot ', 1500));

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    Http::assertSent(fn ($requete) => mb_strlen($requete->data()['input']) <= 4096);
});

/** Le plafond MENSUEL compte le texte entier une fois, pas par morceau. */
it('ne compte le texte qu une fois malgre le decoupage', function (): void {
    Http::fake(['api.openai.com/*' => reponseAudio()]);

    Cache::forget('voix.caracteres.'.now()->format('Y-m'));

    $texte = trim(str_repeat('La pluie bat les volets. ', 220));
    $message = narrationDuMj($this->partie, $texte);

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    expect((int) Cache::get('voix.caracteres.'.now()->format('Y-m')))
        ->toBe(mb_strlen($texte));
});

/*
|--------------------------------------------------------------------------
| L'accent, et ce qu'il fait a la cle du cache
|--------------------------------------------------------------------------
|
| AUCUNE VOIX DU CATALOGUE OPENAI N'EST FRANCAISE : leur documentation le
| dit, « les voix sont actuellement optimisees pour l'anglais ». Les treize
| lisent donc le francais avec l'accent anglo-saxon, et la table l'entend.
| Ce que la meme documentation donne, c'est l'ACCENT parmi ce que le champ
| `instructions` sait diriger : c'est le seul levier, et il ouvre la
| consigne parce que ce qui vient en premier pese le plus lourd.
*/

it('ouvre la direction par la langue, avant le jeu', function (): void {
    Http::fake(['*' => Http::response('ID3', 200)]);

    $message = narrationDuMj($this->partie, 'Un texte precis.');

    $this->actingAs($this->joueur)
        ->get(route('parties.voix', [$this->partie, $message]))
        ->assertOk();

    Http::assertSent(function ($requete): bool {
        $consigne = $requete['instructions'] ?? '';

        return str_starts_with($consigne, 'Tu es un conteur francais')
            && str_contains($consigne, 'SANS la moindre coloration anglaise');
    });
});

/**
 * Le son est garde sous l'empreinte du TEXTE, et c'est ce qui fait qu'une
 * narration ecoutee par quatre joueurs n'est payee qu'une fois. Mais le
 * texte n'est pas seul a decider du son : corriger l'accent sans toucher a
 * la cle aurait servi les anciens fichiers jusqu'a leur purge, et la
 * correction ne se serait entendue que sur les narrations neuves.
 */
it('change de cle quand la direction change', function (): void {
    $avant = app(SpeechProvider::class)
        ->empreinteDeDirection();

    config(['jdr.voix.openai.style_langue' => 'Parle en picard.']);

    expect(
        app(SpeechProvider::class)->empreinteDeDirection()
    )->not->toBe($avant);
});
