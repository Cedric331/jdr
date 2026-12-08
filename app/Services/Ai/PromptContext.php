<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\AiModel;

/**
 * Le prompt assemble, pret a partir.
 *
 * Les blocs sont deja ordonnes du plus stable au plus changeant et portent
 * leurs points de cache. Le fournisseur ne doit ni les reordonner, ni en
 * deplacer un : tout l'interet du cache tient dans cet ordre.
 */
final readonly class PromptContext
{
    /**
     * @param  array<int, PromptBlock>  $blocs
     * @param  array<int, array<string, mixed>>  $outils
     * @param  array<string, int>  $tokensParBloc
     */
    public function __construct(
        public array $blocs,
        public array $outils,
        public AiModel $modele,
        public int $maxTokens,
        public string $cacheTtl,
        public string $promptVersion,
        public array $tokensParBloc = [],
        /**
         * Nom de l'outil qui tient lieu de SORTIE : l'IA le remplit pour
         * rendre sa decision, et le fournisseur s'arrete des qu'il arrive.
         * La narration cloture un tour ; la creation de fiche rend une
         * fiche. Le reste du chemin est le meme.
         */
        public string $sortie = 'cloturer_tour',
    ) {}

    /**
     * Le meme prompt, servi par un autre modele.
     *
     * C'est ce qui rend la bascule de CostGuard HONNETE : quand le garde
     * retrograde vers un modele moins cher, l'appel doit partir vers ce
     * modele-la. Sans cela, le modele cher repondait et `ai_calls`
     * facturait au tarif du pas cher, ce que le projet s'interdit.
     *
     * Les OUTILS suivent le modele quand l'appelant les redonne : le
     * schema de `cloturer_tour` n'est pas le meme pour un modele a cloture
     * allegee, et recopier ceux du modele d'origine servait a Haiku les
     * sections qu'on lui retire expres (audit du 8 decembre 2026).
     *
     * @param  array<int, array<string, mixed>>|null  $outils
     */
    public function avecModele(AiModel $modele, ?array $outils = null): self
    {
        if ($modele->is($this->modele)) {
            return $this;
        }

        return new self(
            blocs: $this->blocs,
            outils: $outils ?? $this->outils,
            modele: $modele,
            maxTokens: $this->maxTokens,
            cacheTtl: $this->cacheTtl,
            promptVersion: $this->promptVersion,
            tokensParBloc: $this->tokensParBloc,
            sortie: $this->sortie,
        );
    }

    /**
     * Blocs destines au champ `system` de l'API.
     *
     * @return array<int, PromptBlock>
     */
    public function blocsSysteme(): array
    {
        return array_values(array_filter(
            $this->blocs,
            fn (PromptBlock $bloc) => $bloc->role === 'system',
        ));
    }

    /**
     * Blocs destines au champ `messages` de l'API, dans l'ordre.
     *
     * @return array<int, PromptBlock>
     */
    public function blocsMessages(): array
    {
        return array_values(array_filter(
            $this->blocs,
            fn (PromptBlock $bloc) => $bloc->role !== 'system',
        ));
    }

    /**
     * @return array<int, PromptBlock>
     */
    public function blocsCachables(): array
    {
        return array_values(array_filter(
            $this->blocs,
            fn (PromptBlock $bloc) => $bloc->cachable,
        ));
    }

    public function totalTokensEstime(): int
    {
        return array_sum($this->tokensParBloc);
    }

    /**
     * Part du prompt qui pourra etre relue depuis le cache au prochain tour.
     *
     * Sert a verifier qu'on reste bien au-dessus des 60 % vises, avant meme
     * d'avoir les chiffres reels de l'API.
     */
    public function partCachableEstimee(): float
    {
        $total = $this->totalTokensEstime();

        if ($total === 0) {
            return 0.0;
        }

        // Tout ce qui precede le dernier point de cache est relisible.
        $dernier = null;
        foreach ($this->blocs as $index => $bloc) {
            if ($bloc->cachable) {
                $dernier = $index;
            }
        }

        if ($dernier === null) {
            return 0.0;
        }

        $cachable = 0;
        foreach (array_slice($this->blocs, 0, $dernier + 1) as $bloc) {
            $cachable += $this->tokensParBloc[$bloc->nom] ?? 0;
        }

        return $cachable / $total;
    }
}
