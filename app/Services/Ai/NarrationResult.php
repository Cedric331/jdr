<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * Resultat d'un appel de narration.
 *
 * Porte le texte diffuse aux joueurs, la sortie structuree de
 * `cloturer_tour`, et surtout les COMPTEURS renvoyes par l'API : ce sont eux
 * qui alimentent `ai_calls` et permettent de chiffrer le tour reellement,
 * plutot que de s'en tenir a l'estimation d'avant appel.
 */
final readonly class NarrationResult
{
    /**
     * @param  array<string, mixed>  $cloture  Contenu de `cloturer_tour`
     * @param  array<int, array<string, mixed>>  $appelsOutils  Outils de lecture utilises
     * @param  bool  $enLot  L'appel est-il REELLEMENT parti par l'API Batch
     */
    public function __construct(
        public string $narration,
        public array $cloture = [],
        public array $appelsOutils = [],
        public int $inputTokens = 0,
        public int $cacheWriteTokens = 0,
        public int $cacheReadTokens = 0,
        public int $outputTokens = 0,
        public int $latenceMs = 0,
        public ?string $modele = null,
        public ?string $stopReason = null,
        public bool $enLot = false,
        public int $recitSignes = 0,
        public int $reflexionSignes = 0,
        public int $outilsSignes = 0,
        // Nombre de requetes HTTP que ce tour a reellement coute : chaque
        // lecture d'outil en ajoute une, et chacune relit tout le prefixe.
        // Null quand le chemin ne sait pas compter (faux fournisseur,
        // appels anterieurs a la mesure) : zero se lirait comme un tour
        // gratuit.
        public ?int $allersRetours = null,
        // Le MJ a-t-il rendu `cloturer_tour` ? Null quand le chemin ne sait
        // pas le dire (resume, image) : un faux se lirait comme un tour muet.
        public ?bool $clotureRendue = null,
        // Le filet a-t-il du relancer pour l'obtenir ? S'il se met a tirer
        // souvent, c'est la discipline du modele qui se degrade, et c'est
        // une ligne de `jdr:diagnostic`, pas une devinette.
        public bool $clotureRelancee = false,
    ) {}

    /**
     * La part de la sortie qui arrive REELLEMENT a la table.
     *
     * Le reste, reflexion et formulaires d'outils, est paye au meme tarif
     * et attendu a la meme vitesse : c'est lui qu'il faut surveiller.
     */
    public function partDuRecit(): float
    {
        $total = $this->recitSignes + $this->reflexionSignes + $this->outilsSignes;

        return $total > 0 ? $this->recitSignes / $total : 0.0;
    }

    public function tokensEntree(): int
    {
        return $this->inputTokens + $this->cacheWriteTokens + $this->cacheReadTokens;
    }

    /**
     * Part de l'entree servie depuis le cache.
     *
     * Indicateur principal du projet : on vise plus de 60 %.
     */
    public function tauxCacheLecture(): float
    {
        $total = $this->tokensEntree();

        return $total > 0 ? $this->cacheReadTokens / $total : 0.0;
    }

    /**
     * La reponse a-t-elle ete coupee par max_tokens ?
     *
     * Si oui, `cloturer_tour` peut manquer : le tour doit etre traite comme
     * incomplet plutot que partiellement applique.
     */
    public function estTronquee(): bool
    {
        return $this->stopReason === 'max_tokens';
    }
}
