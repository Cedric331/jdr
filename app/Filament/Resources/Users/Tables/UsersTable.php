<?php

declare(strict_types=1);

namespace App\Filament\Resources\Users\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Les comptes du site.
 *
 * Pas de suppression en lot : effacer plusieurs comptes d'un geste est
 * exactement le genre d'action qu'on regrette, et il n'y a pas
 * d'inscription publique pour les recreer.
 */
class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label('Adresse')
                    ->searchable()
                    ->copyable()
                    ->copyMessage('Adresse copiée'),

                IconColumn::make('is_admin')
                    ->label('Admin')
                    ->boolean(),

                // Combien de tables il fréquente : c'est ce qui dit si un
                // compte sert encore avant de songer a le supprimer.
                TextColumn::make('campaigns_count')
                    ->label('Parties')
                    ->counts('campaigns')
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Créé le')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_admin')
                    ->label('Administrateurs')
                    ->placeholder('Tous les comptes')
                    ->trueLabel('Administrateurs seulement')
                    ->falseLabel('Joueurs seulement'),
            ])
            ->recordActions([
                EditAction::make()->label('Modifier'),
            ]);
    }
}
