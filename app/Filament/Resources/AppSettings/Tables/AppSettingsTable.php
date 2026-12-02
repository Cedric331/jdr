<?php

namespace App\Filament\Resources\AppSettings\Tables;

use App\Models\AppSetting;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class AppSettingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('libelle')
                    ->label('Fonctionnalité')
                    ->state(fn (AppSetting $record): string => $record->libelle())
                    ->weight('medium'),
                TextColumn::make('description')
                    ->label('Effet')
                    ->state(fn (AppSetting $record): string => $record->description())
                    ->wrap(),
                // La bascule ecrit directement : pas de page d'edition pour
                // deux booleens, et le cache de l'interrupteur est invalide
                // par le modele a l'enregistrement.
                ToggleColumn::make('actif')
                    ->label('Actif'),
            ])
            ->paginated(false);
    }
}
