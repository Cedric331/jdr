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
     * De quoi joindre le service et charger un modele encore froid.
     *
     * C'est le plancher, pas le delai : ce qui suit s'y ajoute en fonction
     * de la longueur du texte.
     */
    private const DELAI_PLANCHER = 15;

    /**
     * Caracteres synthetises par seconde, pris au plus lent.
     *
     * Un delai FIXE etait faux aux deux bouts, et il a lache en production :
     * trente secondes, cURL 28, et le repli gratuit a disparu en silence.
     * Mesure sur une narration ordinaire de 1 768 caracteres : 7 s avec
     * `siwis`, 22 s avec `tom`, dont le modele echantillonne plus haut. Le
     * VPS a moins de coeurs que la machine de mesure, d'ou un chiffre pris
     * bas : mieux vaut attendre un peu trop qu'abandonner un son qui
     * arrivait.
     *
     * Le texte reste borne par ailleurs (le service refuse au-dela de
     * 20 000 caracteres), donc ce calcul ne peut pas s'emballer.
     */
    private const CARACTERES_PAR_SECONDE = 40;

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
            $reponse = Http::timeout($this->delai($texte))
                ->acceptJson()
                ->post($base.'/synthese', $charge);
        } catch (Throwable $e) {
            Log::warning('Service de voix injoignable', [
                'erreur' => $e->getMessage(),
                'caracteres' => mb_strlen($texte),
                'delai' => $this->delai($texte),
            ]);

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
     * Le delai accorde a CE texte.
     *
     * Une narration de deux pages ne se synthetise pas dans le temps d'un
     * « bonjour », et un service tombe n'a pas a faire attendre deux
     * minutes : le delai suit la seule grandeur qui decide du calcul.
     */
    public function delai(string $texte): int
    {
        return self::DELAI_PLANCHER
            + (int) ceil(mb_strlen($texte) / self::CARACTERES_PAR_SECONDE);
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

    /**
     * Piper ne prend aucune direction de jeu : il lit. Seul le modele
     * local peut changer le son, et il est deja dans le timbre.
     */
    public function empreinteDeDirection(): string
    {
        return 'piper';
    }

    /**
     * Inconnu sans interroger le conteneur : son VOIX_DEFAUT est a lui.
     * Le moteur est local et gratuit, une synthese en double coute moins
     * qu'un aller-retour de catalogue a chaque ecoute.
     */
    public function timbreParDefaut(): ?string
    {
        return null;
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
                // Le catalogue francais de Piper s'arrete a `medium` : c'est
                // un plafond du modele, pas un reglage, et aucune de ces
                // voix n'egale une synthese payante. Elles ne coutent
                // simplement rien, et le joueur doit pouvoir faire ce
                // calcul lui-meme.
                'qualite' => 'gratuite',
            ];
        }

        return $catalogue;
    }

    public function moteur(): string
    {
        return 'piper';
    }

    /** Piper ne rend que du WAV : c'est le modele, pas un reglage. */
    public function format(): string
    {
        return 'wav';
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
