<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Resultat d'une generation d'illustration.
 *
 * Elle ne renvoyait qu'un chemin, et le cout etait devine ailleurs a partir
 * du registre : le modele inscrit dans `ai_calls` n'etait donc pas celui qui
 * avait servi, et le tarif cherche ne pouvait pas correspondre. Le chemin
 * seul ne suffit pas, il faut savoir QUI a repondu et ce qu'il a consomme.
 *
 * Les modeles d'image recents facturent en TOKENS, comme le reste : la
 * taille et la qualite ne sont plus un tarif a part, elles sont un nombre de
 * tokens de sortie. Quand le fournisseur les renvoie, l'image se chiffre
 * exactement, avec la meme grille que la narration.
 */
final readonly class ImageResult
{
    public function __construct(
        public string $chemin,
        public string $modele,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
    ) {}

    /**
     * Le fournisseur a-t-il renvoye des compteurs ?
     *
     * Sinon, il reste le prix a l'unite de la grille : c'est le cas des
     * modeles anciens, qui facturaient l'image et non les tokens.
     */
    public function compteEnTokens(): bool
    {
        return $this->inputTokens > 0 || $this->outputTokens > 0;
    }
}
