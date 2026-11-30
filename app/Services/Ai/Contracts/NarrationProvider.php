<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Services\Ai\NarrationResult;
use App\Services\Ai\PromptBlock;

/**
 * Acces a un modele de narration.
 *
 * Le moteur MJ ne connait que cette interface : changer de modele ou de
 * fournisseur ne doit toucher ni la logique de jeu, ni les tests. En test,
 * c'est FakeNarrationProvider qui est lie — AUCUN test n'appelle la vraie
 * API.
 *
 * L'implementation Anthropic arrive en phase 2.
 */
interface NarrationProvider
{
    /**
     * Resout un tour en UN SEUL appel.
     *
     * Les blocs arrivent deja ordonnes du plus stable au plus changeant,
     * avec leurs points de cache poses : l'implementation ne doit ni les
     * reordonner, ni en deplacer un.
     *
     * @param  array<int, PromptBlock>  $blocs
     * @param  array<int, array<string, mixed>>  $outils
     * @param  callable(string): void|null  $surMorceau  Diffusion au fil de
     *                                                   l'ecriture, pour afficher la narration en direct.
     */
    public function narrer(
        array $blocs,
        array $outils,
        string $modele,
        int $maxTokens,
        ?callable $surMorceau = null,
    ): NarrationResult;
}
