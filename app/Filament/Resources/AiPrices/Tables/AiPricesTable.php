<?php

namespace App\Filament\Resources\AiPrices\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AiPricesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('provider')
                    ->searchable(),
                TextColumn::make('model')
                    ->searchable(),
                TextColumn::make('input_usd_per_mtok')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('output_usd_per_mtok')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cache_write_5m_usd_per_mtok')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cache_write_1h_usd_per_mtok')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cache_read_usd_per_mtok')
                    ->numeric()
                    ->sortable(),
                ImageColumn::make('image_usd_per_unit')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('batch_multiplier')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('effective_from')
                    ->date()
                    ->sortable(),
                TextColumn::make('note')
                    ->searchable(),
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
