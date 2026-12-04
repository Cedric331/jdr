<?php

declare(strict_types=1);

namespace App\Services\Ai\OpenAi;

use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Voix\CreditVoixEpuise;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * La voix du MJ, jouee par OpenAI.
 *
 * Piper ne sait que LIRE : le meme ton pour le decor et pour la replique du
 * garde. Ce moteur-ci accepte une direction de jeu, et c'est tout ce qui
 * separe une narration recitee d'une narration jouee. Une seule cle couvre
 * la voix ET les illustrations du module images, au lieu d'un deuxieme
 * fournisseur pour un seul usage.
 *
 * La direction passe par le champ `instructions`, UNE consigne pour tout
 * l'appel : le texte part entier, guillemets compris, et la consigne dit au
 * moteur d'incarner ce qui est entre guillemets. Decouper en un appel par
 * segment donnerait des morceaux a recoller, des silences aux jointures, et
 * autant d'appels factures.
 *
 * Il se facture a l'usage, ce que le projet refusait jusqu'ici. Trois
 * garde-fous le rendent tenable, et aucun n'est decoratif :
 *
 * 1. le cache disque sous l'empreinte du TEXTE, tenu par le controleur :
 *    une narration ecoutee par quatre joueurs n'est payee qu'une fois ;
 * 2. un catalogue VOLONTAIREMENT court, parce que le chemin du cache porte
 *    le timbre : quatre joueurs sur quatre voix, c'est quatre fois la
 *    facture pour le meme texte ;
 * 3. un plafond mensuel de caracteres. Au-dela, le serveur se tait et le
 *    navigateur reprend la main. Une facture ne doit pas pouvoir surprendre.
 */
class OpenAiSpeechProvider implements SpeechProvider
{
    private const URL = 'https://api.openai.com/v1/audio/speech';

    /** Une narration de quatre paragraphes se synthetise en quelques secondes. */
    private const DELAI = 60;

    /**
     * Au-dela, ce n'est plus une narration, et c'est aussi la limite du
     * point de terminaison.
     *
     * Le plafond mensuel protege la facture du mois ; celui-ci protege d'un
     * seul appel parti de travers sur un texte envoye par erreur.
     */
    private const MAX_CARACTERES = 4096;

    /**
     * Quatre voix sur treize, et le tri n'est pas qu'une affaire de gout.
     *
     * Le catalogue d'OpenAI melange DEUX generations sous un seul point de
     * terminaison, et l'ecart s'entend. `marin` et `cedar` sont les seules
     * que la documentation recommande : elles prennent la direction de jeu,
     * marquent les silences et les reprises de souffle. Les onze autres
     * viennent des modeles `tts-1`, acceptent `instructions` du bout des
     * levres, et recitent. La table a essaye `onyx` et `echo`, deux de
     * celles-la : ce qu'elle a entendu n'etait pas un probleme de reglage.
     *
     * Deux voix de generation precedente restent proposees, choisies pour
     * la narration et non prises au hasard : elles donnent un point de
     * comparaison, et le grave de `ballad` ne se retrouve pas ailleurs.
     * Leur niveau est AFFICHE, pour qu'un joueur decu sache que c'est la
     * voix et non le service.
     *
     * Quatre, pas treize, parce que le chemin du cache porte le timbre :
     * chaque voix ecoutee est une synthese de plus a payer pour le meme
     * texte.
     *
     * Les identifiants sont ceux du moteur. L'ancien catalogue portait des
     * noms de role (`conteur`, `barde`) herites d'un fournisseur retire :
     * ils designaient des voix que personne n'a choisies sous ce nom, et
     * une preference perimee retombe de toute facon sur la voix par defaut.
     *
     * @var array<string, array{libelle: string, genre: string, qualite: string}>
     */
    private const CATALOGUE = [
        'cedar' => ['libelle' => 'Cedar (masculine, chaleureuse)', 'genre' => 'm', 'qualite' => 'superieure'],
        'marin' => ['libelle' => 'Marin (féminine, claire)', 'genre' => 'f', 'qualite' => 'superieure'],
        'ballad' => ['libelle' => 'Ballad (masculine, posée)', 'genre' => 'm', 'qualite' => 'moyenne'],
        'sage' => ['libelle' => 'Sage (féminine, mesurée)', 'genre' => 'f', 'qualite' => 'moyenne'],
    ];

    public function estActif(): bool
    {
        return $this->cle() !== null;
    }

    public function synthetiser(string $texte, ?string $voix = null): ?string
    {
        $cle = $this->cle();
        $texte = trim($texte);

        if ($cle === null || $texte === '') {
            return null;
        }

        if (mb_strlen($texte) > self::MAX_CARACTERES) {
            Log::warning('Texte trop long pour la synthese', ['caracteres' => mb_strlen($texte)]);

            return null;
        }

        if (! $this->sousLePlafond($texte)) {
            // Le joueur doit LIRE pourquoi la voix s'est tue, plutot que
            // d'entendre celle du navigateur sans comprendre : c'est a
            // l'hote de recharger, ou de couper la voix payante.
            throw new CreditVoixEpuise('Plafond mensuel de synthese atteint.');
        }

        try {
            $reponse = Http::timeout(self::DELAI)
                ->withToken($cle)
                ->post(self::URL, $this->charge($texte, $voix));
        } catch (Throwable $e) {
            Log::warning('Service de voix injoignable', ['erreur' => $e->getMessage()]);

            return null;
        }

        if ($reponse->failed()) {
            Log::warning('Synthese vocale refusee', [
                'statut' => $reponse->status(),
                'corps' => mb_substr($reponse->body(), 0, 200),
            ]);

            // Un refus de FACTURATION n'est pas une panne : le service va
            // tres bien, c'est le credit qui manque, et ca se dit au joueur.
            if ($this->manqueDeCredit($reponse->status(), $reponse->body())) {
                throw new CreditVoixEpuise('Le fournisseur refuse : credit insuffisant.');
            }

            return null;
        }

        // La reponse EST l'audio : pas d'enveloppe JSON, pas de base64.
        $audio = $reponse->body();

        if ($audio === '') {
            Log::warning('Reponse de synthese sans audio');

            return null;
        }

        // Compte APRES coup : un appel refuse ne doit pas entamer le plafond
        // du mois, sinon une panne du service fermerait la voix pour tous.
        $this->compter($texte);

        return $audio;
    }

    public function voix(): ?string
    {
        $defaut = (string) config('jdr.voix.openai.defaut', '');

        return isset(self::CATALOGUE[$defaut]) ? $defaut : array_key_first(self::CATALOGUE);
    }

    public function voixDisponibles(): array
    {
        $catalogue = [];

        foreach (self::CATALOGUE as $identifiant => $entree) {
            $catalogue[] = [
                'id' => $identifiant,
                'libelle' => $entree['libelle'],
                'genre' => $entree['genre'],
                'qualite' => $entree['qualite'],
            ];
        }

        return $catalogue;
    }

    public function moteur(): string
    {
        return 'openai';
    }

    public function format(): string
    {
        return 'mp3';
    }

    /**
     * La requete : le texte entier, une consigne, un timbre.
     *
     * Le format demande est le MP3, et c'est une correction. Le WAV
     * faisait HUIT MEGAOCTETS ET DEMI pour une narration ordinaire,
     * mesure sur un fichier de production : le joueur attendait le
     * telechargement autant que la synthese, et le payait a chaque
     * timbre, puisque le chemin du cache porte la voix. Le meme texte
     * compresse tient en quelques centaines de kilooctets, et un
     * element `audio` commence a jouer sans attendre la fin.
     *
     * @return array<string, mixed>
     */
    private function charge(string $texte, ?string $voix): array
    {
        return [
            'model' => (string) config('jdr.voix.openai.modele'),
            'input' => $texte,
            'voice' => $this->timbre($voix),
            'instructions' => $this->direction(),
            'response_format' => 'mp3',
        ];
    }

    /**
     * Ce qu'on demande au moteur de JOUER.
     *
     * Une seule consigne pour tout l'appel : le recit d'abord, puis ce qu'il
     * faut faire des repliques, que le MJ ecrit deja entre guillemets
     * francais. Reglable sans toucher au code : le ton juste pour une table
     * ne l'est pas pour une autre.
     */
    private function direction(): string
    {
        return trim(sprintf(
            '%s Les passages entre guillemets « » sont des répliques de personnages : %s',
            (string) config('jdr.voix.openai.style_recit'),
            (string) config('jdr.voix.openai.style_dialogue'),
        ));
    }

    /**
     * Le timbre envoye au moteur.
     *
     * Une preference perimee ne doit pas rendre la table muette : une voix
     * inconnue, ou retiree du catalogue, retombe sur la voix par defaut.
     */
    private function timbre(?string $voix): string
    {
        return $voix !== null && isset(self::CATALOGUE[$voix])
            ? $voix
            : (string) $this->voix();
    }

    /**
     * Le refus est-il une affaire de credit ?
     *
     * 429 avec `insufficient_quota` : le compte n'a plus de credit. 402 :
     * paiement requis. Un simple depassement de debit (429 sans ce code)
     * reste une panne passagere, et retombe sur la voix du navigateur.
     */
    private function manqueDeCredit(int $statut, string $corps): bool
    {
        if ($statut === 402) {
            return true;
        }

        return $statut === 429
            && (str_contains($corps, 'insufficient_quota') || str_contains($corps, 'billing'));
    }

    /**
     * Le plafond du mois, en caracteres.
     *
     * C'est le seul garde-fou qui tienne face a une boucle, un robot ou une
     * soiree de reecoutes : le cout d'une synthese se compte au caractere,
     * pas a l'appel.
     */
    private function sousLePlafond(string $texte): bool
    {
        $plafond = (int) config('jdr.voix.plafond_caracteres', 0);

        if ($plafond <= 0) {
            return true;
        }

        $deja = (int) Cache::get($this->compteur(), 0);

        if ($deja + mb_strlen($texte) <= $plafond) {
            return true;
        }

        Log::warning('Plafond mensuel de synthese atteint', [
            'caracteres' => $deja,
            'plafond' => $plafond,
        ]);

        return false;
    }

    private function compter(string $texte): void
    {
        $compteur = $this->compteur();

        Cache::add($compteur, 0, now()->addDays(40));
        Cache::increment($compteur, mb_strlen($texte));
    }

    /**
     * Le mois est la cle : la remise a zero est donc automatique, sans tache
     * planifiee ni table a tenir.
     */
    private function compteur(): string
    {
        return 'voix.caracteres.'.now()->format('Y-m');
    }

    private function cle(): ?string
    {
        $cle = config('services.openai.key');

        return is_string($cle) && $cle !== '' ? $cle : null;
    }
}
