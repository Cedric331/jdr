<?php

declare(strict_types=1);

namespace App\Services\Ai\Anthropic;

use Anthropic\Client;
use App\Models\AiModel;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\NarrationResult;

/**
 * Resumes reels.
 *
 * Aucun point de cache : la matiere change a chaque fois, et le minimum
 * cacheable de Haiku est de toute facon hors d'atteinte pour un resume. On
 * ne paie donc pas une ecriture de cache qui ne serait jamais relue.
 */
class AnthropicSummaryProvider implements SummaryProvider
{
    public function __construct(
        private readonly Client $client,
    ) {}

    public function resumer(
        string $consigne,
        string $matiere,
        AiModel $modele,
        int $maxTokens = 800,
        bool $enLot = false,
    ): NarrationResult {
        $debut = microtime(true);

        $corps = [
            'model' => $modele->model_id,
            'maxTokens' => $maxTokens,
            'system' => $consigne,
            'messages' => [['role' => 'user', 'content' => $matiere]],
        ];

        // Meme discipline que pour la narration : la reflexion s'eteint
        // explicitement, et aucun parametre d'echantillonnage n'est envoye.
        if ($modele->supporte_reflexion || $modele->reflexion_active_par_defaut) {
            $corps['thinking'] = ['type' => 'disabled'];
        }

        $reponse = $this->client->messages->create(...$corps);

        $texte = '';
        foreach ($reponse->content ?? [] as $bloc) {
            if (($bloc->type ?? null) === 'text') {
                $texte .= $bloc->text;
            }
        }

        $usage = $reponse->usage ?? null;

        return new NarrationResult(
            narration: trim($texte),
            inputTokens: (int) ($usage->inputTokens ?? 0),
            cacheWriteTokens: (int) ($usage->cacheCreationInputTokens ?? 0),
            cacheReadTokens: (int) ($usage->cacheReadInputTokens ?? 0),
            outputTokens: (int) ($usage->outputTokens ?? 0),
            latenceMs: (int) round((microtime(true) - $debut) * 1000),
            modele: $reponse->model ?? $modele->model_id,
            stopReason: $reponse->stopReason ?? null,
        );
    }
}
