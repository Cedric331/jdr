<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Services\Ai\NarrationResult;
use App\Services\Ai\PromptContext;

/**
 * Acces a un modele de narration.
 *
 * Le moteur MJ ne connait que cette interface : changer de modele ou de
 * fournisseur ne touche ni la logique de jeu, ni les tests. En test, c'est
 * FakeNarrationProvider qui est lie — AUCUN test n'appelle la vraie API.
 */
interface NarrationProvider
{
    /**
     * Resout un tour en UN SEUL appel logique.
     *
     * Les outils de lecture peuvent provoquer des allers-retours avec l'API,
     * mais le prompt est relu depuis le cache : ces allers-retours sont bon
     * marche, et le tour ne compte toujours qu'un appel au sens du budget.
     *
     * @param  callable(string): void|null  $surMorceau  Diffusion au fil de
     *                                                   l'ecriture, pour afficher la narration en direct.
     * @param  callable(string, array<string, mixed>): array<string, mixed>|null  $executerOutil
     *                                                                                            Execute un outil de lecture cote serveur et rend son resultat.
     */
    public function narrer(
        PromptContext $contexte,
        ?callable $surMorceau = null,
        ?callable $executerOutil = null,
    ): NarrationResult;
}
