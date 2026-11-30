<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Models\AiCall;
use App\Services\Ai\Anthropic\AnthropicCostReport;
use App\Services\Ai\Anthropic\CostReportResult;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Notre estimation, confrontée au chiffre d'Anthropic.
 *
 * Tout le reste du tableau de bord lit `ai_prices`, notre grille à nous.
 * C'est une estimation : un tarif mal recopié, ou qui bouge, et l'écran
 * ment sans que rien ne le signale. Ce panneau existe pour que ce mensonge
 * se voie.
 *
 * L'écart dans le sens « nous sous-évaluons » est le seul vraiment gênant :
 * c'est celui qui laisserait franchir un plafond sans prévenir.
 */
class DepenseReelle extends BaseWidget
{
    protected static ?int $sort = 0;

    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $service = app(AnthropicCostReport::class);

        if (! $service->estConfigure()) {
            return [
                Stat::make('Dépense réelle', 'Non reliée')
                    ->description(
                        'Renseignez ANTHROPIC_ADMIN_KEY pour confronter notre '
                        .'estimation à la facture.'
                    )
                    ->descriptionIcon('heroicon-m-link-slash')
                    ->color('gray'),
            ];
        }

        $rapport = $service->moisEnCours();

        if ($rapport === null) {
            return [
                Stat::make('Dépense réelle', 'Indisponible')
                    ->description(
                        'Anthropic n\'a pas répondu. Clé d\'administration valide '
                        .'et organisation créée ?'
                    )
                    ->descriptionIcon('heroicon-m-exclamation-triangle')
                    ->color('warning'),
            ];
        }

        $estime = AiCall::depenseMois();
        $ecart = $rapport->ecartAvec($estime);
        $relatif = $rapport->ecartRelatif($estime);

        return [
            Stat::make('Facturé ce mois', $this->dollars($rapport->total))
                ->description($this->fraicheur($rapport))
                ->descriptionIcon('heroicon-m-building-library')
                ->color('success'),

            Stat::make('Notre estimation', $this->dollars($estime))
                ->description('Calculée depuis la table des tarifs')
                ->color('gray'),

            $this->statEcart($ecart, $relatif, $rapport->assezFraiches()),
        ];
    }

    private function statEcart(float $ecart, ?float $relatif, bool $fraiches): Stat
    {
        $signe = $ecart >= 0 ? '+' : '';
        $libelle = $signe.$this->dollars($ecart);

        if (! $fraiches) {
            return Stat::make('Écart', $libelle)
                ->description(
                    'Données pas encore consolidées : un écart est normal à ce stade.'
                )
                ->color('gray');
        }

        // Au-dessous de dix pour cent, l'écart vient surtout des arrondis et
        // des appels de la journée en cours.
        $important = $relatif !== null && abs($relatif) > 0.1;

        return Stat::make('Écart', $libelle)
            ->description(match (true) {
                ! $important => 'Nos tarifs sont justes.',
                $ecart > 0 => 'Nous SOUS-évaluons : vérifiez ai_prices, un plafond '
                    .'pourrait être franchi sans prévenir.',
                default => 'Nous surévaluons : les plafonds refusent trop tôt.',
            })
            ->descriptionIcon($important ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
            ->color(match (true) {
                ! $important => 'success',
                $ecart > 0 => 'danger',
                default => 'warning',
            });
    }

    private function fraicheur(CostReportResult $rapport): string
    {
        if ($rapport->rafraichiesA === null) {
            return 'Aucune donnée pour ce mois.';
        }

        return 'Données arrêtées au '.$rapport->rafraichiesA->timezone(
            config('app.timezone'),
        )->format('d/m à H:i');
    }

    private function dollars(float $montant): string
    {
        return number_format($montant, abs($montant) < 1 ? 4 : 2, ',', ' ').' $';
    }
}
