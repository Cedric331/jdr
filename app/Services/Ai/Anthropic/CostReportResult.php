<?php

declare(strict_types=1);

namespace App\Services\Ai\Anthropic;

use Illuminate\Support\Carbon;

/**
 * Ce qu'Anthropic dit avoir facture sur une periode.
 */
final readonly class CostReportResult
{
    /**
     * @param  float  $total  En dollars, deja converti depuis les centimes
     * @param  array<string, float>  $parModele
     * @param  Carbon|null  $rafraichiesA  Au-dela, les donnees manquent
     */
    public function __construct(
        public float $total,
        public array $parModele = [],
        public ?Carbon $rafraichiesA = null,
    ) {}

    /**
     * Ecart avec notre propre estimation, en dollars.
     *
     * Positif : nous sous-evaluons, ce qui est le cas genant, un plafond
     * pourrait etre franchi sans qu'on le voie venir.
     */
    public function ecartAvec(float $estimation): float
    {
        return round($this->total - $estimation, 6);
    }

    /**
     * Le meme ecart en pourcentage de la facture reelle.
     */
    public function ecartRelatif(float $estimation): ?float
    {
        if ($this->total <= 0.0) {
            return null;
        }

        return ($this->total - $estimation) / $this->total;
    }

    /**
     * Les donnees sont-elles assez fraiches pour qu'une comparaison ait un
     * sens ?
     *
     * En dessous, l'ecart constate vient surtout du delai de consolidation,
     * pas d'une erreur de tarif.
     */
    public function assezFraiches(?Carbon $maintenant = null): bool
    {
        if ($this->rafraichiesA === null) {
            return false;
        }

        return $this->rafraichiesA->greaterThan(
            ($maintenant ?? Carbon::now())->copy()->subHours(24),
        );
    }
}
