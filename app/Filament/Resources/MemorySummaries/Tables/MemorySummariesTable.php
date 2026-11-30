<?php

declare(strict_types=1);

namespace App\Filament\Resources\MemorySummaries\Tables;

use App\Enums\MemoryLevel;
use App\Models\MemorySummary;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MemorySummariesTable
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
                TextColumn::make('level')
                    ->label('Niveau')
                    ->badge()
                    ->formatStateUsing(fn (MemoryLevel $state) => $state->libelle()),
                TextColumn::make('scene.number')
                    ->label('Scène')
                    ->placeholder('—'),
                TextColumn::make('content')
                    ->label('Début du résumé')
                    ->limit(90)
                    ->wrap(),
                TextColumn::make('token_count')
                    ->label('Tokens')
                    ->numeric()
                    ->sortable()
                    // Le resume de campagne vise 600 tokens : au-dela, chaque
                    // tour paie le depassement.
                    ->color(fn (MemorySummary $record) => $record->token_count > 600 ? 'warning' : 'gray'),
                IconColumn::make('locked')
                    ->label('Verrouillé')
                    ->boolean(),
                TextColumn::make('updated_at')
                    ->label('Modifié')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('level')
                    ->label('Niveau')
                    ->options(MemoryLevel::class),
                SelectFilter::make('campaign')
                    ->label('Partie')
                    ->relationship('campaign', 'title'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('basculerVerrou')
                    ->label(fn (MemorySummary $record) => $record->locked ? 'Déverrouiller' : 'Verrouiller')
                    ->icon(fn (MemorySummary $record) => $record->locked
                        ? 'heroicon-m-lock-open'
                        : 'heroicon-m-lock-closed')
                    ->color('gray')
                    ->action(fn (MemorySummary $record) => $record->update(['locked' => ! $record->locked])),
            ]);
    }
}
