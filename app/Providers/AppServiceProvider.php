<?php

declare(strict_types=1);

namespace App\Providers;

use Anthropic\Client;
use App\Models\AppSetting;
use App\Services\Ai\Anthropic\AnthropicNarrationProvider;
use App\Services\Ai\Anthropic\AnthropicSummaryProvider;
use App\Services\Ai\Anthropic\PayloadBuilder;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\Contracts\TranscriptionProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use App\Services\Ai\Fake\FakeSummaryProvider;
use App\Services\Ai\Null\NullImageProvider;
use App\Services\Ai\Null\NullSpeechProvider;
use App\Services\Ai\Null\NullTranscriptionProvider;
use App\Services\Ai\OpenAi\OpenAiImageProvider;
use App\Services\Ai\OpenAi\OpenAiSpeechProvider;
use App\Services\Ai\Piper\PiperSpeechProvider;
use App\Services\Gm\ToolRegistry;
use App\Services\Gm\Tools\ConsulterEntree;
use App\Services\Gm\Tools\ConsulterFiche;
use App\Services\Gm\Tools\ConsulterRegle;
use App\Services\Gm\Tools\LancerDes;
use App\Services\Gm\Tools\ListerLesEntrees;
use App\Services\Gm\Tools\RechercherJournal;
use App\Systemes\Contrat\SystemeDeJeu;
use App\Systemes\Registre;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Le module images ne s'allume que si l'interrupteur GLOBAL est
        // actif ET qu'une cle existe. Sinon c'est l'implementation inerte :
        // elle ne genere rien, n'appelle rien, et ne coute rien.
        $this->app->bind(ImageProvider::class, function ($app) {
            $cle = config('services.openai.key');

            // L'interrupteur global vit en base, pilote depuis Filament : le
            // .env ne fournit que la valeur d'amorcage de la migration.
            $actif = AppSetting::actif('images_enabled', (bool) config('jdr.images.enabled'));

            if (! $actif || ! is_string($cle) || $cle === '') {
                return new NullImageProvider;
            }

            return new OpenAiImageProvider;
        });

        // La voix du MJ, en trois marches, de la meilleure a la derniere.
        //
        // OpenAI JOUE le texte au lieu de le lire, mais se facture a
        // l'usage : il ne prend la main que si une cle existe. Sans elle,
        // le conteneur local reste le repli gratuit, et sans lui le
        // navigateur lit avec ses propres voix. Rien ne casse d'une marche
        // a l'autre, seule la qualite change.
        //
        // En test, jamais la voix facturee : une cle trainant dans un `.env`
        // de developpement ne doit pas pouvoir faire payer une suite de
        // tests.
        $this->app->singleton(SpeechProvider::class, function ($app) {
            $cle = config('services.openai.key');

            if (config('jdr.voix.moteur') === 'openai'
                && ! $app->environment('testing')
                && is_string($cle) && $cle !== ''
                // L'interrupteur global, tenu par l'administration : coupe,
                // la voix payante disparait de toutes les parties et la
                // marche gratuite reprend la main.
                && AppSetting::actif('voix_openai_enabled', true)
            ) {
                return new OpenAiSpeechProvider;
            }

            $url = config('jdr.voix.url');

            return is_string($url) && $url !== ''
                ? new PiperSpeechProvider
                : new NullSpeechProvider;
        });

        // La dictee se fait dans le navigateur, gratuitement : rien n'a
        // besoin d'arriver jusqu'au serveur. L'interface existe pour
        // qu'un service payant puisse etre branche un jour sans toucher
        // au reste.
        $this->app->bind(TranscriptionProvider::class, NullTranscriptionProvider::class);

        // Sans cle d'API, et en test, c'est le faux fournisseur qui repond.
        // L'application reste donc entierement utilisable et verifiable sans
        // depenser un centime, et aucun test ne peut appeler la vraie API
        // par inadvertance.
        $this->app->singleton(NarrationProvider::class, function ($app) {
            $cle = config('services.anthropic.key');

            if ($app->environment('testing') || ! is_string($cle) || $cle === '') {
                return new FakeNarrationProvider;
            }

            return AnthropicNarrationProvider::depuisLaConfiguration(
                $app->make(PayloadBuilder::class),
            );
        });

        $this->app->singleton(SummaryProvider::class, function ($app) {
            $cle = config('services.anthropic.key');

            if ($app->environment('testing') || ! is_string($cle) || $cle === '') {
                return new FakeSummaryProvider;
            }

            return new AnthropicSummaryProvider(new Client(apiKey: $cle));
        });

        // Les outils de lecture sont declares ici, dans un ordre qui n'a pas
        // a etre stable : ToolRegistry les trie lui-meme avant de les
        // envoyer, pour que le prefixe du prompt ne bouge pas d'un appel a
        // l'autre.
        // Les jeux installes. Le registre est un singleton : une
        // implementation porte des tables de regles constantes, et la
        // reconstruire a chaque ligne d'etat serait du travail refait pour
        // chaque personnage, a chaque tour.
        $this->app->singleton(Registre::class, function ($app) {
            $registre = new Registre($app);

            /** @var array<string, class-string<SystemeDeJeu>> $systemes */
            $systemes = (array) config('jdr.systemes', []);

            foreach ($systemes as $cle => $classe) {
                $registre->enregistrer((string) $cle, $classe);
            }

            return $registre;
        });

        $this->app->singleton(ToolRegistry::class, fn ($app) => new ToolRegistry([
            $app->make(ConsulterFiche::class),
            $app->make(ConsulterRegle::class),
            $app->make(ConsulterEntree::class),
            $app->make(ListerLesEntrees::class),
            $app->make(RechercherJournal::class),
            $app->make(LancerDes::class),
        ], $app->make(Registre::class)));
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        $this->limiterLeDebit();
        $this->traduireLesCourrielsDeCompte();
    }

    /**
     * Les deux courriels que Laravel ecrit a notre place.
     *
     * Ils partaient en ANGLAIS (« Hello! », « Reset Password »), sur une
     * application entierement francaise, et c'est le premier courriel
     * qu'un joueur public recoit. Les voici dans notre gabarit et dans
     * notre voix, sans passer par des fichiers de langue : le texte
     * d'origine n'est pas traduit, il est reecrit.
     */
    private function traduireLesCourrielsDeCompte(): void
    {
        ResetPassword::toMailUsing(function (object $notifiable, string $jeton): MailMessage {
            $lien = url(route('password.reset', [
                'token' => $jeton,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            return (new MailMessage)
                ->subject(config('app.name').' : votre nouveau mot de passe')
                ->markdown('mail.mot-de-passe-oublie', [
                    'adresse' => $notifiable->getEmailForPasswordReset(),
                    'lien' => $lien,
                    'minutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
                ]);
        });

        VerifyEmail::toMailUsing(function (object $notifiable, string $lien): MailMessage {
            return (new MailMessage)
                ->subject(config('app.name').' : confirmez votre adresse')
                ->markdown('mail.verifier-adresse', ['lien' => $lien]);
        });
    }

    /**
     * Limitation de debit.
     *
     * Un joueur qui noie la table gonfle aussi le bloc des « tours recents »
     * du prompt : c'est donc autant une mesure de cout qu'une mesure
     * d'usage.
     */
    private function limiterLeDebit(): void
    {
        RateLimiter::for('messages', function (Request $request): Limit {
            $parMinute = (int) config('jdr.tour.messages_par_minute', 10);

            return Limit::perMinute($parMinute)
                ->by($request->user()?->id ?: $request->ip());
        });

        // Le carnet s'enregistre tout seul a chaque pause de frappe : son
        // rythme normal n'a rien a voir avec celui d'un message, et il ne
        // coute ni token ni place dans le prompt.
        RateLimiter::for('notes', function (Request $request): Limit {
            return Limit::perMinute(60)
                ->by($request->user()?->id ?: $request->ip());
        });

        // La voix : chaque couple (texte, timbre) pas encore en cache
        // declenche une synthese, du CPU Piper ou des caracteres OpenAI
        // factures, plus ~4 Mo de WAV. Sans borne, un compte membre pouvait
        // scripter la synthese de tout le fil sur tous les timbres et
        // consommer le plafond du mois au detriment de la table. Trente par
        // minute laisse une lecture continue confortable.
        RateLimiter::for('voix', function (Request $request): Limit {
            return Limit::perMinute(30)
                ->by($request->user()?->id ?: $request->ip());
        });
    }
}
