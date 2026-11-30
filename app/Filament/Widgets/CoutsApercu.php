<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\AiCallStatus;
use App\Enums\CampaignStatus;
use App\Models\AiCall;
use App\Models\Campaign;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Le cout, en un coup d'oeil.
 *
 * Deux chiffres comptent vraiment ici : la part du mois deja consommee, et
 * le taux de lecture du cache. Le premier dit si la partie peut continuer,
 * le second si le prompt est bien range.
 */
class CoutsApercu extends BaseWidget
{
    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $plafond = (float) config('jdr.budget.mensuel_usd', 10);
        $mois = AiCall::depenseMois();
        $jour = (float) AiCall::query()
            ->facture()
            ->whereDate('created_at', today())
            ->sum('cost_usd');

        $part = $plafond > 0 ? $mois / $plafond : 0.0;

        return [
            Stat::make('Dépense du mois', $this->euros($mois))
                ->description(sprintf(
                    '%s %% du plafond de %s',
                    number_format($part * 100, 0, ',', ' '),
                    $this->euros($plafond),
                ))
                ->descriptionIcon($part >= 0.8 ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-banknotes')
                ->color($this->couleurBudget($part)),

            Stat::make('Dépense du jour', $this->euros($jour))
                ->description($this->nombreAppels().' appel(s) aboutis')
                ->color('gray'),

            $this->statCache(),

            $this->statParTour(),

            Stat::make('Parties en cours', (string) Campaign::query()
                ->where('status', CampaignStatus::EnCours)
                ->count())
                ->description($this->appelsRefuses().' appel(s) refusés par les plafonds')
                ->color(AiCall::query()->where('status', AiCallStatus::Refuse)->exists() ? 'warning' : 'gray'),
        ];
    }

    /**
     * L'indicateur principal du projet : on vise plus de 60 % de l'entree
     * relue depuis le cache.
     */
    private function statCache(): Stat
    {
        $agregats = AiCall::query()
            ->facture()
            ->selectRaw('SUM(cache_read_tokens) AS lus, SUM(input_tokens + cache_write_tokens + cache_read_tokens) AS total')
            ->first();

        $total = (int) ($agregats->total ?? 0);
        $taux = $total > 0 ? ((int) $agregats->lus) / $total : 0.0;

        return Stat::make('Lecture depuis le cache', number_format($taux * 100, 1, ',', ' ').' %')
            ->description($taux >= 0.6 ? 'Au-dessus de la cible de 60 %' : 'Sous la cible de 60 %')
            ->descriptionIcon($taux >= 0.6 ? 'heroicon-m-arrow-trending-up' : 'heroicon-m-arrow-trending-down')
            ->color($taux >= 0.6 ? 'success' : 'warning');
    }

    private function statParTour(): Stat
    {
        $narrations = AiCall::query()
            ->facture()
            ->where('purpose', 'narration');

        $tours = (clone $narrations)->count();

        if ($tours === 0) {
            return Stat::make('Coût par tour', '—')
                ->description('Aucun tour résolu')
                ->color('gray');
        }

        $cout = (float) (clone $narrations)->sum('cost_usd') / $tours;
        $tokens = (int) ((clone $narrations)
            ->selectRaw('AVG(input_tokens + cache_write_tokens + cache_read_tokens) AS moyenne')
            ->value('moyenne') ?? 0);

        return Stat::make('Coût par tour', $this->euros($cout))
            ->description(number_format($tokens, 0, ',', ' ').' tokens d\'entrée en moyenne')
            ->color($cout <= 0.03 ? 'success' : 'warning');
    }

    private function nombreAppels(): int
    {
        return AiCall::query()
            ->facture()
            ->whereDate('created_at', today())
            ->count();
    }

    private function appelsRefuses(): int
    {
        return AiCall::query()
            ->where('status', AiCallStatus::Refuse)
            ->whereDate('created_at', today())
            ->count();
    }

    private function couleurBudget(float $part): string
    {
        return match (true) {
            $part >= 1.0 => 'danger',
            $part >= 0.8 => 'warning',
            default => 'success',
        };
    }

    /**
     * Les tarifs sont en dollars : on les affiche tels quels pour qu'ils
     * correspondent exactement a la facture du fournisseur.
     */
    private function euros(float $montant): string
    {
        return number_format($montant, $montant < 1 ? 4 : 2, ',', ' ').' $';
    }
}
