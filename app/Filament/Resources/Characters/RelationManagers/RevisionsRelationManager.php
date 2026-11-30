<?php

declare(strict_types=1);

namespace App\Filament\Resources\Characters\RelationManagers;

use App\Models\CharacterRevision;
use App\Services\Jeu\SheetRollback;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;

/**
 * L'historique d'une fiche, et le moyen de revenir en arriere.
 *
 * Chaque modification faite par le MJ est ici, avec ce qu'elle a change et
 * pourquoi. C'est la preuve qu'un PV n'a pas ete invente — et le recours
 * quand il l'a ete.
 */
class RevisionsRelationManager extends RelationManager
{
    protected static string $relationship = 'revisions';

    protected static ?string $title = 'Historique';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Quand')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('turn.number')
                    ->label('Tour')
                    ->placeholder('—'),
                TextColumn::make('source')
                    ->label('Par')
                    ->badge()
                    ->color(fn (string $state) => $state === 'mj' ? 'warning' : 'gray'),
                TextColumn::make('diff')
                    ->label('Changement')
                    ->formatStateUsing(fn ($state) => self::resumer($state))
                    ->wrap(),
                TextColumn::make('reason')
                    ->label('Raison')
                    ->placeholder('—')
                    ->wrap(),
            ])
            ->recordActions([
                Action::make('annuler')
                    ->label('Revenir à cet état')
                    ->icon('heroicon-m-arrow-uturn-left')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(
                        'Les valeurs d\'avant cette modification seront rétablies. '
                        .'L\'annulation est elle-même tracée : rien n\'est effacé.'
                    )
                    ->visible(fn (CharacterRevision $record) => $record->estAnnulable())
                    ->action(function (CharacterRevision $record): void {
                        try {
                            app(SheetRollback::class)->annuler($record);

                            Notification::make()
                                ->title('Fiche rétablie.')
                                ->success()
                                ->send();
                        } catch (Throwable $e) {
                            Notification::make()
                                ->title($e->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }

    /**
     * Une ligne lisible plutot qu'un JSON brut.
     */
    private static function resumer(mixed $diff): string
    {
        if (! is_array($diff) || $diff === []) {
            return '—';
        }

        $morceaux = [];

        foreach ($diff as $chemin => $valeur) {
            $lisible = is_scalar($valeur)
                ? (string) $valeur
                : (json_encode($valeur, JSON_UNESCAPED_UNICODE) ?: '?');

            $morceaux[] = $chemin.' → '.$lisible;
        }

        return implode(' · ', $morceaux);
    }
}
