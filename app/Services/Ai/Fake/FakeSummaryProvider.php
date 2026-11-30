<?php

declare(strict_types=1);

namespace App\Services\Ai\Fake;

use App\Models\AiModel;
use App\Services\Ai\Contracts\SummaryProvider;
use App\Services\Ai\NarrationResult;

/**
 * Faux resumeur, pour les tests et l'absence de cle.
 */
class FakeSummaryProvider implements SummaryProvider
{
    /** @var array<int, string> */
    private array $reponses = [];

    /** @var array<int, array{consigne: string, matiere: string, modele: string, lot: bool}> */
    public array $appels = [];

    public function repondra(string $resume): self
    {
        $this->reponses[] = $resume;

        return $this;
    }

    public function resumer(
        string $consigne,
        string $matiere,
        AiModel $modele,
        int $maxTokens = 800,
        bool $enLot = false,
    ): NarrationResult {
        $this->appels[] = [
            'consigne' => $consigne,
            'matiere' => $matiere,
            'modele' => $modele->model_id,
            'lot' => $enLot,
        ];

        $texte = array_shift($this->reponses)
            ?? 'La compagnie a quitte Bree par la route de l Est.';

        return new NarrationResult(
            narration: $texte,
            inputTokens: 4000,
            outputTokens: 200,
            latenceMs: 800,
            // Comme pour la narration : un resume fabrique ici ne doit pas
            // se faire passer pour un resume du vrai modele.
            modele: FakeNarrationProvider::NOM,
            stopReason: 'end_turn',
        );
    }
}
