<?php

declare(strict_types=1);

namespace App\Services\Ai\Gemini;

use App\Services\Ai\Contracts\SpeechProvider;
use App\Services\Voix\DecoupageNarration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * La voix du MJ, jouee par Gemini TTS.
 *
 * Piper ne sait que LIRE : le meme ton pour le decor et pour la replique du
 * garde. Ce moteur-ci accepte une direction de jeu segment par segment, et
 * c'est tout ce qui separe une narration recitee d'une narration jouee.
 *
 * Il se facture au caractere, ce que le projet refusait jusqu'ici. Trois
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
class GeminiSpeechProvider implements SpeechProvider
{
    private const URL = 'https://generativelanguage.googleapis.com/v1beta/interactions';

    /** Une narration de quatre paragraphes se synthetise en quelques secondes. */
    private const DELAI = 60;

    /**
     * Au-dela, ce n'est plus une narration.
     *
     * Le plafond mensuel protege la facture du mois ; celui-ci protege d'un
     * seul appel parti de travers sur un texte envoye par erreur.
     */
    private const MAX_CARACTERES = 5000;

    /**
     * Quatre voix, pas trente.
     *
     * Le moteur en propose une trentaine, mais chaque timbre supplementaire
     * est une synthese de plus a payer pour le MEME texte. Quatre suffisent
     * a ce que chacun trouve une voix qu'il supporte deux heures durant.
     *
     * @var array<string, array{timbre: string, libelle: string, genre: string}>
     */
    private const CATALOGUE = [
        'conteur' => ['timbre' => 'Charon', 'libelle' => 'Conteur (voix masculine, grave)', 'genre' => 'm'],
        'barde' => ['timbre' => 'Puck', 'libelle' => 'Barde (voix masculine, vive)', 'genre' => 'm'],
        'conteuse' => ['timbre' => 'Kore', 'libelle' => 'Conteuse (voix féminine, posée)', 'genre' => 'f'],
        'oracle' => ['timbre' => 'Leda', 'libelle' => 'Oracle (voix féminine, claire)', 'genre' => 'f'],
    ];

    public function __construct(
        private readonly DecoupageNarration $decoupage = new DecoupageNarration,
    ) {}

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
            return null;
        }

        $segments = $this->decoupage->decouper($texte);

        if ($segments === []) {
            return null;
        }

        try {
            $reponse = Http::timeout(self::DELAI)
                ->withHeaders(['x-goog-api-key' => $cle])
                ->acceptJson()
                ->post(self::URL, $this->charge($segments, $voix));
        } catch (Throwable $e) {
            Log::warning('Service de voix injoignable', ['erreur' => $e->getMessage()]);

            return null;
        }

        if ($reponse->failed()) {
            Log::warning('Synthese vocale refusee', [
                'statut' => $reponse->status(),
                'corps' => mb_substr($reponse->body(), 0, 200),
            ]);

            return null;
        }

        $audio = $this->audio($reponse->json());

        if ($audio === null) {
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
        $defaut = (string) config('jdr.voix.gemini.defaut', '');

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
            ];
        }

        return $catalogue;
    }

    public function moteur(): string
    {
        return 'gemini';
    }

    /**
     * La requete : un segment de texte par ton a prendre.
     *
     * Le recit et les repliques partent dans le MEME appel. Les decouper en
     * plusieurs appels donnerait des morceaux a recoller, des silences aux
     * jointures, et autant d'allers-retours factures.
     *
     * @param  list<array{texte: string, dialogue: bool}>  $segments
     * @return array<string, mixed>
     */
    private function charge(array $segments, ?string $voix): array
    {
        $contenu = [];

        foreach ($segments as $segment) {
            $contenu[] = [
                'type' => 'text',
                'text' => $segment['texte'],
                'annotations' => [[
                    'type' => 'speech_metadata',
                    'style' => $this->direction($segment['dialogue']),
                ]],
            ];
        }

        return [
            'model' => (string) config('jdr.voix.gemini.modele'),
            'input' => [[
                'type' => 'user_input',
                'content' => $contenu,
            ]],
            // Sans flux : la reponse unitaire porte un vrai conteneur WAV,
            // que le cache disque et le navigateur savent deja traiter. Le
            // flux rendrait du PCM nu, a emballer nous-memes pour un gain de
            // latence que le cache annule des la deuxieme ecoute.
            'response_format' => ['type' => 'audio'],
            'generation_config' => [
                'speech_config' => [['voice' => $this->timbre($voix)]],
            ],
        ];
    }

    /**
     * Ce qu'on demande au moteur de JOUER.
     *
     * Reglable sans toucher au code : le ton juste pour une table ne l'est
     * pas pour une autre, et c'est le seul endroit ou il se regle.
     */
    private function direction(bool $dialogue): string
    {
        return (string) config($dialogue
            ? 'jdr.voix.gemini.style_dialogue'
            : 'jdr.voix.gemini.style_recit');
    }

    /**
     * Le timbre du moteur, derriere l'identifiant montre au joueur.
     *
     * Une preference perimee ne doit pas rendre la table muette : inconnue,
     * c'est la voix par defaut qui parle.
     */
    private function timbre(?string $voix): string
    {
        $choisie = $voix !== null && isset(self::CATALOGUE[$voix])
            ? $voix
            : (string) $this->voix();

        return self::CATALOGUE[$choisie]['timbre'] ?? 'Charon';
    }

    /**
     * L'audio de la reponse, quelle que soit la forme qu'elle prend.
     *
     * Il arrive en base64, tantot sous `output_audio`, tantot au fond des
     * etapes de l'interaction. On accepte les deux plutot que de rendre la
     * table muette sur un detail de forme.
     */
    private function audio(mixed $corps): ?string
    {
        if (! is_array($corps)) {
            return null;
        }

        $donnees = $corps['output_audio']['data'] ?? null;

        if (! is_string($donnees)) {
            $donnees = $this->premiereDonnee($corps['steps'] ?? null);
        }

        if (! is_string($donnees) || $donnees === '') {
            return null;
        }

        $decode = base64_decode($donnees, true);

        return $decode === false || $decode === '' ? null : $decode;
    }

    private function premiereDonnee(mixed $noeud): ?string
    {
        if (! is_array($noeud)) {
            return null;
        }

        if (isset($noeud['data']) && is_string($noeud['data'])) {
            return $noeud['data'];
        }

        foreach ($noeud as $enfant) {
            $trouve = $this->premiereDonnee($enfant);

            if ($trouve !== null) {
                return $trouve;
            }
        }

        return null;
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
        $cle = config('services.gemini.key');

        return is_string($cle) && $cle !== '' ? $cle : null;
    }
}
