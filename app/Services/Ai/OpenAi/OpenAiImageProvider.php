<?php

declare(strict_types=1);

namespace App\Services\Ai\OpenAi;

use App\Enums\AiUsage;
use App\Models\AiModel;
use App\Models\Campaign;
use App\Services\Ai\Contracts\ImageProvider;
use App\Services\Ai\ImageResult;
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
 * Reglages volontairement modestes par defaut, taille et qualite basses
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

    public function generer(Campaign $campagne, string $prompt, array $options = []): ?ImageResult
    {
        if (! $this->estActif($campagne)) {
            return null;
        }

        $modele = $this->modele($options);

        $charge = array_filter([
            'model' => $modele,
            'prompt' => $prompt,
            'n' => 1,
            'size' => $options['size'] ?? config('jdr.images.taille', '1024x1024'),
            'quality' => $this->qualite(
                $modele,
                (string) ($options['quality'] ?? config('jdr.images.qualite', 'low')),
            ),
        ], static fn (mixed $v): bool => $v !== null);

        $reponse = Http::withToken((string) $this->cle())
            ->timeout(self::TIMEOUT)
            ->acceptJson()
            ->post(self::ENDPOINT, $charge);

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

        $chemin = $this->stocker($campagne, $reponse->json('data.0') ?? []);

        if ($chemin === null) {
            return null;
        }

        // Les modeles d'image recents facturent en tokens et renvoient leurs
        // compteurs, exactement comme la narration. On les reprend tels
        // quels : deviner un prix a l'unite par taille et par qualite
        // reviendrait a coder un tarif, ce que le projet s'interdit.
        return new ImageResult(
            chemin: $chemin,
            modele: $modele,
            inputTokens: (int) ($reponse->json('usage.input_tokens') ?? 0),
            outputTokens: (int) ($reponse->json('usage.output_tokens') ?? 0),
        );
    }

    /**
     * Le modele qui sert, et dans cet ordre.
     *
     * Le registre `ai_models` passe AVANT le `.env` : changer de modele
     * d'image est un geste d'administration, comme pour la narration. Le
     * `.env` reste l'amorcage, et le seul recours tant qu'aucune ligne
     * active ne porte cet usage.
     *
     * @param  array<string, mixed>  $options
     */
    public function modele(array $options = []): string
    {
        if (isset($options['model'])) {
            return (string) $options['model'];
        }

        $registre = AiModel::defautPour(AiUsage::Image);

        if ($registre !== null && $registre->provider === 'openai') {
            return $registre->model_id;
        }

        return (string) config('jdr.images.modele', 'gpt-image-2');
    }

    /**
     * Le mot pour « qualite » change d'un modele a l'autre.
     *
     * `gpt-image-1` veut low, medium, high ou auto ; les `dall-e-3`
     * veulent standard ou hd ; `dall-e-2` n'en veut aucun et refuse la
     * requete si on lui en envoie un. Changer de modele dans le `.env`
     * suffisait donc a tomber sur une 400 au mot suivant, alors qu'on
     * venait d'en corriger une.
     *
     * Le reglage reste celui de la configuration : il est traduit, pas
     * ignore, et une illustration demandee basse le reste.
     */
    private function qualite(string $modele, string $voulue): ?string
    {
        if (str_starts_with($modele, 'dall-e-2')) {
            return null;
        }

        if (! str_starts_with($modele, 'dall-e-')) {
            return $voulue;
        }

        return in_array($voulue, ['high', 'hd', 'auto'], true) ? 'hd' : 'standard';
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
