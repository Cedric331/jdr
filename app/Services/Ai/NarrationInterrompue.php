<?php

declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;
use Throwable;

/**
 * Une narration interrompue en pleine boucle d'outils.
 *
 * Les allers-retours deja servis ont ete FACTURES par le fournisseur, meme
 * si la narration n'a jamais abouti. Sans ces compteurs, l'appel restait
 * enregistre a zero : les plafonds de CostGuard sous-comptaient la depense
 * reelle, exactement ce que `ai_calls` existe pour empecher.
 */
class NarrationInterrompue extends RuntimeException
{
    public function __construct(
        Throwable $cause,
        public readonly int $inputTokens,
        public readonly int $cacheWriteTokens,
        public readonly int $cacheReadTokens,
        public readonly int $outputTokens,
        public readonly ?string $modeleServi = null,
    ) {
        parent::__construct($cause->getMessage(), (int) $cause->getCode(), $cause);
    }

    public function aConsomme(): bool
    {
        return $this->inputTokens > 0
            || $this->cacheWriteTokens > 0
            || $this->cacheReadTokens > 0
            || $this->outputTokens > 0;
    }
}
