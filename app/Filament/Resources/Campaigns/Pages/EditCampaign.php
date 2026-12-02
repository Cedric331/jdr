<?php

declare(strict_types=1);

namespace App\Filament\Resources\Campaigns\Pages;

use App\Enums\CampaignStatus;
use App\Filament\Resources\Campaigns\CampaignResource;
use App\Jobs\CompacterMemoireJob;
use App\Jobs\RecapSeanceJob;
use App\Jobs\ResoudreTourJob;
use App\Models\Campaign;
use App\Services\Gm\MemoryCompactor;
use App\Services\Jeu\CampaignService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

/**
 * Les reglages d'une partie, et les gestes de l'hote.
 *
 * Trois de ces actions declenchent un appel FACTURE : forcer la resolution,
 * relancer le compactage, redemander le recapitulatif. Elles demandent donc
 * toutes confirmation, et disent ce qu'elles vont faire, l'administration
 * est le seul endroit d'ou on peut depenser sans passer par le jeu.
 */
class EditCampaign extends EditRecord
{
    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->forcerLaResolution(),
            $this->mettreEnPause(),
            $this->reprendre(),
            $this->relancerLeCompactage(),
            DeleteAction::make(),
        ];
    }

    /**
     * Resoudre le tour sans attendre les joueurs manquants.
     *
     * Le cas courant : quelqu'un est parti et le minuteur est a zero.
     */
    private function forcerLaResolution(): Action
    {
        return Action::make('forcerResolution')
            ->label('Forcer la résolution du tour')
            ->icon('heroicon-m-forward')
            ->color('warning')
            ->requiresConfirmation()
            ->modalDescription(
                'Le tour sera résolu avec les actions déjà écrites. Les joueurs qui '
                .'n\'ont rien dit n\'agissent pas ce tour-ci. Cet appel est facturé.'
            )
            ->visible(fn (Campaign $record) => $record->status === CampaignStatus::EnCours)
            ->action(function (Campaign $record): void {
                $tour = $record->tourCourant();

                if ($tour === null) {
                    Notification::make()
                        ->title('Aucun tour ouvert à résoudre.')
                        ->warning()
                        ->send();

                    return;
                }

                // Le geste leve aussi la suspension posee par un refus de
                // budget : l'administrateur vient probablement d'ajuster
                // les reglages.
                if ($tour->budget_refused_at !== null) {
                    $tour->forceFill(['budget_refused_at' => null])->save();
                }

                ResoudreTourJob::dispatch($tour->id);

                Notification::make()
                    ->title("Résolution du tour {$tour->number} lancée.")
                    ->success()
                    ->send();
            });
    }

    /**
     * Fin de seance.
     *
     * Le recapitulatif part en LOT : personne ne l'attend, et le lot coute
     * moitie prix.
     */
    private function mettreEnPause(): Action
    {
        return Action::make('pause')
            ->label('Mettre en pause')
            ->icon('heroicon-m-pause')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(
                'Les joueurs ne pourront plus écrire. Le récapitulatif de séance sera '
                .'préparé en lot, à moitié prix, et sera prêt à la reprise.'
            )
            ->visible(fn (Campaign $record) => $record->status === CampaignStatus::EnCours)
            ->action(function (Campaign $record): void {
                $record->update(['status' => CampaignStatus::EnPause]);

                RecapSeanceJob::dispatch($record->id);

                Notification::make()->title('Partie mise en pause.')->success()->send();
            });
    }

    /**
     * Reprise : le plafond de seance repart a zero.
     *
     * Sans cela, une partie reprise le lendemain aurait deja consomme le
     * sien et refuserait son premier tour.
     */
    private function reprendre(): Action
    {
        return Action::make('reprendre')
            ->label('Reprendre la partie')
            ->icon('heroicon-m-play')
            ->color('success')
            ->visible(fn (Campaign $record) => $record->status === CampaignStatus::EnPause)
            ->action(function (Campaign $record): void {
                app(CampaignService::class)->reprendre($record);

                Notification::make()
                    ->title('Partie reprise. Le plafond de séance repart à zéro.')
                    ->success()
                    ->send();
            });
    }

    /**
     * Compacter maintenant, sans attendre le seuil.
     *
     * Utile avant une longue séance : on part d'un bloc de tours récents
     * vide plutôt que de payer son poids pendant les premiers tours.
     */
    private function relancerLeCompactage(): Action
    {
        return Action::make('compacter')
            ->label('Relancer le compactage')
            ->icon('heroicon-m-archive-box-arrow-down')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(fn (Campaign $record) => sprintf(
                'Les tours résolus seront absorbés dans le résumé de scène. '
                .'Bloc en attente : %s tokens. Cet appel est facturé, au modèle des résumés.',
                number_format(app(MemoryCompactor::class)->tokensEnAttente($record), 0, ',', ' '),
            ))
            ->action(function (Campaign $record): void {
                if (app(MemoryCompactor::class)->tokensEnAttente($record) === 0) {
                    // Rien a absorber : annoncer un appel facture puis ne
                    // rien faire laisserait croire que le compactage a eu
                    // lieu.
                    Notification::make()
                        ->title('Rien à compacter : aucun tour en attente.')
                        ->warning()
                        ->send();

                    return;
                }

                CompacterMemoireJob::dispatch($record->id, sansSeuil: true);

                Notification::make()->title('Compactage lancé.')->success()->send();
            });
    }

    /**
     * Les reglages absents du formulaire gardent leur valeur.
     *
     * Sans cette fusion, enregistrer la partie remettrait a zero tout
     * reglage qui n'a pas de champ, et `settings` pilote le cout d'un tour.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var Campaign $partie */
        $partie = $this->getRecord();

        $data['settings'] = [
            ...Campaign::REGLAGES_PAR_DEFAUT,
            ...($partie->settings ?? []),
            ...array_intersect_key(
                $data['settings'] ?? [],
                Campaign::REGLAGES_PAR_DEFAUT,
            ),
        ];

        return $data;
    }
}
