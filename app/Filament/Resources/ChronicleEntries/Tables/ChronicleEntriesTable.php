<?php

declare(strict_types=1);

namespace App\Filament\Resources\ChronicleEntries\Tables;

use App\Enums\ChronicleFate;
use App\Models\ChronicleEntry;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ChronicleEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('people')->label('Peuple')->placeholder(' '),
                TextColumn::make('rank')->label('Rang')->placeholder(' '),
                TextColumn::make('fate')
                    ->label('Destin')
                    ->badge()
                    ->formatStateUsing(fn (ChronicleFate $state) => $state->libelle())
                    ->color(fn (ChronicleFate $state) => $state === ChronicleFate::Mort ? 'danger' : 'gray'),
                TextColumn::make('campaign.title')
                    ->label('Partie d\'origine')
                    ->placeholder(' '),
                TextColumn::make('ligne')
                    ->label('Forme condensée')
                    ->state(fn (ChronicleEntry $record) => $record->ligneCondensee())
                    ->wrap()
                    ->toggleable()
                    ->description(
                        'C\'est cette ligne, et elle seule, qui entre dans une nouvelle partie.'
                    ),
                IconColumn::make('published')
                    ->label('Publiée')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('published')
                    ->label('Publiée')
                    ->placeholder('Toutes')
                    ->trueLabel('Publiées')
                    ->falseLabel('Brouillons'),
                SelectFilter::make('fate')
                    ->label('Destin')
                    ->options(ChronicleFate::class),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('publier')
                    ->label(fn (ChronicleEntry $record) => $record->published ? 'Dépublier' : 'Publier')
                    ->icon(fn (ChronicleEntry $record) => $record->published
                        ? 'heroicon-m-arrow-uturn-left'
                        : 'heroicon-m-check-badge')
                    ->color(fn (ChronicleEntry $record) => $record->published ? 'gray' : 'success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (ChronicleEntry $record) => $record->published
                        ? 'L\'entrée sortira des parties créées à partir de maintenant. '
                            .'Celles déjà créées gardent ce qu\'elles ont reçu.'
                        : 'L\'entrée entrera dans le monde des parties créées ensuite. '
                            .'Assurez-vous que le joueur est d\'accord.')
                    ->action(function (ChronicleEntry $record): void {
                        $record->update(['published' => ! $record->published]);

                        Notification::make()
                            ->title($record->published ? 'Entrée publiée.' : 'Entrée dépubliée.')
                            ->success()
                            ->send();
                    }),
                DeleteAction::make(),
            ]);
    }
}
