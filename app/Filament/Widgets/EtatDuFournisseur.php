<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Models\AiCall;
use App\Services\Ai\Contracts\NarrationProvider;
use App\Services\Ai\Fake\FakeNarrationProvider;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Qui répond, réellement.
 *
 * Le piège que ce panneau existe pour éviter : on renseigne la clé dans le
 * `.env` sans redémarrer les conteneurs. Le worker garde en mémoire la
 * configuration lue à son démarrage, continue de servir des réponses toutes
 * faites, et rien ne le signale. On joue une séance entière en croyant
 * parler au MJ.
 *
 * Deux informations distinctes, parce qu'elles peuvent diverger : ce que
 * voit le processus web, et ce qui a réellement répondu aux derniers
 * appels — c'est-à-dire ce que fait le worker.
 */
class EtatDuFournisseur extends BaseWidget
{
    protected static ?int $sort = -1;

    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $cle = config('services.anthropic.key');
        $cleRenseignee = is_string($cle) && $cle !== '';

        // Resolu dans une variable typee par l'INTERFACE : c'est bien la
        // liaison effective du processus qu'on interroge, pas une classe
        // connue a l'avance.
        /** @var NarrationProvider $fournisseur */
        $fournisseur = app(NarrationProvider::class);

        $faux = $fournisseur::class === FakeNarrationProvider::class;

        $stats = [
            Stat::make('Clé Anthropic', $cleRenseignee ? 'Renseignée' : 'Absente')
                ->description($cleRenseignee
                    ? 'Lue depuis le .env, jamais stockée en base.'
                    : 'Le MJ répond avec le faux fournisseur : rien n\'est facturé.')
                ->descriptionIcon($cleRenseignee ? 'heroicon-m-key' : 'heroicon-m-exclamation-triangle')
                ->color($cleRenseignee ? 'success' : 'gray'),
        ];

        // Divergence entre la clé et ce que sert le processus : la clé a été
        // ajoutée après le démarrage.
        if ($cleRenseignee && $faux) {
            $stats[] = Stat::make('Processus web', 'Faux fournisseur')
                ->description('Redémarrez la stack : `make up`.')
                ->descriptionIcon('heroicon-m-arrow-path')
                ->color('danger');
        }

        $stats[] = $this->statDerniersAppels();

        return $stats;
    }

    /**
     * Ce qui a répondu aux derniers appels — autrement dit, ce que fait le
     * worker, qui est un autre processus que celui-ci.
     */
    private function statDerniersAppels(): Stat
    {
        $recents = AiCall::query()
            ->facture()
            ->latest('id')
            ->limit(20)
            ->pluck('served_model');

        if ($recents->isEmpty()) {
            return Stat::make('Derniers appels', '—')
                ->description('Aucun appel abouti pour l\'instant.')
                ->color('gray');
        }

        $faux = $recents->filter(fn (?string $m) => $m === FakeNarrationProvider::NOM)->count();

        if ($faux === 0) {
            return Stat::make('Derniers appels', 'Modèle réel')
                ->description((string) ($recents->first() ?: '—'))
                ->descriptionIcon('heroicon-m-check-circle')
                ->color('success');
        }

        return Stat::make('Derniers appels', "{$faux} sur {$recents->count()} en faux")
            ->description('Le worker tourne sans clé. Relancez-le : `make up`.')
            ->descriptionIcon('heroicon-m-exclamation-triangle')
            ->color('danger');
    }
}
