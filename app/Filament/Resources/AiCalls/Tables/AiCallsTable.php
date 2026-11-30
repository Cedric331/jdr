<?php

namespace App\Filament\Resources\AiCalls\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AiCallsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('campaign.title')
                    ->searchable(),
                TextColumn::make('turn.id')
                    ->searchable(),
                TextColumn::make('ruleset.id')
                    ->searchable(),
                TextColumn::make('provider')
                    ->searchable(),
                TextColumn::make('model')
                    ->searchable(),
                TextColumn::make('purpose')
                    ->badge()
                    ->searchable(),
                TextColumn::make('prompt_version')
                    ->searchable(),
                TextColumn::make('input_tokens')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cache_write_tokens')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cache_read_tokens')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('output_tokens')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('images')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('estimated_cost_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cost_usd')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('latency_ms')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('cache_ttl')
                    ->searchable(),
                IconColumn::make('batched')
                    ->boolean(),
                TextColumn::make('status')
                    ->badge(),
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
