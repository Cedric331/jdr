<?php

declare(strict_types=1);

namespace App\Services\Ai\OpenAi;

use App\Models\Campaign;
use App\Services\Ai\Contracts\ImageProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Generation d'illustrations chez OpenAI.
 *
 * Module OPTIONNEL. Pour qu'il serve, trois conditions doivent etre
 * reunies : l'interrupteur global, celui de la partie, et une cle. Il suffit
 * qu'une seule manque pour que rien ne parte.
 *
 * Reglages volontairement modestes par defaut — taille et qualite basses —
 * parce qu'une illustration est un agrement, pas le jeu. Le budget images
 * est separe de celui de la narration : une image ratee ne doit jamais
 * empecher un tour de se resoudre.
 */
class OpenAiImageProvider implements ImageProvider
{
    private const ENDPOINT = 'https://api.openai.com/v1/images/generations';

    private const TIMEOUT = 120;

    public function estActif(Campaign $campagne): bool
    {
        return $campagne->imagesActivees() && $this->cle() !== null;
    }

    public function generer(Campaign $campagne, string $prompt, array $options = []): ?string
    {
        if (! $this->estActif($campagne)) {
            return null;
        }

        $reponse = Http::withToken((string) $this->cle())
            ->timeout(self::TIMEOUT)
            ->acceptJson()
            ->post(self::ENDPOINT, [
                'model' => $options['model'] ?? config('jdr.images.modele', 'gpt-image-1'),
                'prompt' => $prompt,
                'n' => 1,
                'size' => $options['size'] ?? config('jdr.images.taille', '1024x1024'),
                'quality' => $options['quality'] ?? config('jdr.images.qualite', 'low'),
            ]);

        if ($reponse->failed()) {
            // Une image ratee n'interrompt rien : la narration est deja
            // affichee et le tour est clos.
            Log::warning('Generation d\'image refusee', [
                'campagne' => $campagne->id,
                'statut' => $reponse->status(),
                'corps' => Str::limit($reponse->body(), 500),
            ]);

            return null;
        }

        return $this->stocker($campagne, $reponse->json('data.0') ?? []);
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function stocker(Campaign $campagne, array $donnees): ?string
    {
        $binaire = isset($donnees['b64_json'])
            ? base64_decode((string) $donnees['b64_json'], true)
            : (isset($donnees['url']) ? Http::timeout(self::TIMEOUT)->get((string) $donnees['url'])->body() : null);

        if (! is_string($binaire) || $binaire === '') {
            return null;
        }

        $chemin = sprintf(
            'images/%d/%s.png',
            $campagne->id,
            Str::uuid()->toString(),
        );

        Storage::disk(config('jdr.images.disque', 'public'))->put($chemin, $binaire);

        return $chemin;
    }

    private function cle(): ?string
    {
        $cle = config('services.openai.key');

        return is_string($cle) && $cle !== '' ? $cle : null;
    }
}
