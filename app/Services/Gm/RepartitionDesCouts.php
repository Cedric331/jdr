<?php

declare(strict_types=1);

namespace App\Services\Gm;

use App\Models\AiCall;
use App\Models\Campaign;
use App\Models\CostAllocation;

/**
 * Repartit le cout reel d'un appel entre ceux qui le doivent.
 *
 * DEUX MODES, et c'est un reglage de la partie ('paiement') :
 *
 * - 'hote' : l'hote assume tout. C'est le defaut, et c'est le comportement
 *   qu'avait le projet avant ce registre, rendu explicite.
 * - 'partage' : la table divise a parts egales entre les joueurs ACTIFS.
 *
 * POURQUOI UN REGISTRE ET PAS UNE ROTATION DE CLES. L'idee d'interroger
 * l'API de chaque joueur a tour de role a ete chiffree et ecartee : le
 * cache d'Anthropic est par cle API, et 78 % de l'entree d'un tour en
 * vient (mesure production, 3,05 M tokens). Quatre cles, c'est quatre
 * copies du prefixe a entretenir au tarif d'ecriture (le double du tarif
 * d'entree en TTL 1 h), et un tour qui ECHOUE quand la cle du joueur dont
 * c'est le tour n'a plus de credit : la table bloquee par le portefeuille
 * d'un seul, en pleine scene. Une seule cle appelle, le registre repartit,
 * et la boutique de credits soldera les parts.
 *
 * LES PARTS TOMBENT JUSTE, et c'est teste : la division fait des restes
 * (0,10 $ en trois ne fait pas trois tiers exacts a six decimales), et le
 * reste va a l'hote. Sur-arrondir chaque part ferait payer a la table
 * plus que la facture, ce qui est exactement ce qu'un registre de couts
 * existe pour empecher.
 */
class RepartitionDesCouts
{
    private const PRECISION = 6;

    /**
     * Ecrit les parts d'un appel facture. Idempotent : un appel deja
     * reparti ne l'est pas deux fois, un re-solde (echec puis succes)
     * remplace ses parts au lieu de les additionner.
     */
    public function repartir(AiCall $appel): void
    {
        $partie = $appel->campaign;
        $cout = (float) $appel->cost_usd;

        // Un appel hors partie (creation de fiche d'amorcage, outillage)
        // n'a pas de table a qui l'imputer : il reste a la plateforme.
        if ($partie === null || $cout <= 0.0) {
            return;
        }

        CostAllocation::query()->where('ai_call_id', $appel->id)->delete();

        foreach ($this->parts($partie, $cout) as $userId => $part) {
            CostAllocation::create([
                'ai_call_id' => $appel->id,
                'campaign_id' => $partie->id,
                'user_id' => $userId,
                'amount_usd' => number_format($part, self::PRECISION, '.', ''),
                'mode' => $this->mode($partie),
            ]);
        }
    }

    /**
     * Les parts, par joueur. La somme vaut EXACTEMENT le cout.
     *
     * @return array<int, float>
     */
    public function parts(Campaign $partie, float $cout): array
    {
        $hote = (int) $partie->owner_id;

        if ($this->mode($partie) !== 'partage') {
            return [$hote => $cout];
        }

        // Les joueurs actifs. Un joueur parti ne doit plus rien sur les
        // tours joues apres son depart ; l'hote, lui, doit toujours etre
        // la : c'est sa table, et c'est lui qui ramasse le reste.
        $ids = $partie->members()
            ->wherePivot('active', true)
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! in_array($hote, $ids, true)) {
            $ids[] = $hote;
        }

        $part = floor($cout / count($ids) * 10 ** self::PRECISION) / 10 ** self::PRECISION;

        $parts = array_fill_keys($ids, $part);

        // Le reste de la division va a l'hote : sur-arrondir chaque part
        // ferait payer a la table plus que la facture.
        $parts[$hote] = round(
            $cout - $part * (count($ids) - 1),
            self::PRECISION,
        );

        return $parts;
    }

    private function mode(Campaign $partie): string
    {
        return (string) $partie->reglage('paiement', 'hote');
    }
}
