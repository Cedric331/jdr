<?php

declare(strict_types=1);

namespace App\Filament\Resources\JournalEntries\Tables;

use App\Enums\JournalType;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class JournalEntriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('campaign.title')
                    ->label('Partie')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->formatStateUsing(fn (JournalType $state) => $state->libelle()),
                TextColumn::make('title')
                    ->label('Titre')
                    ->searchable(),
                TextColumn::make('key')
                    ->label('Clé')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('content')
                    ->label('Contenu')
                    ->limit(80)
                    ->searchable()
                    ->wrap(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->placeholder(' '),
                TextColumn::make('turn.number')
                    ->label('Tour')
                    ->placeholder(' '),
                TextColumn::make('updated_at')
                    ->label('Modifié')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Type')
                    ->options(JournalType::class),
                SelectFilter::make('campaign')
                    ->label('Partie')
                    ->relationship('campaign', 'title'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
