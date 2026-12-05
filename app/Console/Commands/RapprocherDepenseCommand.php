<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AiCall;
use App\Services\Ai\Anthropic\AnthropicCostReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Rapprochement QUOTIDIEN entre notre estimation et la facture Anthropic.
 *
 * `jdr:depense` fait la meme comparaison a la main ; ici elle est
 * planifiee, et elle ALERTE au-dela d'un ecart configurable. C'est le
 * garde-fou contre un tarif mal recopie dans `ai_prices`, qui fausserait
 * toute la rentabilite en silence : c'est exactement arrive avec Sonnet 5.
 *
 * Demande `ANTHROPIC_ADMIN_KEY`, une cle d'ADMINISTRATION distincte de la
 * cle de jeu, creee dans la console Anthropic (Settings, onglet Admin
 * keys ; il faut appartenir a une organisation). Sans elle, la commande le
 * dit et sort sans erreur : le rapprochement est un plus, pas un prealable.
 *
 * La voix OpenAI n'est PAS couverte : cette API ne parle que d'Anthropic.
 * Son cout reste une estimation en base, a confronter a la facture OpenAI
 * a la main.
 */
class RapprocherDepenseCommand extends Command
{
    protected $signature = 'jdr:rapprocher-depense';

    protected $description = 'Confronte la depense estimee a la facture Anthropic et alerte au-dela du seuil';

    public function handle(AnthropicCostReport $rapports): int
    {
        if (! $rapports->estConfigure()) {
            $this->warn('ANTHROPIC_ADMIN_KEY absente : rapprochement impossible, estimation seule.');

            return self::SUCCESS;
        }

        $rapport = $rapports->moisEnCours();

        if ($rapport === null) {
            // Une panne de l'API d'administration ne doit pas crier chaque
            // nuit, mais elle doit se voir : au journal, en avertissement.
            Log::warning('Rapprochement de depense : Anthropic n\'a pas repondu.');
            $this->error('Anthropic n\'a pas repondu.');

            return self::FAILURE;
        }

        // L'estimation comparee exclut la voix : la facture d'en face est
        // celle d'Anthropic, et la voix est chez OpenAI.
        $estime = AiCall::query()
            ->where('provider', 'anthropic')
            ->whereBetween('created_at', [now()->startOfMonth(), now()])
            ->sum('cost_usd');

        $ecart = $rapport->ecartAvec((float) $estime);
        $relatif = $rapport->ecartRelatif((float) $estime);
        $seuil = (float) config('jdr.budget.ecart_alerte_pourcent', 10) / 100;

        $this->line(sprintf(
            'Facture %s / estime %s / ecart %s (%s)',
            number_format($rapport->total, 2),
            number_format((float) $estime, 2),
            number_format($ecart, 2),
            $relatif === null ? 'n/a' : number_format(100 * $relatif, 1).' %',
        ));

        if (! $rapport->assezFraiches()) {
            $this->comment('Donnees pas encore consolidees : ecart non significatif.');

            return self::SUCCESS;
        }

        if ($relatif !== null && abs($relatif) > $seuil) {
            // Positif : nous sous-evaluons, un plafond pourrait etre franchi
            // sans qu'on le voie venir. C'est le cas genant, et il merite
            // une erreur, pas un avertissement.
            Log::error('Rapprochement de depense : ecart au-dela du seuil', [
                'facture_usd' => $rapport->total,
                'estime_usd' => (float) $estime,
                'ecart_usd' => $ecart,
                'ecart_relatif' => $relatif,
                'seuil' => $seuil,
            ]);

            $this->error('Ecart au-dela du seuil : verifier les tarifs d\'ai_prices.');
        }

        return self::SUCCESS;
    }
}
