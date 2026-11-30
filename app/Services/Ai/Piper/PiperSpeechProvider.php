<?php

declare(strict_types=1);

namespace App\Services\Ai\Piper;

use App\Services\Ai\Contracts\SpeechProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
     * long recit reste un long recit : on laisse de la marge.
     */
    private const DELAI = 30;

    public function estActif(): bool
    {
        return $this->base() !== null;
    }

    public function synthetiser(string $texte): ?string
    {
        $base = $this->base();
        $texte = trim($texte);

        if ($base === null || $texte === '') {
            return null;
        }

        try {
            $reponse = Http::timeout(self::DELAI)
                ->acceptJson()
                ->post($base.'/synthese', ['texte' => $texte]);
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
     * Le nom de la voix, demande une fois puis garde en memoire : il ne
     * change qu'a la reconstruction de l'image.
     */
    public function voix(): ?string
    {
        $base = $this->base();

        if ($base === null) {
            return null;
        }

        return Cache::remember('voix.nom', 3600, function () use ($base) {
            try {
                $reponse = Http::timeout(3)->get($base.'/sante');
            } catch (Throwable) {
                return null;
            }

            return $reponse->successful() ? $reponse->json('voix') : null;
        });
    }

    private function base(): ?string
    {
        $url = config('jdr.voix.url');

        return is_string($url) && $url !== '' ? rtrim($url, '/') : null;
    }
}
