<?php

declare(strict_types=1);

namespace App\Services\Ai\Piper;

use App\Services\Ai\Contracts\SpeechProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Voix locale, servie par le conteneur `tts`.
 *
 * Aucun appel sortant, aucun cout par caractere, et surtout le meme son
 * pour tous les joueurs : la voix ne depend plus de ce que leur systeme a
 * installe. Une narration de jeu de role produit beaucoup de caracteres,
 * et c'est precisement ce que les services de synthese facturent.
 */
class PiperSpeechProvider implements SpeechProvider
{
    /**
     * La synthese tourne a plus de cinquante fois le temps reel, mais un
     * long recit reste un long recit : on laisse de la marge. Le premier
     * appel sur une voix encore jamais demandee paie en plus le chargement
     * de son modele, environ une demi-seconde.
     */
    private const DELAI = 30;

    public function estActif(): bool
    {
        return $this->base() !== null;
    }

    public function synthetiser(string $texte, ?string $voix = null): ?string
    {
        $base = $this->base();
        $texte = trim($texte);

        if ($base === null || $texte === '') {
            return null;
        }

        $charge = ['texte' => $texte];

        if ($voix !== null && $voix !== '') {
            $charge['voix'] = $voix;
        }

        try {
            $reponse = Http::timeout(self::DELAI)
                ->acceptJson()
                ->post($base.'/synthese', $charge);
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

        return $reponse->body();
    }

    /**
     * L'identifiant de la voix par defaut, demande une fois puis garde en
     * memoire : il ne change qu'a la reconstruction de l'image.
     */
    public function voix(): ?string
    {
        $sante = $this->sante();

        return is_string($sante['voix'] ?? null) ? $sante['voix'] : null;
    }

    public function voixDisponibles(): array
    {
        $catalogue = [];

        foreach ($this->sante()['disponibles'] ?? [] as $entree) {
            $identifiant = $entree['id'] ?? null;

            if (! is_string($identifiant) || $identifiant === '') {
                continue;
            }

            $genre = $entree['genre'] ?? '';

            $catalogue[] = [
                'id' => $identifiant,
                // Le service de synthese s'interdit les accents, l'affichage
                // non : le libelle se construit donc ici.
                'libelle' => Str::ucfirst($identifiant).($genre === 'm'
                    ? ' (voix masculine)'
                    : ($genre === 'f' ? ' (voix féminine)' : '')),
                'genre' => is_string($genre) ? $genre : '',
            ];
        }

        return $catalogue;
    }

    public function moteur(): string
    {
        return 'piper';
    }

    /**
     * L'etat du service, interroge une fois par heure.
     *
     * @return array<string, mixed>
     */
    private function sante(): array
    {
        $base = $this->base();

        if ($base === null) {
            return [];
        }

        return Cache::remember('voix.sante', 3600, function () use ($base) {
            try {
                $reponse = Http::timeout(3)->get($base.'/sante');
            } catch (Throwable) {
                return [];
            }

            if (! $reponse->successful()) {
                return [];
            }

            $corps = $reponse->json();

            return is_array($corps) ? $corps : [];
        });
    }

    private function base(): ?string
    {
        $url = config('jdr.voix.url');

        return is_string($url) && $url !== '' ? rtrim($url, '/') : null;
    }
}
