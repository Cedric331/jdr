<?php

declare(strict_types=1);

namespace App\Services\Ai\Pricing;

use App\Models\AiPrice;
use Illuminate\Support\Carbon;

/**
 * Convertit des compteurs de tokens en dollars.
 *
 * AUCUN tarif n'est code ici : tout vient de la table `ai_prices`, datee,
 * pour qu'un appel passe reste chiffre au tarif de son jour meme apres un
 * changement de prix.
 */
class CostCalculator
{
    private const PAR_MILLION = 1_000_000;

    /**
     * Cout d'un appel, en dollars.
     *
     * Un modele sans tarif connu renvoie 0 : mieux vaut un cout manquant,
     * visible dans les totaux, qu'un cout invente.
     */
    public function cout(
        string $provider,
        string $modele,
        int $inputTokens = 0,
        int $cacheWriteTokens = 0,
        int $cacheReadTokens = 0,
        int $outputTokens = 0,
        string $cacheTtl = '5m',
        bool $batch = false,
        int $images = 0,
        ?Carbon $date = null,
    ): float {
        $prix = AiPrice::envigueur($provider, $modele, $date);

        if ($prix === null) {
            return 0.0;
        }

        $ecriture = $cacheTtl === '1h'
            ? (float) $prix->cache_write_1h_usd_per_mtok
            : (float) $prix->cache_write_5m_usd_per_mtok;

        $total =
            $inputTokens * (float) $prix->input_usd_per_mtok
            + $cacheWriteTokens * $ecriture
            + $cacheReadTokens * (float) $prix->cache_read_usd_per_mtok
            + $outputTokens * (float) $prix->output_usd_per_mtok;

        $total /= self::PAR_MILLION;

        $total += $images * (float) ($prix->image_usd_per_unit ?? 0);

        // L'API Batch applique une remise : elle ne se merite que si l'appel
        // est effectivement parti en lot.
        if ($batch) {
            $total *= (float) $prix->batch_multiplier;
        }

        return round($total, 6);
    }

    /**
     * Estimation AVANT l'appel.
     *
     * On ne sait pas encore ce qui sera relu depuis le cache : on suppose le
     * pire, c'est-a-dire que tout le prefixe cachable sera a REECRIRE. Un
     * plafond ne doit jamais etre franchi parce qu'on avait vu trop
     * optimiste.
     *
     * `allersRetours` compte les appels a l'API, pas les tours de table. Un
     * tour ou le MJ consulte une fiche puis lance deux des en vaut quatre,
     * et chacun RELIT tout le prefixe mis en cache. Ne compter que le
     * premier revenait a ignorer la plus grosse part de l'entree d'un tour
     * ordinaire.
     *
     * La sortie, elle, n'est comptee qu'une fois : les allers intermediaires
     * ne portent que des appels d'outils, quelques dizaines de tokens, et
     * multiplier `max_tokens` par quatre ferait refuser des tours
     * parfaitement normaux.
     */
    public function estimer(
        string $provider,
        string $modele,
        int $tokensEntree,
        int $tokensCachables,
        int $maxTokensSortie,
        string $cacheTtl = '5m',
        bool $batch = false,
        int $allersRetours = 1,
        ?Carbon $date = null,
    ): float {
        $nonCachables = max(0, $tokensEntree - $tokensCachables);
        $allers = max(1, $allersRetours);

        return $this->cout(
            provider: $provider,
            modele: $modele,
            inputTokens: $nonCachables * $allers,
            cacheWriteTokens: $tokensCachables,
            cacheReadTokens: $tokensCachables * ($allers - 1),
            outputTokens: $maxTokensSortie,
            cacheTtl: $cacheTtl,
            batch: $batch,
            date: $date,
        );
    }
}
