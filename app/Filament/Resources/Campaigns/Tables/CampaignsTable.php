<?php

declare(strict_types=1);

namespace App\Filament\Resources\Campaigns\Tables;

use App\Enums\CampaignStatus;
use App\Models\AiCall;
use App\Models\Campaign;
use App\Models\DiceRoll;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CampaignsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_played_at', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->label('Titre')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('owner.name')
                    ->label('Hôte')
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (CampaignStatus $state) => $state->libelle())
                    ->color(fn (CampaignStatus $state) => match ($state) {
                        CampaignStatus::EnCours => 'success',
                        CampaignStatus::Brouillon => 'gray',
                        CampaignStatus::EnPause => 'warning',
                        CampaignStatus::Terminee => 'danger',
                    }),
                TextColumn::make('ruleset.version')
                    ->label('Règles')
                    ->formatStateUsing(fn ($state) => "v{$state}"),
                TextColumn::make('members_count')
                    ->label('Joueurs')
                    ->counts('members'),
                TextColumn::make('turns_count')
                    ->label('Tours')
                    ->counts('turns'),
                // Le chiffre qui compte : ce que la partie a reellement
                // coute depuis sa creation.
                TextColumn::make('depense')
                    ->label('Dépense')
                    ->state(fn (Campaign $record) => self::euros(
                        (float) AiCall::query()
                            ->facture()
                            ->where('campaign_id', $record->id)
                            ->sum('cost_usd'),
                    )),
                // LES JETS CACHES QUI DORMENT, et ils n'ont leur place que
                // ICI. La §16 ne solde plus la fin de scene : un jet sans
                // effet visible peut rester secret pour toujours, donc ils
                // s'accumulent, et le rappel au MJ en porte quarante par
                // tour. C'est une affaire d'exploitation, pas de jeu.
                //
                // Surtout pas dans la salle : l'hote est un JOUEUR comme un
                // autre, et lui apprendre qu'il dort douze secrets lui
                // gacherait la partie qu'il est en train de jouer.
                TextColumn::make('jets_en_attente')
                    ->label('Jets cachés')
                    ->state(fn (Campaign $record): int => DiceRoll::query()
                        ->where('campaign_id', $record->id)
                        ->where('secret', true)
                        ->whereNull('revealed_at')
                        ->count())
                    ->badge()
                    ->color(fn ($state) => $state >= 40 ? 'warning' : 'gray')
                    ->tooltip('Non révélés. Au-delà de 40, le rappel au MJ est borné et les plus anciens ne lui sont plus rappelés.')
                    ->toggleable(),
                TextColumn::make('last_played_at')
                    ->label('Dernière séance')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Jamais')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(CampaignStatus::class),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    /** Les tarifs sont en dollars : on les affiche tels quels. */
    private static function euros(float $montant): string
    {
        return number_format($montant, $montant < 1 ? 4 : 2, ',', ' ').' $';
    }
}
