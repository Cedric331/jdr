<?php

namespace App\Filament\Resources\AiModels\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AiModelsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider')
                    ->searchable(),
                TextColumn::make('model_id')
                    ->searchable(),
                TextColumn::make('label')
                    ->searchable(),
                IconColumn::make('actif')
                    ->boolean(),
                TextColumn::make('ordre')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('context_window')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('max_output_default')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('min_cacheable_tokens')
                    ->numeric()
                    ->sortable(),
                IconColumn::make('supporte_cache')
                    ->boolean(),
                IconColumn::make('reflexion_active_par_defaut')
                    ->boolean(),
                IconColumn::make('supporte_reflexion')
                    ->boolean(),
                IconColumn::make('supporte_temperature')
                    ->boolean(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
