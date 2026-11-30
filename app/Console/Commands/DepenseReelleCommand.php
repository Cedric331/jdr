<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AiCall;
use App\Services\Ai\Anthropic\AnthropicCostReport;
use Illuminate\Console\Command;

use function Laravel\Prompts\table;

/**
 * Confronte notre estimation a la facture, depuis le terminal.
 *
 * Le tableau de bord montre la meme chose, mais on veut souvent verifier
 * juste apres une seance, sans ouvrir un navigateur.
 */
class DepenseReelleCommand extends Command
{
    protected $signature = 'jdr:depense';

    protected $description = 'Compare la depense estimee a celle facturee par Anthropic';

    public function handle(AnthropicCostReport $rapports): int
    {
        if (! $rapports->estConfigure()) {
            $this->warn('ANTHROPIC_ADMIN_KEY absente du .env.');
            $this->line('Sans elle, seule notre estimation est disponible :');
            $this->line('  estime ce mois : '.$this->dollars(AiCall::depenseMois()));

            return self::SUCCESS;
        }

        $rapport = $rapports->moisEnCours();

        if ($rapport === null) {
            $this->error('Anthropic n\'a pas repondu.');
            $this->line('Verifiez que la cle est bien une cle d\'ADMINISTRATION et');
            $this->line('que votre compte appartient a une organisation.');

            return self::FAILURE;
        }

        $estime = AiCall::depenseMois();

        $this->newLine();
        $this->line('  Facture ce mois  : '.$this->dollars($rapport->total));
        $this->line('  Notre estimation : '.$this->dollars($estime));
        $this->line('  Ecart            : '.$this->dollars($rapport->ecartAvec($estime)));

        if ($rapport->rafraichiesA !== null) {
            $this->line('  Donnees arretees au '.$rapport->rafraichiesA->format('d/m/Y H:i').' UTC');
        }

        if (! $rapport->assezFraiches()) {
            $this->newLine();
            $this->comment('  Donnees pas encore consolidees : un ecart est normal.');
        }

        if ($rapport->parModele !== []) {
            $this->newLine();
            table(
                ['Modele', 'Facture'],
                collect($rapport->parModele)
                    ->map(fn (float $montant, string $modele) => [
                        $modele,
                        $this->dollars($montant),
                    ])
                    ->values()
                    ->all(),
            );
        }

        return self::SUCCESS;
    }

    private function dollars(float $montant): string
    {
        return number_format($montant, abs($montant) < 1 ? 4 : 2, ',', ' ').' $';
    }
}
